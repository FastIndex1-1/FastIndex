<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Protected, AES-256-GCM encrypted storage for Google service account JSON credentials.
 * Safe on both Apache (.htaccess + index.php) and Nginx (ciphertext at rest using WP AUTH_KEY).
 * Never exposes private keys in HTML, options tables, or logs.
 */
final class FastIndex_Lite_Credentials
{
    private const CIPHER = 'aes-256-gcm';
    private const MAGIC = 'FI2ENC:';

    public static function storage_dir(): string
    {
        $upload = wp_upload_dir();
        $dir = trailingslashit($upload['basedir']) . 'fastindex-private';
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
            $material = __FILE__ . '|fastindex-fallback-salt';
        }
        return hash('sha256', $material, true);
    }

    public static function encrypt_blob(string $plaintext, ?string $raw_key = null): string
    {
        if (!function_exists('openssl_encrypt')) {
            return $plaintext;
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
        $t = parse_url(trim($target_url));
        $h = parse_url(trim($home_url));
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
        return [
            'ok' => true,
            'project_id' => $project,
            'client_email' => $email,
            'token_uri' => trim((string) ($data['token_uri'] ?? 'https://oauth2.googleapis.com/token')),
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
        $encrypted = self::encrypt_blob($raw);
        $path = self::key_path();
        $written = @file_put_contents($path, $encrypted, LOCK_EX);
        if ($written === false) {
            return ['ok' => false, 'error' => 'Could not write credentials file. Check directory permissions.'];
        }
        @chmod($path, 0600);
        if (is_file(self::legacy_path())) {
            @unlink(self::legacy_path());
        }
        return [
            'ok' => true,
            'project_id' => $check['project_id'],
            'client_email' => $check['client_email'],
        ];
    }

    public static function read_decrypted(): ?string
    {
        $path = self::key_path();
        if (!is_file($path) || !is_readable($path)) {
            $path = self::legacy_path();
        }
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $stored = (string) @file_get_contents($path);
        return self::decrypt_blob($stored);
    }

    public static function delete(): void
    {
        foreach ([self::key_path(), self::legacy_path()] as $p) {
            if (is_file($p)) {
                @unlink($p);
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
