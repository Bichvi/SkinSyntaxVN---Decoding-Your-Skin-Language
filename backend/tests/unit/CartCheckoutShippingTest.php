<?php
// Real web checkout controller + view, in-memory catalog/customer/order fixtures only.
require_once __DIR__ . '/support/FakeMongo.php';
class_alias(FakeDb::class, 'MongoDB\\Database');
require_once __DIR__ . '/../../app/controllers/HomeController.php';
require_once __DIR__ . '/../../app/services/CommerceCsrf.php';
define('BASE_URL', '');
define('VIEW_DIR', dirname(__DIR__, 3) . '/frontend/views');
function current_user(): array { return ['id' => 'fixture', 'email' => 'fixture@example.test', 'ho_ten' => 'Fixture']; }
function current_role(): string { return 'khach_hang'; }
function is_logged_in(): bool { return true; }
function h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function vnd($value): string { return number_format((int)$value, 0, ',', '.') . ' ₫'; }
function resolve_image_url($value): string { return ''; }
function default_placeholder_image(): string { return ''; }
function set_flash($type, $message): void { if ($type === 'error') throw new RuntimeException($message); }
function redirect($url): void {
    if (!str_contains($url, 'r=camon')) throw new RuntimeException('Unexpected redirect: ' . $url);
}
final class WebShippingProducts extends SanPham {
    public int $price = 350000;
    public function __construct() {}
    public function findById($id, bool $onlyVisibleOnWebsite = false) {
        return ['ma_san_pham' => '1', 'ten_san_pham' => 'Fixture serum', 'gia_ban' => $this->price, 'so_luong_ton_kho' => 10];
    }
}
final class WebShippingOrders extends HoaDon {
    public ?array $payload = null;
    public function __construct() {}
    public function taoDonHang(array $payload): int { $this->payload = $payload; return 1; }
}
final class WebShippingCustomers extends FakeCollection {
    public function findOne(array $filter, array $opts = []) {
        $email = $filter['email'] ?? null;
        foreach ($this->docs as $doc) {
            if ($email instanceof \MongoDB\BSON\Regex
                && preg_match('/' . $email->getPattern() . '/' . $email->getFlags(), $doc['email'])) return $doc;
        }
        return null;
    }
}
final class WebShippingDatabase extends FakeDb {
    public WebShippingCustomers $khach_hang;
    public function __construct() { $this->khach_hang = new WebShippingCustomers(); }
}

$db = new WebShippingDatabase();
$db->khach_hang->docs = [[
    'ma_kh' => 1, 'email' => 'fixture@example.test', 'ho_ten' => 'Fixture',
    'so_dien_thoai' => '0901234123', 'dia_chi' => '12 Nguyen Hue, TP.HCM', 'diemtl' => 100,
]];
$reflection = new ReflectionClass(HomeController::class);
$controller = $reflection->newInstanceWithoutConstructor();
$products = new WebShippingProducts();
$orders = new WebShippingOrders();
foreach (['pdo' => $db, 'model' => $products, 'hoaDonModel' => $orders] as $name => $value) {
    $reflection->getProperty($name)->setValue($controller, $value);
}
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'live-filter'; // Render the actual view without shared page layout.
foreach ([349999 => 30000, 350000 => 0, 350001 => 0] as $price => $expectedFee) {
    $products->price = $price;
    $subtotal = 2 * $price;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SESSION = ['checkout_items' => ['1' => 2], 'checkout_points' => ['points' => 10]];
    ob_start();
    $controller->thanhtoan();
    $html = ob_get_clean();
    $expectedLabel = $expectedFee > 0 ? vnd($expectedFee) : 'Miễn phí';
    if (!str_contains($html, '<span>Phí vận chuyển</span><strong>' . $expectedLabel . '</strong>')
        || !str_contains($html, '<span>Tổng thanh toán</span><strong>' . vnd($subtotal - 10000 + $expectedFee) . '</strong>')) {
        throw new RuntimeException('Checkout view total disagrees with shipping policy');
    }
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = [
        'commerce_csrf' => CommerceCsrf::token(), 'checkout_key' => $_SESSION['commerce_checkout_key'],
        'hinh_thuc_thanh_toan' => 'cod', 'address_choice' => 'default',
    ];
    $controller->xulydathang();
    if (($orders->payload['phi_van_chuyen'] ?? -1) !== $expectedFee
        || ($orders->payload['tam_tinh'] ?? -1) !== $subtotal
        || ($orders->payload['tien_giam_diem'] ?? -1) !== 10000) {
        throw new RuntimeException('Order payload disagrees with checkout preview');
    }
}
echo "PASS web checkout view and order payload agree below/at/above threshold, before points\n";
