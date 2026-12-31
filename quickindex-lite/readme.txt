=== QuickIndex Lite — Google Indexing API ===
Contributors: Soufiane222
Tags: google indexing api, indexing, seo, search console, instant indexing
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-dependency Google Indexing API plugin with AES-256-GCM key encryption, Error Doctor fixes, clock-drift checks, and HTTP 429 quota protection.

== Description ==

QuickIndex Lite connects your WordPress site directly to the Google Indexing API v3 without Composer, Node.js, or bulky frameworks. Designed for security, clarity, and reliability — no more plaintext JSON keys or cryptic Google error codes.

**Why Users Choose QuickIndex Lite (Free):**
* **Automatic `URL_UPDATED` on Publish:** New posts, pages, or selected post types are submitted automatically — no manual URL pasting needed.
* **Fail-Closed AES-256-GCM Encryption:** Uploaded Google service account JSON keys are encrypted at rest (never saved in plaintext), stored in a `0600` deny-all folder (`.htaccess` + `index.php`), and auto-migrated from legacy plaintext files.
* **Strict OAuth Security:** Restricts `token_uri` exclusively to `https://oauth2.googleapis.com/token`.
* **Plain-English Error Doctor:** Every failed submission includes an instant 1-line fix hint (`403`, `429`, `invalid_grant`, `404`, `5xx`, network/SSL) so you never have to guess what went wrong.
* **Test Auth + Server Clock Drift Check:** Verify OAuth 2.0 JWT authentication and check server clock skew (NTP drift) without consuming a single daily publish quota call.
* **Honest HTTP 429 Quota Protection:** Distinguishes daily quota exhaustion from temporary rate limits and displays the exact midnight Pacific Time reset time.
* **Zero Bloat:** Pure PHP 8.1+, ~22 KB download, zero frontend assets loaded for visitors.
* **Manual Single URL Submit & Row Action:** Submit older URLs or manual `URL_DELETED` requests anytime, with a clean last-50 history log.
* **Transparent Reporting:** HTTP 200 confirms notification acceptance only — never claiming guaranteed crawling or indexing.

**Need More Power? Upgrade to QuickIndex Pro ($19 one-time):**
* **Multi-Account & Project-Level Quota Manager** (aggregated quota tracking per Google Cloud `project_id`, pause/resume, and failover).
* **Renewable-Lease Bulk Queue + WP-Cron Auto-Drain** (atomic locking prevents duplicate submissions and safely recovers crashed jobs).
* **XML Sitemap Importer** (`wp-sitemap.xml`, Yoast, Rank Math) + one-click **Queue All Published Posts**.
* **Smart `noindex` Guard** (Yoast SEO, Rank Math, AIOSEO, WP Reading Settings).
* **Automatic `URL_DELETED`** when published posts are trashed, unpublished, or deleted.
* **IndexNow Auto-Ping** (Bing, DuckDuckGo, Yandex, Yahoo) + **Search Console URL Inspection API** + **CSV Export** + **Native Auto-Updater**.

== Installation ==

1. Upload `quickindex-lite` to `/wp-content/plugins/` or install the ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate the plugin through the **Plugins** menu.
3. Open **QuickIndex → Settings**, upload your Google service account JSON key, and click **Save Credentials Securely**.
4. Click **Test Auth** to confirm OAuth connectivity and server clock health (uses zero daily publish quota).
5. Publish a post normally (auto-submits `URL_UPDATED`) or send a single URL from the **Overview** tab.

== Frequently Asked Questions ==

= Do I have to manually add links for new posts? =
No. QuickIndex Lite automatically submits `URL_UPDATED` when you publish a post, page, or selected post type. Manual single URL submission is included only for older posts or manual `URL_DELETED` requests.

= Does HTTP 200 guarantee my page is indexed by Google? =
No. An HTTP 200 response confirms only that Google accepted your notification. Crawling, indexing, and rankings remain entirely controlled by Google.

= Are my Google service account private keys safe? =
Yes. Uploaded JSON keys are encrypted with AES-256-GCM using your WordPress security keys (failing closed if OpenSSL is unavailable) and stored in a protected directory (`0600`, deny-all `.htaccess` + `index.php`). Private keys are never displayed in the admin interface or logged.

= Does this plugin slow down the front end of my site? =
No. All assets and logic load only in the WordPress admin dashboard or when publishing/submitting a URL.

= Is there a monthly fee? =
No. QuickIndex Lite is free forever under GPLv2+. An optional $19 one-time Pro upgrade is available if you need multi-account management, leased bulk queues, XML sitemap importing, `noindex` guard, automatic `URL_DELETED`, IndexNow, or Search Console URL inspection.

== External Services ==

This plugin connects to Google APIs only when you explicitly configure a Google Cloud service account JSON key and trigger a test, manual submission, or automatic publish notification.

* **Google OAuth 2.0 Token Endpoint (`https://oauth2.googleapis.com/token`):** Used to exchange a signed RS256 JWT assertion generated from your own Google service account key for a short-lived Bearer access token. Data sent: JWT assertion (`client_email`, scope, expiration, signature).
* **Google Indexing API v3 (`https://indexing.googleapis.com/v3/urlNotifications:publish`):** Used to send `URL_UPDATED` or `URL_DELETED` notifications for URLs belonging to your site. Data sent: the target URL and notification type.

No data is sent to the plugin author or any other third party. By using Google APIs, you agree to Google's terms:
* Google Terms of Service: https://policies.google.com/terms
* Google Privacy Policy: https://policies.google.com/privacy
* Google APIs Terms of Service: https://developers.google.com/terms

== Changelog ==

= 1.0.0 =
* Initial QuickIndex Lite launch release.
* Zero-dependency PHP 8.1+ OAuth 2.0 RS256 JWT authentication restricted strictly to https://oauth2.googleapis.com/token.
* Fail-closed AES-256-GCM encrypted credential storage (Apache + Nginx safe, chmod 0600) with automatic legacy plaintext migration.
* Plain-English Error Doctor with 1-line fix hints under failed/retry history entries.
* Test OAuth Connection button with server clock-drift detection (zero publish quota consumed).
* Same-domain URL validation and Send to Google row action on Posts/Pages.
* Automatic URL_UPDATED on publish, HTTP 429 daily quota detection with midnight Pacific Time reset notice, and clean history log.
