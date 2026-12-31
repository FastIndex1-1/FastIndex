<?php
if (!defined('ABSPATH')) {
    exit;
}

final class QuickIndex_Lite_Plugin
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function boot(): void
    {
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_post_quickindex_lite_action', [$this, 'handle_action']);
        add_action('transition_post_status', [$this, 'on_publish'], 10, 3);
        add_filter('post_row_actions', [$this, 'add_row_action'], 10, 2);
        add_filter('page_row_actions', [$this, 'add_row_action'], 10, 2);
    }

    public function add_row_action(array $actions, WP_Post $post): array
    {
        if ($post->post_status !== 'publish' || !current_user_can('manage_options')) {
            return $actions;
        }
        if (!QuickIndex_Lite_Credentials::status()['configured']) {
            return $actions;
        }
        $url = wp_nonce_url(
            admin_url('admin-post.php?action=quickindex_lite_action&fi_action=quick_index_post&post_id=' . (int) $post->ID),
            'quickindex_lite_quick_' . (int) $post->ID
        );
        $actions['quickindex_now'] = '<a href="' . esc_url($url) . '">Send to Google</a>';
        return $actions;
    }

    public function register_menu(): void
    {
        add_menu_page(
            'QuickIndex Lite',
            'QuickIndex',
            'manage_options',
            'quickindex-lite',
            [$this, 'render_page'],
            'dashicons-superhero-alt',
            81
        );
    }

    public function enqueue_assets(string $hook): void
    {
        if ($hook !== 'toplevel_page_quickindex-lite') {
            return;
        }
        wp_enqueue_style(
            'quickindex-lite-admin',
            QUICKINDEX_LITE_URL . 'assets/quickindex-admin.css',
            [],
            QUICKINDEX_LITE_VERSION
        );
    }

    public function on_publish(string $new_status, string $old_status, WP_Post $post): void
    {
        if ($new_status !== 'publish' || $old_status === 'publish') {
            return;
        }
        if (wp_is_post_revision($post->ID) || wp_is_post_autosave($post->ID)) {
            return;
        }
        $settings = (array) get_option('quickindex_lite_settings', []);
        if (empty($settings['auto_publish'])) {
            return;
        }
        $types = (array) ($settings['post_types'] ?? ['post', 'page']);
        if (!in_array($post->post_type, $types, true)) {
            return;
        }
        $creds = QuickIndex_Lite_Credentials::status();
        if (!$creds['configured']) {
            return;
        }
        $url = get_permalink($post->ID);
        if (!$url) {
            return;
        }
        $this->submit_and_log($url, 'URL_UPDATED', (int) $post->ID, 'auto_publish');
    }

    public function handle_action(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }

        // Quick row-action GET handler
        if (($_GET['fi_action'] ?? '') === 'quick_index_post') {
            $post_id = (int) ($_GET['post_id'] ?? 0);
            check_admin_referer('quickindex_lite_quick_' . $post_id);
            $url = get_permalink($post_id);
            if ($url) {
                $res = $this->submit_and_log($url, 'URL_UPDATED', $post_id, 'row_action');
                $this->flash(
                    $res['ok'] ? 'success' : ($res['daily_quota_exceeded'] ? 'warning' : 'error'),
                    sprintf('%s (HTTP %d): %s', $res['ok'] ? 'Accepted' : 'Failed', $res['http_code'], $res['error'] ?: $res['message'])
                );
            }
            wp_safe_redirect(admin_url('admin.php?page=quickindex-lite&tab=history'));
            exit;
        }

        check_admin_referer('quickindex_lite_nonce', '_fi_nonce');

        $action = sanitize_key((string) ($_POST['fi_action'] ?? ''));
        $redirect_tab = sanitize_key((string) ($_POST['tab'] ?? 'overview'));

        if ($action === 'save_credentials') {
            $raw = '';
            if (!empty($_FILES['sa_file']['tmp_name']) && is_uploaded_file($_FILES['sa_file']['tmp_name'])) {
                $raw = (string) file_get_contents($_FILES['sa_file']['tmp_name']);
            } elseif (!empty($_POST['sa_json'])) {
                $raw = wp_unslash((string) $_POST['sa_json']);
            }
            $res = QuickIndex_Lite_Credentials::save($raw);
            $this->flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Service account credentials encrypted (AES-256-GCM) and saved securely.' : ($res['error'] ?? 'Failed to save credentials.'));
        } elseif ($action === 'test_auth') {
            $raw = QuickIndex_Lite_Credentials::read_decrypted();
            if ($raw === null) {
                $this->flash('error', 'No saved credentials found.');
            } else {
                $res = (new QuickIndex_Lite_Client())->test_auth_raw($raw);
                $this->flash($res['ok'] ? 'success' : 'error', sprintf('Auth Test (%s, HTTP %d): %s', $res['ok'] ? 'PASS' : 'FAIL', $res['http_code'], $res['error'] ?: $res['message']));
            }
        } elseif ($action === 'delete_credentials') {
            QuickIndex_Lite_Credentials::delete();
            $this->flash('warning', 'Service account credentials removed.');
        } elseif ($action === 'save_settings') {
            $types = isset($_POST['post_types']) && is_array($_POST['post_types'])
                ? array_values(array_map('sanitize_key', $_POST['post_types']))
                : ['post'];
            update_option('quickindex_lite_settings', [
                'auto_publish' => !empty($_POST['auto_publish']) ? 1 : 0,
                'post_types' => $types,
            ]);
            $this->flash('success', 'Settings saved.');
        } elseif ($action === 'submit_url') {
            $url = esc_url_raw(trim((string) ($_POST['target_url'] ?? '')));
            $type = ($_POST['notify_type'] ?? 'URL_UPDATED') === 'URL_DELETED' ? 'URL_DELETED' : 'URL_UPDATED';
            if ($url === '' || !QuickIndex_Lite_Credentials::is_same_site_url($url, home_url('/'))) {
                $this->flash('error', 'Please enter a valid URL belonging to this site domain (' . esc_html((string) wp_parse_url(home_url('/'), PHP_URL_HOST)) . ').');
            } else {
                $res = $this->submit_and_log($url, $type, null, 'manual');
                $this->flash(
                    $res['ok'] ? 'success' : ($res['daily_quota_exceeded'] ? 'warning' : 'error'),
                    sprintf('%s (HTTP %d): %s', $res['ok'] ? 'Accepted' : 'Failed', $res['http_code'], $res['error'] ?: $res['message'])
                );
            }
        }

        wp_safe_redirect(admin_url('admin.php?page=quickindex-lite&tab=' . $redirect_tab));
        exit;
    }

    private function submit_and_log(string $url, string $action, ?int $post_id, string $trigger): array
    {
        $raw = QuickIndex_Lite_Credentials::read_decrypted();
        if ($raw === null) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Credentials not configured.', 'error' => 'Missing encrypted credentials.', 'daily_quota_exceeded' => false];
        }
        $client = new QuickIndex_Lite_Client();
        $res = $client->publish_from_raw($raw, $url, $action);

        if ($res['daily_quota_exceeded']) {
            $reset = QuickIndex_Lite_Client::next_quota_reset();
            update_option('quickindex_lite_quota_reset', $reset);
        }

        QuickIndex_Lite_DB::log([
            'post_id' => $post_id,
            'url' => $url,
            'action' => $action,
            'status' => $res['ok'] ? 'success' : 'failed',
            'http_code' => $res['http_code'],
            'message' => $res['message'],
            'error_details' => $res['error'],
            'triggered_by' => $trigger,
        ]);

        return $res;
    }

    private function flash(string $type, string $message): void
    {
        set_transient('quickindex_lite_flash_' . get_current_user_id(), ['type' => $type, 'message' => $message], 30);
    }

    public function render_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $tab = sanitize_key((string) ($_GET['tab'] ?? 'overview'));
        $allowed = ['overview', 'submit', 'history', 'settings', 'setup'];
        if (!in_array($tab, $allowed, true)) {
            $tab = 'overview';
        }

        $creds = QuickIndex_Lite_Credentials::status();
        $stats = QuickIndex_Lite_DB::stats();
        $settings = (array) get_option('quickindex_lite_settings', ['auto_publish' => 1, 'post_types' => ['post', 'page']]);
        $quota = get_option('quickindex_lite_quota_reset');
        $quota_active = is_array($quota) && !empty($quota['timestamp']) && (int) $quota['timestamp'] > time();
        $flash = get_transient('quickindex_lite_flash_' . get_current_user_id());
        if ($flash) {
            delete_transient('quickindex_lite_flash_' . get_current_user_id());
        }
        ?>
        <div class="fi-wrap">
          <header class="fi-header">
            <div class="fi-brand">
              <img src="<?php echo esc_url(QUICKINDEX_LITE_URL . 'assets/logo.svg'); ?>" alt="QuickIndex">
              <div>
                <h1>QuickIndex <span class="fi-tier-badge">Lite</span></h1>
                <p>Clean, zero-dependency Google Indexing API notifications for WordPress.</p>
              </div>
            </div>
            <div class="fi-conn-pill">
              <span class="fi-dot <?php echo $creds['configured'] ? 'fi-dot-ok' : 'fi-dot-warn'; ?>"></span>
              <?php echo $creds['configured'] ? esc_html($creds['project_id'] ?: 'Connected') : 'Credentials Missing'; ?>
            </div>
          </header>

          <?php if (is_array($flash)): ?>
            <div class="fi-notice fi-notice-<?php echo esc_attr($flash['type']); ?>">
              <div><?php echo esc_html($flash['message']); ?></div>
            </div>
          <?php endif; ?>

          <?php if ($quota_active): ?>
            <div class="fi-notice fi-notice-warning">
              <div><strong>Daily Quota Reached (HTTP 429):</strong> Next Google reset is expected at <strong><?php echo esc_html((string) $quota['reset_pt']); ?></strong> (<code><?php echo esc_html((string) $quota['reset_utc']); ?> UTC</code>).</div>
            </div>
          <?php endif; ?>

          <nav class="fi-tabs" aria-label="QuickIndex sections">
            <?php
            $tabs = [
                'overview' => 'Overview',
                'submit' => 'Submit URL',
                'history' => 'History',
                'settings' => 'Settings',
                'setup' => 'Setup Guide',
            ];
            foreach ($tabs as $slug => $label):
            ?>
              <a class="fi-tab <?php echo $tab === $slug ? 'active' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=quickindex-lite&tab=' . $slug)); ?>">
                <?php echo esc_html($label); ?>
                <?php if ($slug === 'history'): ?>
                  <span class="fi-tab-count"><?php echo (int) $stats['total']; ?></span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </nav>

          <?php if ($tab === 'overview'): ?>
            <div class="fi-kpis">
              <div class="fi-kpi">
                <span class="fi-kpi-label">Accepted (HTTP 200)</span>
                <span class="fi-kpi-val"><?php echo (int) $stats['accepted']; ?></span>
                <span class="fi-kpi-sub">Google accepted notification</span>
              </div>
              <div class="fi-kpi">
                <span class="fi-kpi-label">Failed</span>
                <span class="fi-kpi-val"><?php echo (int) $stats['failed']; ?></span>
                <span class="fi-kpi-sub">Needs attention or retry</span>
              </div>
              <div class="fi-kpi">
                <span class="fi-kpi-label">Sent Today (UTC)</span>
                <span class="fi-kpi-val"><?php echo (int) $stats['today']; ?></span>
                <span class="fi-kpi-sub">Default quota: 200/day</span>
              </div>
              <div class="fi-kpi">
                <span class="fi-kpi-label">Auto-Publish</span>
                <span class="fi-kpi-val"><?php echo !empty($settings['auto_publish']) ? 'ON' : 'OFF'; ?></span>
                <span class="fi-kpi-sub">URL_UPDATED on publish</span>
              </div>
            </div>

            <div class="fi-grid-2">
              <section class="fi-card" style="margin-bottom:0;">
                <h2>Quick Single URL Submit</h2>
                <p class="fi-muted" style="margin-bottom:14px;">HTTP 200 confirms Google accepted your notification — not guaranteed crawling or indexing.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                  <?php wp_nonce_field('quickindex_lite_nonce', '_fi_nonce'); ?>
                  <input type="hidden" name="action" value="quickindex_lite_action">
                  <input type="hidden" name="fi_action" value="submit_url">
                  <input type="hidden" name="tab" value="overview">
                  <div class="fi-field">
                    <label for="fi-quick-url">Page URL</label>
                    <input id="fi-quick-url" class="fi-input" type="url" name="target_url" placeholder="<?php echo esc_attr(home_url('/your-post/')); ?>" required>
                  </div>
                  <div class="fi-row">
                    <select class="fi-select" name="notify_type" style="width:auto;">
                      <option value="URL_UPDATED">URL_UPDATED</option>
                      <option value="URL_DELETED">URL_DELETED</option>
                    </select>
                    <button type="submit" class="fi-btn fi-btn-primary" <?php disabled(!$creds['configured']); ?>>Send Notification</button>
                  </div>
                </form>
              </section>

              <aside class="fi-pro-card">
                <h2>Upgrade to QuickIndex Pro</h2>
                <p>Built for agencies, multi-site owners, and high-volume publishers who need full automation and visibility.</p>
                <ul class="fi-pro-list">
                  <li><strong>Multi-Account Manager</strong> with per-account daily quota meters &amp; automatic failover</li>
                  <li><strong>Bulk URL Queue</strong> with live progress bar, retry &amp; daily 429 pause/resume</li>
                  <li><strong>Automatic <code style="background:rgba(255,255,255,0.14);color:#fff;padding:1px 5px;border-radius:4px;">URL_DELETED</code></strong> when posts are trashed or unpublished</li>
                  <li><strong>IndexNow Auto-Ping</strong> (Bing, DuckDuckGo, Yandex, Yahoo)</li>
                  <li><strong>GSC URL Inspection API</strong> real indexing status + CSV history export</li>
                </ul>
                <a href="https://quickindex.gumroad.com/l/quickindex" target="_blank" rel="noopener noreferrer" class="fi-btn fi-btn-light fi-btn-sm">Get QuickIndex Pro →</a>
              </aside>
            </div>

          <?php elseif ($tab === 'submit'): ?>
            <section class="fi-card">
              <h2>Submit Single URL to Google</h2>
              <p class="fi-muted" style="margin-bottom:14px;">Submit an individual page URL using <code>URL_UPDATED</code> or <code>URL_DELETED</code>.</p>
              <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('quickindex_lite_nonce', '_fi_nonce'); ?>
                <input type="hidden" name="action" value="quickindex_lite_action">
                <input type="hidden" name="fi_action" value="submit_url">
                <input type="hidden" name="tab" value="history">
                <div class="fi-field">
                  <label for="fi-sub-url">Target URL</label>
                  <input id="fi-sub-url" class="fi-input" type="url" name="target_url" placeholder="<?php echo esc_attr(home_url('/')); ?>" required>
                </div>
                <div class="fi-field">
                  <label for="fi-sub-type">Notification Type</label>
                  <select id="fi-sub-type" class="fi-select" name="notify_type" style="max-width:260px;">
                    <option value="URL_UPDATED">URL_UPDATED (New or updated page)</option>
                    <option value="URL_DELETED">URL_DELETED (Removed page)</option>
                  </select>
                </div>
                <button type="submit" class="fi-btn fi-btn-primary" <?php disabled(!$creds['configured']); ?>>Submit to Google Indexing API</button>
              </form>
            </section>

          <?php elseif ($tab === 'history'):
            $rows = QuickIndex_Lite_DB::recent(50);
          ?>
            <section class="fi-card">
              <div class="fi-card-head">
                <div>
                  <h2>Recent Submission History</h2>
                  <p class="fi-muted">Latest 50 notification attempts recorded on this site.</p>
                </div>
              </div>
              <div class="fi-table-wrap">
                <table class="fi-table">
                  <thead>
                    <tr>
                      <th>Date (UTC)</th>
                      <th>URL</th>
                      <th>Action</th>
                      <th>Status</th>
                      <th>HTTP</th>
                      <th>Message / Error</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if ($rows === []): ?>
                      <tr><td colspan="6" class="fi-empty">No submissions yet. Send your first URL from the Overview or Submit URL tab.</td></tr>
                    <?php else: ?>
                      <?php foreach ($rows as $r): ?>
                        <tr>
                          <td style="white-space:nowrap;color:var(--fi-muted);"><?php echo esc_html($r['created_at']); ?></td>
                          <td class="fi-url-cell"><?php echo esc_html($r['url']); ?></td>
                          <td><span class="fi-code"><?php echo esc_html($r['action']); ?></span></td>
                          <td><span class="fi-badge <?php echo $r['status'] === 'success' ? 'fi-badge-success' : 'fi-badge-danger'; ?>"><?php echo esc_html(ucfirst($r['status'])); ?></span></td>
                          <td><?php echo (int) $r['http_code'] ?: '—'; ?></td>
                          <td>
                            <?php echo esc_html((string) $r['message']); ?>
                            <?php if (!empty($r['error_details'])): ?>
                              <div class="fi-err-text"><?php echo esc_html((string) $r['error_details']); ?></div>
                            <?php endif; ?>
                            <?php if ($r['status'] !== 'success'): ?>
                              <div class="fi-muted" style="font-size:11.5px;margin-top:3px;"><strong>Fix:</strong> <?php echo esc_html(QuickIndex_Lite_Client::diagnose_error((int) $r['http_code'], (string) ($r['error_details'] ?? ''))); ?></div>
                            <?php endif; ?>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </section>

          <?php elseif ($tab === 'settings'):
            $public_types = get_post_types(['public' => true], 'objects');
            $selected_types = (array) ($settings['post_types'] ?? ['post', 'page']);
          ?>
            <div class="fi-grid-2">
              <section class="fi-card" style="margin-bottom:0;">
                <h2>Google Service Account JSON</h2>
                <p class="fi-muted" style="margin-bottom:14px;">Stored securely inside a deny-all protected folder with permissions <code>0600</code>. Private keys are never printed.</p>
                <?php if ($creds['configured']): ?>
                  <div class="fi-notice fi-notice-success">
                    <div>
                      <strong>Connected:</strong> <?php echo esc_html($creds['client_email']); ?><br>
                      Project ID: <code><?php echo esc_html($creds['project_id']); ?></code>
                    </div>
                  </div>
                  <div class="fi-row">
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                      <?php wp_nonce_field('quickindex_lite_nonce', '_fi_nonce'); ?>
                      <input type="hidden" name="action" value="quickindex_lite_action">
                      <input type="hidden" name="fi_action" value="test_auth">
                      <input type="hidden" name="tab" value="settings">
                      <button type="submit" class="fi-btn fi-btn-secondary fi-btn-sm">Test OAuth Connection</button>
                    </form>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                      <?php wp_nonce_field('quickindex_lite_nonce', '_fi_nonce'); ?>
                      <input type="hidden" name="action" value="quickindex_lite_action">
                      <input type="hidden" name="fi_action" value="delete_credentials">
                      <input type="hidden" name="tab" value="settings">
                      <button type="submit" class="fi-btn fi-btn-danger fi-btn-sm">Remove Credentials</button>
                    </form>
                  </div>
                <?php else: ?>
                  <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('quickindex_lite_nonce', '_fi_nonce'); ?>
                    <input type="hidden" name="action" value="quickindex_lite_action">
                    <input type="hidden" name="fi_action" value="save_credentials">
                    <input type="hidden" name="tab" value="settings">
                    <div class="fi-field">
                      <label for="fi-sa-file">Upload JSON Key File</label>
                      <input id="fi-sa-file" type="file" name="sa_file" accept=".json,application/json">
                    </div>
                    <div class="fi-field">
                      <label for="fi-sa-json">Or Paste JSON Contents</label>
                      <textarea id="fi-sa-json" class="fi-textarea" name="sa_json" rows="5" placeholder='{"type": "service_account", ...}'></textarea>
                    </div>
                    <button type="submit" class="fi-btn fi-btn-primary">Save Credentials Securely</button>
                  </form>
                <?php endif; ?>
              </section>

              <section class="fi-card" style="margin-bottom:0;">
                <h2>Automation Settings</h2>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                  <?php wp_nonce_field('quickindex_lite_nonce', '_fi_nonce'); ?>
                  <input type="hidden" name="action" value="quickindex_lite_action">
                  <input type="hidden" name="fi_action" value="save_settings">
                  <input type="hidden" name="tab" value="settings">
                  <div class="fi-field">
                    <label>
                      <input type="checkbox" name="auto_publish" value="1" <?php checked(!empty($settings['auto_publish'])); ?>>
                      Automatically send <code>URL_UPDATED</code> when a new post is published
                    </label>
                  </div>
                  <div class="fi-field">
                    <label>Post Types to Notify</label>
                    <?php foreach ($public_types as $pt): ?>
                      <label style="font-weight:400;margin-bottom:4px;">
                        <input type="checkbox" name="post_types[]" value="<?php echo esc_attr($pt->name); ?>" <?php checked(in_array($pt->name, $selected_types, true)); ?>>
                        <?php echo esc_html($pt->labels->singular_name); ?> (<code><?php echo esc_html($pt->name); ?></code>)
                      </label>
                    <?php endforeach; ?>
                  </div>
                  <button type="submit" class="fi-btn fi-btn-primary">Save Settings</button>
                </form>
              </section>
            </div>

          <?php elseif ($tab === 'setup'): ?>
            <section class="fi-card">
              <h2>5-Minute Google Cloud &amp; Search Console Setup</h2>
              <ol class="fi-steps">
                <li>Open <strong>Google Cloud Console</strong> and create or select a project.</li>
                <li>Enable the <strong>Web Search Indexing API</strong> (<code>indexing.googleapis.com</code>).</li>
                <li>Go to <strong>IAM &amp; Admin → Service Accounts</strong>, create a service account, and download its <strong>JSON Key</strong>.</li>
                <li>Copy the service account email (e.g. <code>name@project.iam.gserviceaccount.com</code>).</li>
                <li>In <strong>Google Search Console → Settings → Users and permissions</strong>, add that email as an <strong>Owner</strong>.</li>
                <li>Upload the JSON key in <strong>QuickIndex → Settings</strong> and send a test URL.</li>
              </ol>
            </section>
          <?php endif; ?>

          <footer class="fi-footer">
            <span>QuickIndex Lite v<?php echo esc_html(QUICKINDEX_LITE_VERSION); ?> · Zero-dependency PHP 8.1+</span>
            <span>HTTP 200 means accepted by Google, not guaranteed indexing.</span>
          </footer>
        </div>
        <?php
    }
}
