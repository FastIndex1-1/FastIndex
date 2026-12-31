<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Zero-dependency Google Indexing API v3 client using OAuth 2.0 RS256 JWT Bearer auth.
 * Compatible with PHP 8.1+ and WordPress HTTP API (wp_remote_post).
 */
final class QuickIndex_Lite_Client
{
    public const INDEXING_SCOPE = 'https://www.googleapis.com/auth/indexing';
    public const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';
    public const PUBLISH_ENDPOINT = 'https://indexing.googleapis.com/v3/urlNotifications:publish';

    /** @var callable|null */
    private $transport;

    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport;
    }

    public static function validate_token_uri(string $uri): bool
    {
        return rtrim(trim($uri), '/') === self::DEFAULT_TOKEN_URI;
    }

    public static function build_jwt(array $creds, ?int $now = null, string $scope = self::INDEXING_SCOPE): string
    {
        if (!function_exists('openssl_sign')) {
            throw new RuntimeException('OpenSSL extension is required for JWT signing.');
        }
        $iat = $now ?? time();
        $header = self::b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES) ?: '{}');
        $claims = self::b64url(json_encode([
            'iss' => $creds['client_email'],
            'scope' => $scope,
            'aud' => self::DEFAULT_TOKEN_URI,
            'exp' => $iat + 3600,
            'iat' => $iat,
        ], JSON_UNESCAPED_SLASHES) ?: '{}');

        $input = $header . '.' . $claims;
        $key = @openssl_pkey_get_private((string) $creds['private_key']);
        if ($key === false) {
            throw new RuntimeException('Invalid RSA private key in service account JSON.');
        }
        $sig = '';
        if (!openssl_sign($input, $sig, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Failed to sign JWT assertion.');
        }
        return $input . '.' . self::b64url($sig);
    }

    public static function is_daily_quota_exceeded(int $http_code, string $message, ?array $decoded = null): bool
    {
        if ($http_code !== 429) {
            return false;
        }
        $hay = strtolower($message);
        if (is_array($decoded)) {
            $hay .= ' ' . strtolower((string) ($decoded['error']['status'] ?? ''));
            if (!empty($decoded['error']['errors']) && is_array($decoded['error']['errors'])) {
                foreach ($decoded['error']['errors'] as $item) {
                    $hay .= ' ' . strtolower((string) ($item['reason'] ?? '') . ' ' . (string) ($item['message'] ?? ''));
                }
            }
        }
        return str_contains($hay, 'per day')
            || str_contains($hay, 'perday')
            || str_contains($hay, 'daily')
            || str_contains($hay, 'quota exceeded')
            || str_contains($hay, 'quotaexceeded')
            || str_contains($hay, 'publishrequestsperday');
    }

    /**
     * DST-safe calculation of the next midnight Pacific Time reset window.
     *
     * @return array{reset_utc: string, reset_pt: string, timestamp: int}
     */
    public static function next_quota_reset(?int $now_ts = null): array
    {
        $pt = new DateTimeZone('America/Los_Angeles');
        $utc = new DateTimeZone('UTC');
        $now = (new DateTimeImmutable('@' . ($now_ts ?? time())))->setTimezone($pt);
        $midPt = $now->modify('tomorrow midnight');
        $midUtc = $midPt->setTimezone($utc);

        return [
            'reset_utc' => $midUtc->format('Y-m-d H:i:s'),
            'reset_pt' => $midPt->format('Y-m-d H:i:s T'),
            'timestamp' => $midUtc->getTimestamp(),
        ];
    }

    /**
     * Plain-English Error Doctor: translates Google API / OAuth errors into actionable 1-line fixes.
     */
    public static function diagnose_error(int $http_code, string $error = '', bool $daily_quota = false): string
    {
        $low = strtolower($error);
        if ($daily_quota || ($http_code === 429 && self::is_daily_quota_exceeded(429, $error))) {
            return 'Google daily project quota (default 200/day) is exhausted. Wait until midnight Pacific Time before retrying.';
        }
        if ($http_code === 429) {
            return 'Temporary Google rate limit hit. Slow down submissions or retry in 60 seconds.';
        }
        if (str_contains($low, 'invalid_grant') || str_contains($low, 'clock') || str_contains($low, 'jwt')) {
            return 'JWT rejected — check server clock drift (NTP sync) or re-upload a fresh service account JSON key.';
        }
        if ($http_code === 403) {
            if (str_contains($low, 'not been used') || str_contains($low, 'disabled') || str_contains($low, 'enable')) {
                return 'Enable Web Search Indexing API (indexing.googleapis.com) in your Google Cloud project and wait 1–2 minutes.';
            }
            return 'Add your service account email as an Owner in Google Search Console for this property.';
        }
        if ($http_code === 401) {
            return 'Google rejected OAuth authentication. Click Test Auth and verify your service account key is still active.';
        }
        if ($http_code === 404) {
            return 'URL not found by Google. Confirm the page is published, canonical, and publicly reachable.';
        }
        if ($http_code === 400) {
            return 'Invalid request payload. Verify the URL is a valid absolute URL belonging to this site.';
        }
        if ($http_code >= 500) {
            return 'Temporary Google server error. Safe to retry in a few minutes.';
        }
        if ($http_code === 0) {
            return 'Connection or SSL error talking to Google APIs. Check outbound HTTPS, firewall, and DNS.';
        }
        return 'Review the raw response details and re-run Test Auth.';
    }

    /**
     * Compares local server UTC time against an HTTP Date response header.
     * Large drift (>120s) breaks RS256 JWT authentication with Google OAuth.
     */
    public static function clock_drift_seconds(?string $date_header, ?int $local_ts = null): ?int
    {
        $raw = trim((string) ($date_header ?? ''));
        if ($raw === '') {
            return null;
        }
        $remote_ts = strtotime($raw);
        if ($remote_ts === false) {
            return null;
        }
        return ($local_ts ?? time()) - $remote_ts;
    }

    /**
     * Tests OAuth 2.0 JWT authentication without burning a daily publish quota call.
     *
     * @return array{ok: bool, http_code: int, message: string, error: ?string, clock_drift_seconds?: ?int, hint?: string}
     */
    public function test_auth_raw(string $raw_json): array
    {
        $creds = json_decode($raw_json, true);
        if (!is_array($creds) || ($creds['type'] ?? '') !== 'service_account' || empty($creds['client_email']) || empty($creds['private_key'])) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Invalid credentials.', 'error' => 'Credentials JSON must be a valid Google service_account.'];
        }
        $token_uri = trim((string) ($creds['token_uri'] ?? self::DEFAULT_TOKEN_URI));
        if ($token_uri !== '' && !self::validate_token_uri($token_uri)) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Invalid OAuth endpoint.', 'error' => 'Only ' . self::DEFAULT_TOKEN_URI . ' is allowed as token_uri.'];
        }
        try {
            $jwt = self::build_jwt($creds);
            $token_resp = $this->post(
                self::DEFAULT_TOKEN_URI,
                ['Content-Type' => 'application/x-www-form-urlencoded'],
                http_build_query([
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ])
            );
            $drift = self::clock_drift_seconds($token_resp['date_header'] ?? null);
            $token_data = json_decode($token_resp['body'], true);
            $token = is_array($token_data) ? (string) ($token_data['access_token'] ?? '') : '';
            if ($token_resp['status'] >= 200 && $token_resp['status'] < 300 && $token !== '') {
                $drift_note = ($drift !== null && abs($drift) > 120)
                    ? " Warning: server clock drift detected ({$drift}s) — sync via NTP."
                    : '';
                return [
                    'ok' => true,
                    'http_code' => $token_resp['status'],
                    'message' => 'OAuth 2.0 authentication succeeded! (Zero publish quota used.)' . $drift_note,
                    'error' => null,
                    'clock_drift_seconds' => $drift,
                ];
            }
            $oauth_err = is_array($token_data) ? (string) ($token_data['error_description'] ?? $token_data['error'] ?? ('OAuth HTTP ' . $token_resp['status'])) : ('OAuth HTTP ' . $token_resp['status']);
            return [
                'ok' => false,
                'http_code' => $token_resp['status'],
                'message' => 'Google OAuth authentication failed.',
                'error' => $oauth_err,
                'hint' => self::diagnose_error($token_resp['status'], $oauth_err),
                'clock_drift_seconds' => $drift,
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Authentication error.', 'error' => mb_substr($e->getMessage(), 0, 450), 'hint' => self::diagnose_error(0, $e->getMessage())];
        }
    }

    /**
     * @return array{ok: bool, http_code: int, message: string, error: ?string, daily_quota_exceeded: bool}
     */
    public function publish_from_raw(string $raw_json, string $url, string $action = 'URL_UPDATED'): array
    {
        if (!in_array($action, ['URL_UPDATED', 'URL_DELETED'], true)) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Invalid action type.', 'error' => 'Invalid action: ' . $action, 'daily_quota_exceeded' => false];
        }
        $creds = json_decode($raw_json, true);
        if (!is_array($creds) || ($creds['type'] ?? '') !== 'service_account' || empty($creds['client_email']) || empty($creds['private_key'])) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Invalid credentials file.', 'error' => 'Credentials JSON must be a valid Google service_account.', 'daily_quota_exceeded' => false];
        }
        $token_uri = trim((string) ($creds['token_uri'] ?? self::DEFAULT_TOKEN_URI));
        if ($token_uri !== '' && !self::validate_token_uri($token_uri)) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Invalid OAuth endpoint.', 'error' => 'Only ' . self::DEFAULT_TOKEN_URI . ' is allowed as token_uri.', 'daily_quota_exceeded' => false];
        }
        try {
            $jwt = self::build_jwt($creds);
            $token_resp = $this->post(
                self::DEFAULT_TOKEN_URI,
                ['Content-Type' => 'application/x-www-form-urlencoded'],
                http_build_query([
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ])
            );
            $token_data = json_decode($token_resp['body'], true);
            $token = is_array($token_data) ? (string) ($token_data['access_token'] ?? '') : '';
            if ($token_resp['status'] < 200 || $token_resp['status'] >= 300 || $token === '') {
                return [
                    'ok' => false,
                    'http_code' => $token_resp['status'],
                    'message' => 'Google OAuth authentication failed.',
                    'error' => 'OAuth HTTP ' . $token_resp['status'],
                    'daily_quota_exceeded' => false,
                ];
            }

            $pub_resp = $this->post(
                self::PUBLISH_ENDPOINT,
                [
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $token,
                ],
                json_encode(['url' => $url, 'type' => $action], JSON_UNESCAPED_SLASHES) ?: '{}'
            );
            $decoded = json_decode($pub_resp['body'], true);
            $status = $pub_resp['status'];
            if ($status >= 200 && $status < 300) {
                return [
                    'ok' => true,
                    'http_code' => $status,
                    'message' => "Accepted by Google ({$action}). Note: HTTP {$status} confirms acceptance, not guaranteed indexing.",
                    'error' => null,
                    'daily_quota_exceeded' => false,
                ];
            }

            $err = is_array($decoded) && !empty($decoded['error']['message'])
                ? (string) $decoded['error']['message']
                : ('HTTP ' . $status);
            $quota = self::is_daily_quota_exceeded($status, $err, is_array($decoded) ? $decoded : null);
            return [
                'ok' => false,
                'http_code' => $status,
                'message' => $quota ? 'Daily quota exhausted (resets midnight Pacific Time).' : 'Google API rejected the notification.',
                'error' => mb_substr($err, 0, 450),
                'hint' => self::diagnose_error($status, $err, $quota),
                'daily_quota_exceeded' => $quota,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'http_code' => 0,
                'message' => 'Request error.',
                'error' => mb_substr($e->getMessage(), 0, 450),
                'daily_quota_exceeded' => false,
            ];
        }
    }

    public function publish_from_file(string $json_path, string $url, string $action = 'URL_UPDATED'): array
    {
        if (!is_file($json_path) || !is_readable($json_path)) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Credentials file not found.', 'error' => 'Service account JSON not configured.', 'daily_quota_exceeded' => false];
        }
        return $this->publish_from_raw((string) @file_get_contents($json_path), $url, $action);
    }

    /**
     * @return array{status: int, body: string}
     */
    private function post(string $url, array $headers, string $body): array
    {
        if ($this->transport !== null) {
            return ($this->transport)($url, $headers, $body);
        }
        if (function_exists('wp_remote_post')) {
            $resp = wp_remote_post($url, [
                'headers' => $headers,
                'body' => $body,
                'timeout' => 12,
                'sslverify' => true,
            ]);
            if (is_wp_error($resp)) {
                throw new RuntimeException(esc_html($resp->get_error_message()));
            }
            return [
                'status' => (int) wp_remote_retrieve_response_code($resp),
                'body' => (string) wp_remote_retrieve_body($resp),
                'date_header' => (string) wp_remote_retrieve_header($resp, 'date'),
            ];
        }
        throw new RuntimeException('No HTTP transport available.');
    }

    private static function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
