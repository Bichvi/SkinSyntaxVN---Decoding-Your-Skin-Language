<?php

final class SocialOAuth
{
    public const FLOW_TTL = 600;

    public static function begin(string $redirect): array
    {
        return [
            'state' => bin2hex(random_bytes(32)),
            'nonce' => bin2hex(random_bytes(32)),
            'verifier' => bin2hex(random_bytes(32)),
            'redirect' => $redirect,
            'expires' => time() + self::FLOW_TTL,
        ];
    }

    public static function consume(array &$session, string $provider, string $state): ?array
    {
        $key = 'oauth_flow_' . $provider;
        $flow = $session[$key] ?? null;
        if (!is_array($flow) || ($flow['expires'] ?? 0) <= time()) {
            unset($session[$key]);
            return null;
        }
        if ($state === '' || !hash_equals($flow['state'], $state)) {
            return null;
        }
        unset($session[$key]);
        return $flow;
    }

    public static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    public static function consumeLinkCode(array &$pending, string $code): bool
    {
        $challenge = $pending['email_challenge'] ?? null;
        if (!is_array($challenge) || $challenge['expires'] <= time()) {
            unset($pending['email_challenge']);
            return false;
        }
        if (preg_match('/\A[0-9]{6}\z/', $code) && password_verify($code, $challenge['hash'])) {
            unset($pending['email_challenge']);
            return true;
        }
        $attempt = AuthThrottle::otpFailed($challenge);
        if ($attempt['locked']) {
            unset($pending['email_challenge']);
        } else {
            $pending['email_challenge'] = $attempt['state'];
        }
        return false;
    }

    public static function googleIdentity(string $jwt, string $audience, string $nonce, callable $fetchCertificates): ?array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3 || strlen($jwt) > 16384) return null;
        [$headerData, $claimsData, $signatureData] = $parts;
        $header = json_decode(self::decode($headerData) ?: '', true);
        $claims = json_decode(self::decode($claimsData) ?: '', true);
        $signature = self::decode($signatureData);
        $kid = $header['kid'] ?? null;
        if (($header['alg'] ?? '') !== 'RS256' || !is_string($kid) || !$signature || !is_array($claims)) return null;

        $issuer = $claims['iss'] ?? '';
        $email = $claims['email'] ?? '';
        $expires = $claims['exp'] ?? null;
        $issued = $claims['iat'] ?? null;
        if (!in_array($issuer, ['https://accounts.google.com', 'accounts.google.com'], true)
            || ($claims['aud'] ?? null) !== $audience
            || (isset($claims['azp']) && $claims['azp'] !== $audience)
            || !is_int($expires) || $expires <= time()
            || !is_int($issued) || $issued > time() + 60
            || $nonce === '' || !is_string($claims['nonce'] ?? null) || !hash_equals($nonce, $claims['nonce'])
            || ($claims['email_verified'] ?? null) !== true
            || !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !self::validSubject($claims['sub'] ?? null)) {
            return null;
        }

        $certificate = $fetchCertificates()[$kid] ?? null;
        if (!is_string($certificate) || openssl_verify($headerData . '.' . $claimsData, $signature, $certificate, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }
        return ['subject' => $claims['sub'], 'email' => strtolower($email)];
    }

    public static function facebookIdentity(array $debug, array $profile, string $appId): ?array
    {
        $subject = $debug['user_id'] ?? null;
        $email = $profile['email'] ?? '';
        $expires = $debug['expires_at'] ?? null;
        $dataExpires = $debug['data_access_expires_at'] ?? null;
        if (($debug['is_valid'] ?? null) !== true || ($debug['type'] ?? null) !== 'USER'
            || !is_string($debug['app_id'] ?? null) || !hash_equals($appId, $debug['app_id'])
            || !is_int($expires) || ($expires !== 0 && $expires <= time())
            || ($dataExpires !== null && (!is_int($dataExpires) || ($dataExpires !== 0 && $dataExpires <= time())))
            || !self::validSubject($subject) || ($profile['id'] ?? null) !== $subject
            || !is_string($email) || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            return null;
        }
        return ['subject' => $subject, 'email' => strtolower($email)];
    }

    public static function validSubject(mixed $subject): bool
    {
        return is_string($subject) && preg_match('/\A[A-Za-z0-9._~-]{1,255}\z/', $subject) === 1;
    }

    private static function decode(string $base64url): string|false
    {
        if (preg_match('/\A[A-Za-z0-9_-]+\z/', $base64url) !== 1) return false;
        return base64_decode(strtr($base64url, '-_', '+/'), true);
    }
}
