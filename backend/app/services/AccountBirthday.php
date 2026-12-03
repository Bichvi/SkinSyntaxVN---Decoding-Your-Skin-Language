<?php
declare(strict_types=1);

/** Date-only customer profile data. Legacy years never imply a month or day. */
final class AccountBirthday
{
    public static function today(): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    }

    public static function parse(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value)
            || preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts) !== 1
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])
            || $value < '1900-01-01'
            || $value > self::today()) {
            throw new InvalidArgumentException('Ngày sinh phải là ngày hợp lệ, từ 01/01/1900 đến hôm nay (YYYY-MM-DD).');
        }
        return $value;
    }

    public static function fields(array $customer): array
    {
        try {
            $date = self::parse($customer['ngay_sinh'] ?? null);
        } catch (InvalidArgumentException) {
            $date = null;
        }
        return [
            'ngay_sinh' => $date,
            'nam_sinh' => $date !== null ? (int)substr($date, 0, 4) : ($customer['nam_sinh'] ?? null),
        ];
    }
}
