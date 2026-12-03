<?php
declare(strict_types=1);

/** Operational values live in the same authored source rendered by SupportKnowledge. */
final class CommercePolicy
{
    public static function rules(): array
    {
        $data = json_decode((string)file_get_contents(__DIR__ . '/../content/support.json'), true, 512, JSON_THROW_ON_ERROR);
        return $data['commerce_policy'] ?? [];
    }

    public static function reasons(): array
    {
        return [
            'defective' => 'Sản phẩm có lỗi hoặc dấu hiệu không bảo đảm chất lượng',
            'wrong_item' => 'Giao sai sản phẩm',
            'missing_item' => 'Giao thiếu sản phẩm',
            'damaged' => 'Hư hỏng khi nhận hàng',
            'not_described' => 'Không đúng mô tả',
            'reaction' => 'Phản ứng bất thường khi sử dụng, cần kiểm tra',
            'changed_mind' => 'Đổi ý, sản phẩm còn nguyên seal',
            'other' => 'Lý do khác cần nhân viên xác minh',
        ];
    }

    public static function status(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        return [
            'chờ xử lý'=>'pending', 'cho_xu_ly'=>'pending', 'chờ thanh toán'=>'pending',
            'đã xác nhận'=>'confirmed', 'da_xac_nhan'=>'confirmed',
            'đang giao'=>'shipping', 'dang_giao'=>'shipping',
            'hoàn thành'=>'completed', 'hoan_thanh'=>'completed',
            'đã hủy'=>'cancelled', 'da_huy'=>'cancelled', 'canceled'=>'cancelled',
        ][$value] ?? $value;
    }

    public static function paid(array $order): bool
    {
        return in_array(mb_strtolower(trim((string)($order['payment_status'] ?? ''))), ['paid','refunded','partially_refunded'], true)
            || in_array(mb_strtolower(trim((string)($order['status_thanh_toan'] ?? ''))), ['đã thanh toán','da thanh toan','paid'], true);
    }

    public static function timestamp(mixed $value): int
    {
        if ($value instanceof \MongoDB\BSON\UTCDateTime) return $value->toDateTime()->getTimestamp();
        return is_string($value) ? (strtotime($value) ?: 0) : 0;
    }

    public static function labels(): array
    {
        return ['requested'=>'Chờ duyệt','accepted'=>'Đã tiếp nhận, chờ duyệt','approved'=>'Đã duyệt',
            'awaiting_return'=>'Chờ nhận hàng hoàn trả','exchange_manual'=>'Đang xử lý đổi hàng',
            'rejected'=>'Đã từ chối','received'=>'Đã nhận và kiểm tra hàng',
            'refund_pending'=>'Chờ hoàn tiền','refund_processing'=>'Đang xử lý hoàn tiền','refund_failed'=>'Hoàn tiền thất bại',
            'refunded'=>'Hoàn tất hoàn tiền','closed'=>'Hoàn tất'];
    }

    public static function refundLabels(): array
    {
        return ['pending'=>'Chờ hoàn tiền','processing'=>'Đang xử lý','refunded'=>'Đã hoàn tiền','failed'=>'Hoàn tiền thất bại'];
    }

    public static function refundState(array $request): string
    {
        return ($request['status'] ?? '')==='refunded'?'refunded':(string)($request['refund_state'] ?? 'pending');
    }

    public static function recordedAmount(array $request): int
    {
        return (int)($request['refund_recorded_amount'] ?? (($request['status'] ?? '')==='refunded'?($request['refund_amount'] ?? 0):0));
    }

    public static function paymentLabel(string $method): string
    {
        return ['cod'=>'COD','bank_transfer_qr'=>'QR / SePay','vnpay'=>'VNPAY'][$method] ?? 'Chưa xác định';
    }
}
