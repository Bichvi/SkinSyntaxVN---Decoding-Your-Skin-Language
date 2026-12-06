<?php

final class LiveKitConfig {
    public static function env(string $name): string {
        return trim((string)(function_exists('ss_env') ? ss_env($name, '') : (getenv($name) ?: '')));
    }

    public static function publicUrl(): string {
        return self::env('LIVEKIT_URL');
    }

    public static function roomServiceUrl(): string {
        return self::httpUrl(self::env('LIVEKIT_INTERNAL_URL') ?: self::publicUrl());
    }

    public static function httpUrl(string $url): string {
        return rtrim(preg_replace('/^ws(s?):/i', 'http$1:', $url) ?? '', '/');
    }

    public static function valid(): bool {
        $url = self::publicUrl();
        $host = (string)parse_url($url, PHP_URL_HOST);
        $internal = self::roomServiceUrl();
        $key = self::env('LIVEKIT_API_KEY');
        $secret = self::env('LIVEKIT_API_SECRET');
        return preg_match('~^wss?://~i', $url) && self::validHttp(self::httpUrl($url)) &&
            self::validHttp($internal) && $host !== 'your-livekit-domain.livekit.cloud' &&
            preg_match('/^[A-Za-z0-9_-]+$/D', $key) &&
            preg_match('/^[A-Za-z0-9_+\/=.-]+$/D', $secret) &&
            !in_array(strtolower($key), ['your_key', 'devkey'], true) &&
            !in_array(strtolower($secret), ['your_secret', 'secret'], true);
    }

    private static function validHttp(string $url): bool {
        $parts = parse_url($url);
        return filter_var($url, FILTER_VALIDATE_URL) !== false && is_array($parts) &&
            in_array($parts['scheme'] ?? '', ['http', 'https'], true) &&
            !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) &&
            !isset($parts['query']) && !isset($parts['fragment']) &&
            empty(trim($parts['path'] ?? '', '/'));
    }

    public static function diagnosis(int $status): array {
        return match ($status) {
            200 => ['ok' => true, 'code' => 'ready', 'message' => 'Đã kết nối LiveKit Cloud.'],
            401, 403 => ['ok' => false, 'code' => 'credentials', 'message' => 'LiveKit từ chối xác thực. Kiểm tra URL, API Key và API Secret thuộc cùng dự án.'],
            429 => ['ok' => false, 'code' => 'quota', 'message' => 'LiveKit đang giới hạn yêu cầu hoặc tài nguyên. Kiểm tra Usage và Quotas của dự án, rồi thử lại.'],
            0 => ['ok' => false, 'code' => 'network', 'message' => 'Máy chủ không kết nối được LiveKit. Kiểm tra DNS, TLS và địa chỉ RoomService.'],
            default => ['ok' => false, 'code' => 'unavailable', 'message' => 'LiveKit chưa sẵn sàng. Kiểm tra trạng thái dịch vụ và cấu hình dự án.'],
        };
    }
}
