<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Protected, AES-256-GCM encrypted storage for Google service account JSON credentials.
 * Safe on both Apache (.htaccess + index.php) and Nginx (ciphertext at rest using WP AUTH_KEY).
 * Never exposes private keys in HTML, options tables, or logs.
 */
final class QuickIndex_Lite_Credentials
{
    private const CIPHER = 'aes-256-gcm';
    private const MAGIC = 'QI2ENC:';

    public static function storage_dir(): string
    {
        $upload = wp_upload_dir();
        $dir = trailingslashit($upload['basedir']) . 'quickindex-private';
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Options -Indexes\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        }
        $index = $dir . '/index.php';
        if (!is_file($index)) {
            @file_put_contents($index, "<?php // Silence is golden.\n");
        }
        return $dir;
    }

    public static function key_path(): string
    {
        return self::storage_dir() . '/service-account.enc';
    }

    public static function legacy_path(): string
    {
        return self::storage_dir() . '/service-account.json';
    }

    private static function derive_key(): string
    {
        $material = '';
        if (defined('AUTH_KEY') && AUTH_KEY !== '') {
            $material .= (string) AUTH_KEY;
        }
        if (defined('SECURE_AUTH_KEY') && SECURE_AUTH_KEY !== '') {
            $material .= '|' . (string) SECURE_AUTH_KEY;
        }
        if ($material === '') {
            $material = __FILE__ . '|quickindex-fallback-salt';
        }
        return hash('sha256', $material, true);
    }

    public static function encrypt_blob(string $plaintext, ?string $raw_key = null): string
    {
        if (!function_exists('openssl_encrypt') || !in_array(self::CIPHER, openssl_get_cipher_methods(), true)) {
            throw new RuntimeException('OpenSSL AES-256-GCM encryption is required to store credentials securely. Refusing to save plaintext private key.');
        }
        $key = $raw_key ?? self::derive_key();
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false || $tag === '') {
            throw new RuntimeException('Failed to encrypt credentials payload.');
        }
        return self::MAGIC . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt_blob(string $stored, ?string $raw_key = null): ?string
    {
        if (!str_starts_with($stored, self::MAGIC)) {
            // Backward compatible read for legacy plaintext JSON
            return $stored;
        }
        if (!function_exists('openssl_decrypt')) {
            return null;
        }
        $bin = base64_decode(substr($stored, strlen(self::MAGIC)), true);
        if ($bin === false || strlen($bin) < 29) {
            return null;
        }
        $iv = substr($bin, 0, 12);
        $tag = substr($bin, 12, 16);
        $cipher = substr($bin, 28);
        $key = $raw_key ?? self::derive_key();
        $plain = openssl_decrypt($cipher, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? null : $plain;
    }

    /**
     * Validates that a target URL belongs to the configured site host (ignoring optional www.).
     */
    public static function is_same_site_url(string $target_url, string $home_url): bool
    {
        $t = wp_parse_url(trim($target_url));
        $h = wp_parse_url(trim($home_url));
        if (!is_array($t) || !is_array($h)) {
            return false;
        }
        $scheme = strtolower((string) ($t['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        $t_host = strtolower((string) ($t['host'] ?? ''));
        $h_host = strtolower((string) ($h['host'] ?? ''));
        if ($t_host === '' || $h_host === '') {
            return false;
        }
        $t_host = preg_replace('/^www\./', '', $t_host) ?? $t_host;
        $h_host = preg_replace('/^www\./', '', $h_host) ?? $h_host;
        return $t_host === $h_host;
    }

    /**
     * @return array{ok: bool, error?: string, project_id?: string, client_email?: string, token_uri?: string}
     */
    public static function validate_json(string $raw): array
    {
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'Invalid JSON format.'];
        }
        if (($data['type'] ?? '') !== 'service_account') {
            return ['ok' => false, 'error' => 'JSON must be a Google Cloud service_account key.'];
        }
        $email = trim((string) ($data['client_email'] ?? ''));
        $pkey = (string) ($data['private_key'] ?? '');
        $project = trim((string) ($data['project_id'] ?? ''));
        if ($email === '' || $pkey === '' || !str_contains($pkey, 'PRIVATE KEY')) {
            return ['ok' => false, 'error' => 'Missing required client_email or RSA private_key fields.'];
        }
        $token_uri = trim((string) ($data['token_uri'] ?? 'https://oauth2.googleapis.com/token'));
        if ($token_uri !== '' && rtrim($token_uri, '/') !== 'https://oauth2.googleapis.com/token') {
            return ['ok' => false, 'error' => 'Unsupported token_uri. Only https://oauth2.googleapis.com/token is allowed.'];
        }
        return [
            'ok' => true,
            'project_id' => $project,
            'client_email' => $email,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ];
    }

    /**
     * Encrypts and stores validated credentials (mode 0600). Removes legacy plaintext file.
     *
     * @return array{ok: bool, error?: string, project_id?: string, client_email?: string}
     */
    public static function save(string $raw): array
    {
        $check = self::validate_json($raw);
        if (!$check['ok']) {
            return $check;
        }
        try {
            $encrypted = self::encrypt_blob($raw);
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        $path = self::key_path();
        $written = @file_put_contents($path, $encrypted, LOCK_EX);
        if ($written === false) {
            return ['ok' => false, 'error' => 'Could not write credentials file. Check directory permissions.'];
        }
        if (function_exists('WP_Filesystem')) {
            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                WP_Filesystem();
            }
            if (!empty($wp_filesystem)) {
                $wp_filesystem->chmod($path, 0600);
            }
        }
        if (is_file(self::legacy_path())) {
            wp_delete_file(self::legacy_path());
        }
        return [
            'ok' => true,
            'project_id' => $check['project_id'],
            'client_email' => $check['client_email'],
        ];
    }

    /**
     * Migrates a legacy plaintext JSON credential file to encrypted AES-256-GCM storage.
     * Verifies decryption roundtrip before replacing/deleting the plaintext file.
     */
    public static function migrate_plaintext_file(string $source_path, string $target_enc_path, ?string $raw_key = null): bool
    {
        if (!is_file($source_path) || !is_readable($source_path)) {
            return false;
        }
        $stored = (string) @file_get_contents($source_path);
        if ($stored === '' || str_starts_with($stored, self::MAGIC)) {
            return false;
        }
        if (!self::validate_json($stored)['ok']) {
            return false;
        }
        try {
            $encrypted = self::encrypt_blob($stored, $raw_key);
        } catch (Throwable $e) {
            return false;
        }
        if (self::decrypt_blob($encrypted, $raw_key) !== $stored) {
            return false;
        }
        $tmp_path = $target_enc_path . '.tmp';
        if (@file_put_contents($tmp_path, $encrypted, LOCK_EX) === false) {
            return false;
        }
        if (!@rename($tmp_path, $target_enc_path)) {
            if (function_exists('wp_delete_file')) {
                wp_delete_file($tmp_path);
            }
            return false;
        }
        if (function_exists('WP_Filesystem')) {
            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                WP_Filesystem();
            }
            if (!empty($wp_filesystem)) {
                $wp_filesystem->chmod($target_enc_path, 0600);
            }
        }
        if (realpath($source_path) !== realpath($target_enc_path) && is_file($source_path)) {
            if (function_exists('wp_delete_file')) {
                wp_delete_file($source_path);
            }
        }
        return true;
    }

    public static function read_decrypted(): ?string
    {
        $enc_path = self::key_path();
        $legacy_path = self::legacy_path();
        $path = (is_file($enc_path) && is_readable($enc_path)) ? $enc_path : $legacy_path;
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $stored = (string) @file_get_contents($path);
        if ($stored === '') {
            return null;
        }
        // Automatically migrate legacy plaintext JSON to AES-256-GCM and remove plaintext copy.
        if (!str_starts_with($stored, self::MAGIC)) {
            self::migrate_plaintext_file($path, $enc_path);
            return self::decrypt_blob($stored);
        }
        // Clean up any leftover legacy plaintext file if encrypted copy is already active.
        if (is_file($legacy_path) && function_exists('wp_delete_file')) {
            wp_delete_file($legacy_path);
        }
        return self::decrypt_blob($stored);
    }

    public static function delete(): void
    {
        foreach ([self::key_path(), self::legacy_path()] as $p) {
            if (is_file($p)) {
                wp_delete_file($p);
            }
        }
    }

    /**
     * @return array{configured: bool, encrypted: bool, project_id: string, client_email: string}
     */
    public static function status(): array
    {
        $is_enc = is_file(self::key_path());
        $raw = self::read_decrypted();
        if ($raw === null) {
            return ['configured' => false, 'encrypted' => false, 'project_id' => '', 'client_email' => ''];
        }
        $meta = self::validate_json($raw);
        if (!$meta['ok']) {
            return ['configured' => false, 'encrypted' => false, 'project_id' => '', 'client_email' => ''];
        }
        return [
            'configured' => true,
            'encrypted' => $is_enc,
            'project_id' => (string) $meta['project_id'],
            'client_email' => (string) $meta['client_email'],
        ];
    }
}
