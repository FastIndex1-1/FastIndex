<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Zero-dependency Google Indexing API v3 client using OAuth 2.0 RS256 JWT Bearer auth.
 * Compatible with PHP 8.1+ and WordPress HTTP API (wp_remote_post).
 */
final class FastIndex_Lite_Client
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
     * Tests OAuth 2.0 JWT authentication without burning a daily publish quota call.
     *
     * @return array{ok: bool, http_code: int, message: string, error: ?string}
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
            $token_data = json_decode($token_resp['body'], true);
            $token = is_array($token_data) ? (string) ($token_data['access_token'] ?? '') : '';
            if ($token_resp['status'] >= 200 && $token_resp['status'] < 300 && $token !== '') {
                return ['ok' => true, 'http_code' => $token_resp['status'], 'message' => 'OAuth 2.0 authentication succeeded! (Zero publish quota used.)', 'error' => null];
            }
            return ['ok' => false, 'http_code' => $token_resp['status'], 'message' => 'Google OAuth authentication failed.', 'error' => 'OAuth HTTP ' . $token_resp['status']];
        } catch (Throwable $e) {
            return ['ok' => false, 'http_code' => 0, 'message' => 'Authentication error.', 'error' => mb_substr($e->getMessage(), 0, 450)];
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
            ];
        }
        throw new RuntimeException('No HTTP transport available.');
    }

    private static function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
