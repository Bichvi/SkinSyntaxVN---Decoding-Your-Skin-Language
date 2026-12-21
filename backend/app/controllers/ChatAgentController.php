<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/ChatAgentGate.php';
require_once __DIR__ . '/../services/ChatAgentAudit.php';
require_once __DIR__ . '/../services/ChatDraftService.php';
require_once __DIR__ . '/../services/ChatOrderConfirmService.php';
require_once __DIR__ . '/../services/ChatOrderOtp.php';
require_once __DIR__ . '/../services/Mailer.php';
require_once __DIR__ . '/../services/ChatAgentToken.php';
require_once __DIR__ . '/../services/AccountAccess.php';
require_once __DIR__ . '/../services/ChatAgentIdentity.php';
require_once __DIR__ . '/../services/ChatCartEffect.php';
require_once __DIR__ . '/../services/ChatSseRelay.php';
require_once __DIR__ . '/../services/RateLimiter.php';
require_once __DIR__ . '/ShopAssistantController.php';
require_once __DIR__ . '/LabelScanController.php';
require_once __DIR__ . '/../services/ChatCatalogContext.php';
require_once __DIR__ . '/../services/ChatOrderReceipts.php';

final class ChatAgentController
{
    public function __construct(
        private $db = null,
        private ?ChatOrderConfirmService $confirmService = null,
        private ?ChatAgentGate $gate = null,
        private ?RateLimiter $limiter = null,
        private ?ChatAgentAudit $audit = null,
        private $loggedInResolver = null,
        private $userResolver = null,
        private $csrfResolver = null,
        private $bodyReader = null,
        private $purchaseEnabledResolver = null,
        private $clock = null,
        private ?string $internalSecret = null,
        private $profileResolver = null,
        private ?ChatOrderOtp $otp = null,
        private $mailer = null,
        private ?ChatOrderReceipts $orderReceipts = null
    ) {
    }

    public function draftCard(): void
    {
        $this->jsonHeaders();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            $this->respond(['error' => 'Method not allowed'], 405);
            return;
        }
        $user = $this->user();
        $sub = ChatAgentIdentity::subFor($user);
        if (!$this->loggedIn() || $sub === '') {
            $this->respond(['error' => 'Authentication required'], 401);
            return;
        }
        $gate = $this->gate ??= self::defaultGate();
        if (!$gate->agentEnabled() || !$gate->purchaseEnabled() || $this->isStaff($user)) {
            $this->respond(['error' => 'Not found'], 404);
            return;
        }
        $batch = isset($_GET['draft_ids']);
        $raw = $batch ? ($_GET['draft_ids'] ?? '') : ($_GET['draft_id'] ?? '');
        $ids = is_string($raw) ? array_values(array_unique(explode(',', $raw))) : [];
        if (!$ids || count($ids)>50 || array_filter($ids, static fn($id)=>!preg_match('/^[a-f0-9]{32}$/D', $id))) {
            $this->respond(['error' => 'Not found'], 404);
            return;
        }
        try {
            $completed = ($this->orderReceipts ?? new ChatOrderReceipts($this->db))->forDrafts($ids, $user);
            $results = [];
            foreach ($ids as $id) {
                if (isset($completed[$id])) $results[$id]=['ok'=>true,'status'=>'created','receipt'=>$completed[$id]];
                elseif ($id===end($ids)) {
                    $card=$this->service()->draftCard($id,$sub);
                    $results[$id]=$card===null?['error'=>'Not found']:['ok'=>true,'status'=>'pending','card'=>$card];
                } else $results[$id]=['error'=>'Not found'];
            }
            $result=$results[$ids[0]];
            $this->respond($batch?['ok'=>true,'results'=>$results]:$result, $batch || !empty($result['ok']) ? 200 : 404);
        } catch (Throwable $e) {
            $this->respond(['error' => 'Chưa tải được đơn nháp. Bạn thử lại sau nhé.'], 503);
        }
    }

    public function stream(): void
    {
        $gate = $this->gate ??= self::defaultGate();
        $internalSecret = $this->internalSecret ?? (defined('CHAT_AGENT_INTERNAL_SECRET') ? (string)CHAT_AGENT_INTERNAL_SECRET : '');
        if (!$gate->agentEnabled() || $internalSecret === '') {
            // Not enabled or not configured: let the widget fall back to the legacy assistant.
            $this->jsonHeaders();
            $this->respond(['fallback' => true], 404);
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->jsonHeaders();
            $this->respond(['error' => 'Method not allowed'], 405);
            return;
        }

        $contentType = strtolower(trim((string)($_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? ''))));
        if ($contentType !== 'application/json' && !str_starts_with($contentType, 'application/json;')) {
            $this->jsonHeaders();
            $this->respond(['error' => 'Unsupported media type'], 415);
            return;
        }
        try {
            $this->checkOrigin();
        } catch (DomainException $e) {
            $this->jsonHeaders();
            $this->respond(['error' => $e->getMessage()], 403);
            return;
        }

        $rawBody = $this->readStreamBody();
        if (strlen($rawBody) > 8192) {
            $this->jsonHeaders();
            $this->respond(['error' => 'Yêu cầu quá dài.'], 413);
            return;
        }

        $body = json_decode($rawBody, true);
        if (!is_array($body)) {
            $this->jsonHeaders();
            $this->respond(['error' => 'Yêu cầu không hợp lệ.'], 400);
            return;
        }

        $message = trim((string)($body['message'] ?? ''));
        $messageLength = function_exists('mb_strlen') ? mb_strlen($message, 'UTF-8') : strlen($message);
        if ($messageLength < 1 || $messageLength > 2000) {
            $this->jsonHeaders();
            $this->respond(['error' => 'Tin nhắn phải có từ 1 đến 2000 ký tự.'], 400);
            return;
        }

        $loggedIn = $this->loggedIn();
        $user = $this->user();
        $sub = ChatAgentIdentity::subFor($user);
        if ($loggedIn && $sub === '') {
            $this->jsonHeaders();
            $this->respond(['error' => 'Phiên đăng nhập không hợp lệ.'], 401);
            return;
        }
        $ident = $loggedIn ? $sub : RateLimiter::clientIdentity();
        $limiter = $this->limiter ?? RateLimiter::shared();
        if ($ident !== null) {
            foreach ([['chat_agent_msg', 20, 60], ['chat_agent_day', 300, 86400]] as [$scope, $limit, $window]) {
                $rate = $limiter->hit($scope, $ident, $limit, $window);
                if (empty($rate['allowed'])) {
                    $this->jsonHeaders();
                    $this->respond(['error' => 'rate_limited', 'retry_after' => (int)($rate['retry_after'] ?? 0)], 429);
                    return;
                }
            }
        }

        $conversationId = trim((string)($body['conversation_id'] ?? ''));
        $outboundBody = $this->buildOutboundBody($body, $loggedIn, $user, $message);

        $agentToken = null;
        $scopes = $gate->scopesFor($loggedIn, $this->isStaff($user));
        $tokenSecret = defined('CHAT_AGENT_TOKEN_SECRET') ? (string)CHAT_AGENT_TOKEN_SECRET : '';
        $email = trim((string)($user['email'] ?? ''));
        if ($loggedIn && $sub !== '' && $email !== '' && $tokenSecret !== '') {
            try {
                $agentToken = ChatAgentToken::issue([
                    'sub' => $sub,
                    'em' => $email,
                    'sid' => $conversationId,
                    'scope' => $scopes,
                    'auth_context' => $_SESSION['auth_context'] ?? null,
                ], $tokenSecret);
            } catch (Throwable $e) {
                $agentToken = null;
            }
        }

        $request = self::buildOutboundRequest($outboundBody, $agentToken, $internalSecret);

        $sessionId = session_status() === PHP_SESSION_ACTIVE ? session_id() : '';
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        ini_set('session.use_cookies', '0');
        ini_set('session.cache_limiter', '');
        if (!headers_sent()) {
            header('Content-Type: text/event-stream');
            header('Cache-Control: no-cache');
            header('X-Accel-Buffering: no');
        }
        while (ob_get_level()) {
            ob_end_flush();
        }
        ignore_user_abort(false);
        http_response_code(200);

        $out = static function (string $raw): void {
            echo $raw;
            if (function_exists('ob_flush')) {
                @ob_flush();
            }
            flush();
        };
        $applyEffect = function (array $effect) use ($sub, $sessionId): ?int {
            $secret = defined('CHAT_AGENT_TOKEN_SECRET') ? (string)CHAT_AGENT_TOKEN_SECRET : '';
            return self::applyCartEffectAfterStream($effect, $secret, $sub, $sessionId);
        };

        // The LLM only ever sees the masked receiver; the customer's own card gets the full phone/address.
        $transformUi = function (array $event) use ($loggedIn, $sub): array {
            $card = $event['payload'] ?? null;
            if (!$loggedIn || $sub === '' || !is_array($card) || trim((string)($card['draft_id'] ?? '')) === '') {
                return $event;
            }
            $event['payload'] = $this->service()->enrichCard($card, $sub);
            return $event;
        };
        $relay = new ChatSseRelay($out, $applyEffect, $transformUi);
        $curlError = '';
        $status = 0;
        $contentType = '';
        if (function_exists('curl_init')) {
            $ch = curl_init(defined('AI_AGENT_ENDPOINT') ? AI_AGENT_ENDPOINT : 'http://127.0.0.1:5002/api/agent/chat');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => $request['headers'],
                CURLOPT_POSTFIELDS => json_encode($request['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                CURLOPT_TIMEOUT => 60,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$status, &$contentType): int {
                    if (preg_match('/^HTTP\/\S+\s+(\d{3})/i', trim($line), $matches) === 1) {
                        $status = (int)$matches[1];
                        $contentType = '';
                    } elseif (stripos($line, 'Content-Type:') === 0) {
                        $contentType = trim(substr($line, strlen('Content-Type:')));
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($relay, &$status, &$contentType): int {
                    if (connection_aborted()) {
                        return 0;
                    }
                    return ChatAgentController::acceptsEventStreamResponse($status, $contentType)
                        ? $relay->feed($chunk)
                        : 0;
                },
            ]);
            curl_exec($ch);
            $curlError = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } else {
            $curlError = 'cURL not available';
        }

        if (!$relay->hasTerminal()) {
            if ($curlError !== '' || !self::acceptsEventStreamResponse($status, $contentType)) {
                $relay->fail();
            } else {
                $relay->finish();
            }
        }
    }

    public static function buildOutboundRequest(array $body, ?string $agentToken, string $internalSecret): array
    {
        $headers = [
            'Content-Type: application/json',
            'X-Internal-Token: ' . $internalSecret,
        ];
        if ($agentToken !== null && trim($agentToken) !== '') {
            $headers[] = 'X-Agent-Token: ' . $agentToken;
        }
        return ['headers' => $headers, 'body' => $body];
    }

    public static function acceptsEventStreamResponse(int $status, string $contentType): bool
    {
        return $status === 200 && str_starts_with(strtolower(trim($contentType)), 'text/event-stream');
    }

    public static function applyCartEffectAfterStream(
        array $effect,
        string $secret,
        string $sub,
        string $expectedSessionId
    ): ?int {
        if (@session_start() === false) {
            error_log('chat_cart_effect: session_start_failed');
            return null;
        }

        try {
            if (session_id() !== $expectedSessionId) {
                error_log('chat_cart_effect: session_id_mismatch');
                return null;
            }
            if (!ChatCartEffect::verify($effect, $secret, $sub)) {
                error_log('chat_cart_effect: bad');
                return null;
            }
            if (!ChatCartEffect::apply($effect, $_SESSION)) {
                error_log('chat_cart_effect: replayed');
                return null;
            }
            return array_sum(array_map('intval', (array)($_SESSION['gio_hang'] ?? [])));
        } catch (Throwable $e) {
            error_log('chat_cart_effect: invalid');
            return null;
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
        }
    }

    public function confirm(): void
    {
        $this->jsonHeaders();
        $auditActor = '';
        $auditParams = ['draft_id' => '', 'payment_method' => ''];
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                throw new DomainException('Chỉ nhận yêu cầu POST.', 405);
            }
            $raw = $this->readBody();
            if (strlen($raw) > 4096) throw new DomainException('Yêu cầu quá dài.', 413);
            $body = json_decode($raw, true);
            if (!is_array($body)) throw new DomainException('Yêu cầu không hợp lệ.', 400);
            $auditParams['draft_id'] = trim((string)($body['draft_id'] ?? ''));
            $auditParams['payment_method'] = trim((string)($body['payment_method'] ?? ''));
            if (!$this->loggedIn()) throw new DomainException('Vui lòng đăng nhập để xác nhận đơn hàng.', 403);

            $user = $this->withIdentity($this->user());
            $auditActor = (string)($user['sub'] ?? '');
            if ($this->isStaff($user)) throw new DomainException('Tài khoản nhân viên không thể đặt hàng.', 403);

            $csrf = $body['csrf'] ?? '';
            $expectedCsrf = (string)($this->csrfResolver !== null ? ($this->csrfResolver)() : ShopAssistantController::csrfToken());
            if (!is_string($csrf) || $csrf === '' || !hash_equals($expectedCsrf, $csrf)) {
                throw new DomainException('Phiên xác nhận không hợp lệ. Vui lòng tải lại trang.', 403);
            }
            $this->checkOrigin();

            $sub = trim((string)($user['sub'] ?? ''));
            if ($sub === '') throw new DomainException('Phiên đăng nhập không hợp lệ.', 403);
            $rate = ($this->limiter ?? RateLimiter::shared())->hit('chat_order_confirm', $sub, 5, 600);
            if (empty($rate['allowed'])) throw new DomainException('Bạn thao tác quá nhanh. Vui lòng thử lại sau.', 429);

            if (!$this->purchaseEnabled()) throw new DomainException('Tính năng đặt hàng từ trợ lý đang tạm tắt.', 403);
            $draftId = trim((string)($body['draft_id'] ?? ''));
            if ($draftId === '' || strlen($draftId) > 128) throw new DomainException('Bản nháp đơn hàng không hợp lệ.', 422);
            $otp = $this->otp();
            $otpInput = is_string($body['otp'] ?? null) ? (string)preg_replace('/\s+/', '', $body['otp']) : '';
            $otp->verify($sub, $draftId, $otpInput);
            $cartContext = null;
            if ($this->db !== null) {
                require_once __DIR__.'/../services/AccountCartBridge.php';
                $cartContext = AccountCartBridge::begin($this->db, false);
                if ($cartContext === null) throw new DomainException('Chưa đồng bộ được giỏ hàng. Bạn thử lại nhé.',503);
            }
            $result = $this->service()->confirm($draftId, $user, $_SESSION);
            $auditParams['payment_method'] = (string)($result['payment_method'] ?? ($result['card']['payment_method'] ?? $auditParams['payment_method']));
            $outcome = (string)($result['status'] ?? 'created');
            if ($outcome === 'created') {
                if ($cartContext !== null) AccountCartBridge::finish($this->db, $cartContext);
                $result['cart_count']=array_sum(array_map('intval',(array)($_SESSION['gio_hang'] ?? [])));
                $auditParams['order_id'] = (int)($result['order_id'] ?? 0);
                $otp->consume($sub);
            } elseif ($outcome === 'changed') {
                $newDraftId = trim((string)($result['card']['draft_id'] ?? ''));
                if ($newDraftId !== '') $otp->rebind($sub, $newDraftId);
            }
            $this->audit($auditActor, $auditParams, $outcome);
            $this->respond(['ok' => true] + $result, 200);
        } catch (DomainException $e) {
            $this->fillAuditPaymentMethod($auditParams);
            $code = $this->errorCode($e);
            $this->audit($auditActor, $auditParams, 'rejected:' . $code);
            $status = (int)$e->getCode();
            if ($status < 400 || $status > 599) $status = 400;
            $this->respond([
                'ok' => false,
                'code' => $code,
                'message' => $e->getMessage(),
            ], $status);
        } catch (Throwable $e) {
            $this->fillAuditPaymentMethod($auditParams);
            $this->audit($auditActor, $auditParams, 'error');
            $this->respond(['ok' => false, 'code' => 'server_error', 'message' => 'Không thể xác nhận đơn hàng lúc này.'], 500);
        }
    }

    public function sendOtp(): void
    {
        $this->jsonHeaders();
        $auditActor = '';
        $auditParams = ['draft_id' => ''];
        $action = 'chat_order_otp_send';
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                throw new DomainException('Chỉ nhận yêu cầu POST.', 405);
            }
            $raw = $this->readBody();
            if (strlen($raw) > 4096) throw new DomainException('Yêu cầu quá dài.', 413);
            $body = json_decode($raw, true);
            if (!is_array($body)) throw new DomainException('Yêu cầu không hợp lệ.', 400);
            $auditParams['draft_id'] = trim((string)($body['draft_id'] ?? ''));
            if (!$this->loggedIn()) throw new DomainException('Vui lòng đăng nhập để xác nhận đơn hàng.', 403);

            $user = $this->withIdentity($this->user());
            $auditActor = (string)($user['sub'] ?? '');
            if ($this->isStaff($user)) throw new DomainException('Tài khoản nhân viên không thể đặt hàng.', 403);

            $csrf = $body['csrf'] ?? '';
            $expectedCsrf = (string)($this->csrfResolver !== null ? ($this->csrfResolver)() : ShopAssistantController::csrfToken());
            if (!is_string($csrf) || $csrf === '' || !hash_equals($expectedCsrf, $csrf)) {
                throw new DomainException('Phiên xác nhận không hợp lệ. Vui lòng tải lại trang.', 403);
            }
            $this->checkOrigin();

            $sub = trim((string)($user['sub'] ?? ''));
            if ($sub === '') throw new DomainException('Phiên đăng nhập không hợp lệ.', 403);
            $rate = ($this->limiter ?? RateLimiter::shared())->hit('chat_order_otp', $sub, 3, 600);
            if (empty($rate['allowed'])) throw new DomainException('Bạn yêu cầu mã quá nhiều lần. Vui lòng thử lại sau.', 429);

            if (!$this->purchaseEnabled()) throw new DomainException('Tính năng đặt hàng từ trợ lý đang tạm tắt.', 403);
            $draftId = trim((string)($body['draft_id'] ?? ''));
            if ($draftId === '' || strlen($draftId) > 128) throw new DomainException('Bản nháp đơn hàng không hợp lệ.', 422);
            if (!$this->service()->isDraftOpenFor($draftId, $sub)) {
                throw new DomainException('Không tìm thấy bản nháp đơn hàng.', 404);
            }
            $email = trim((string)($user['email'] ?? ''));
            if ($email === '' || !Mailer::validAddress($email)) {
                throw new DomainException('Tài khoản chưa có email hợp lệ để nhận mã xác nhận.', 422);
            }

            $otp = $this->otp();
            $code = $otp->issue($sub, $draftId);
            $mailer = $this->mailer();
            $subject = 'SkinSyntax - Mã xác nhận đơn hàng';
            $sent = false;
            try {
                $html = self::otpEmailHtml($code);
                $sent = $mailer instanceof Mailer
                    ? $mailer->send($email, $subject, $html)
                    : (bool)$mailer($email, $subject, $html);
            } catch (Throwable $e) {
                $sent = false;
            }
            if (!$sent) {
                $otp->consume($sub);
                throw new ChatOrderOtpException('Không gửi được email xác nhận. Vui lòng thử lại sau.', 502, 'mail_failed');
            }
            if ($mailer instanceof Mailer && $mailer->isDemo()) {
                error_log('[chat_order_otp demo] code=' . $code);
            }
            $this->audit($auditActor, $auditParams, 'sent', $action);
            $this->respond([
                'ok' => true,
                'email_masked' => Mailer::maskEmail($email),
                'expires_in' => ChatOrderOtp::TTL,
                'resend_in' => ChatOrderOtp::COOLDOWN,
            ], 200);
        } catch (DomainException $e) {
            $code = $this->errorCode($e);
            $this->audit($auditActor, $auditParams, 'rejected:' . $code, $action);
            $status = (int)$e->getCode();
            if ($status < 400 || $status > 599) $status = 400;
            $this->respond(['ok' => false, 'code' => $code, 'message' => $e->getMessage()], $status);
        } catch (Throwable $e) {
            $this->audit($auditActor, $auditParams, 'error', $action);
            $this->respond(['ok' => false, 'code' => 'server_error', 'message' => 'Không thể gửi mã xác nhận lúc này.'], 500);
        }
    }

    public static function otpEmailHtml(string $code): string
    {
        $safe = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        return '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:16px">'
            . '<h2 style="margin:0 0 12px">SkinSyntax</h2>'
            . '<p>Mã xác nhận đơn hàng của bạn là:</p>'
            . '<p style="font-size:32px;font-weight:bold;letter-spacing:6px;margin:12px 0">' . $safe . '</p>'
            . '<p>Mã có hiệu lực trong 5 phút. Vui lòng không chia sẻ mã này với bất kỳ ai.</p>'
            . '<p style="color:#888;font-size:12px">Nếu bạn không yêu cầu, hãy bỏ qua email này.</p></div>';
    }

    private function otp(): ChatOrderOtp
    {
        if ($this->otp !== null) return $this->otp;
        if (!isset($_SESSION) || !is_array($_SESSION)) $_SESSION = [];
        return $this->otp = new ChatOrderOtp($_SESSION, is_callable($this->clock) ? $this->clock : null);
    }

    /** @return Mailer|callable */
    private function mailer()
    {
        return $this->mailer ??= Mailer::fromEnv();
    }

    private function service(): ChatOrderConfirmService
    {
        if ($this->confirmService !== null) return $this->confirmService;
        if ($this->db === null) throw new RuntimeException('Draft database unavailable');
        require_once __DIR__ . '/../models/HoaDon.php';
        require_once __DIR__ . '/../models/SanPham.php';
        require_once __DIR__ . '/../models/Voucher.php';
        require_once __DIR__ . '/../models/CustomerVoucher.php';
        require_once __DIR__ . '/../models/FlashSaleCampaign.php';
        require_once __DIR__ . '/../models/TaiKhoan.php';
        $store = new MongoChatDraftStore($this->db);
        $voucher = new Voucher($this->db);
        $core = new CheckoutCore(
            $this->db,
            new SanPham($this->db),
            $voucher,
            new CustomerVoucher($this->db),
            fn(string $id, array $product) => (new FlashSaleCampaign($this->db))->resolveEffectivePrice($id, null, $product)
        );
        $clock = $this->clock ?? static fn(): int => time();
        $drafts = new ChatDraftService($store, $core, $clock, static fn(string $code, int $subtotal): array => $voucher->validateForCheckout($code, $subtotal));
        $orders = new HoaDon($this->db);
        return new ChatOrderConfirmService(
            $drafts,
            $store,
            $core,
            static fn(array $payload): int => $orders->taoDonHang($payload),
            $clock,
            static fn(int $orderId): ?array => $orders->getOrderById($orderId)
        );
    }

    private function readBody(): string
    {
        if ($this->bodyReader !== null) return (string)($this->bodyReader)();
        return (string)file_get_contents('php://input', false, null, 0, 4097);
    }

    private function readStreamBody(): string
    {
        if ($this->bodyReader !== null) return (string)($this->bodyReader)();
        return (string)file_get_contents('php://input', false, null, 0, 8193);
    }

    /** Authored support is forwarded for policy keywords and for the store article (address/branch questions). */
    public static function forwardsVerifiedSupport(string $message, ?array $policy): bool
    {
        return $policy !== null && (
            preg_match('/\b(doi tra|hoan tien|voucher|ma giam|phi ship|van chuyen|chinh sach)\b/', SupportKnowledge::fold($message)) === 1
            || ($policy['support_topic'] ?? null) === 'he-thong-cua-hang'
        );
    }

    /** Product ids a guest's widget reports as just shown; logged-in users keep their stored state instead. */
    public static function guestShownProductIds(array $body, bool $loggedIn): array
    {
        if ($loggedIn || !is_array($body['recent_shown_product_ids'] ?? null)) return [];
        $ids = [];
        foreach ($body['recent_shown_product_ids'] as $id) {
            if ((is_string($id) || is_int($id)) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', (string)$id) === 1) $ids[(string)$id] = true;
        }
        return array_map('strval', array_slice(array_keys($ids), 0, 6));
    }

    /** The previous user messages (oldest to newest), at most 3, each cut to 400 characters. */
    public static function recentUserList(array $body): array
    {
        if (!is_array($body['recent_user_messages'] ?? null)) return [];
        return array_values(array_map(
            static fn($text) => mb_substr($text, 0, 400, 'UTF-8'),
            array_slice(array_values(array_filter($body['recent_user_messages'], 'is_string')), -3)
        ));
    }

    /** "Is 21h open?" note for the store/contact articles, from the single contact-hours source. */
    public static function visitTimeNoteFor(string $message, ?array $policy): ?string
    {
        if (!in_array($policy['support_topic'] ?? null, ['he-thong-cua-hang', 'lien-he'], true)) return null;
        return SupportKnowledge::visitTimeNote($message, SupportKnowledge::contact()['hours']);
    }

    /**
     * Builds the JSON body sent to the agent service. The skin profile is resolved server-side
     * from the logged-in account; any client-supplied `profile` is ignored.
     */
    private function buildOutboundBody(array $body, bool $loggedIn, array $user, string $message): array
    {
        $conversationId = trim((string)($body['conversation_id'] ?? ''));
        $outboundBody = [
            'message' => $message,
            'cart_snapshot' => $this->cartSnapshot(),
        ];
        if ($conversationId !== '') {
            $outboundBody['conversation_id'] = $conversationId;
        }
        // Self-reports belong to the guest's current widget conversation, never account/catalog facts.
        if (!$loggedIn && is_array($body['recent_user_messages'] ?? null)) {
            $outboundBody['self_reported_turns'] = array_values(array_map(
                static fn($text) => mb_substr($text, 0, 400, 'UTF-8'),
                array_slice(array_filter($body['recent_user_messages'], 'is_string'), -3)
            ));
        }
        $productId = $body['current_product_id'] ?? null;
        if (is_string($productId) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $productId) === 1) {
            $outboundBody['current_product_id'] = $productId;
        }
        $email = trim((string)($user['email'] ?? ''));
        if ($loggedIn && $email !== '') {
            $profile = $this->resolveProfile($email);
            if (is_array($profile) && $profile !== []) {
                $outboundBody['profile'] = $profile;
            }
        }
        $scanned = self::scannedProductFromSession(
            isset($_SESSION) && is_array($_SESSION) ? $_SESSION : [],
            (int)(is_callable($this->clock) ? ($this->clock)() : time()),
            is_string($body['scan_message_id'] ?? null) ? $body['scan_message_id'] : ''
        );
        if ($scanned !== null) {
            $outboundBody['scanned_product'] = $scanned;
        }
        $catalog = ChatCatalogContext::load($this->db, $message, $outboundBody['current_product_id'] ?? null, $outboundBody['cart_snapshot'], self::recentUserList($body));
        if ($catalog !== []) $outboundBody['catalog_context'] = $catalog;
        // A guest has no stored conversation state: tell the agent which cards it just saw ("cái thứ 2").
        $shownIds = self::guestShownProductIds($body, $loggedIn);
        $shown = $shownIds ? ChatCatalogContext::shownProducts($this->db, $shownIds) : [];
        if ($shown !== []) $outboundBody['shown_products'] = $shown;
        // Authored policy is a server fact, never accepted from the browser/model.
        $support = new SupportKnowledge();
        $policy = $support->answer($message, defined('BASE_URL') ? BASE_URL : '');
        if (self::forwardsVerifiedSupport($message, $policy)) {
            $article = $support->article($policy['support_topic']);
            $parts = [$policy['answer']];
            $visitNote = self::visitTimeNoteFor($message, $policy);
            if ($visitNote !== null) array_unshift($parts, $visitNote);
            foreach ($article['sections'] ?? [] as $section) {
                $lines = [];
                foreach ($section['items'] ?? [] as $item) {
                    $text = SupportKnowledge::itemText($item);
                    if ($text !== '') $lines[] = $text;
                    foreach (SupportKnowledge::itemDetails($item) as $detail) $lines[] = $detail;
                }
                if ($lines) $parts[] = $section['title']."\n- ".implode("\n- ", $lines);
            }
            $outboundBody['verified_support'] = ['answer'=>implode("\n\n", $parts), 'sources'=>$policy['sources']];
        }
        return $outboundBody;
    }

    /**
     * Bản tóm tắt lần chụp nhãn gần nhất (do LabelScanController ghi vào SESSION), còn hạn và đúng dạng; nếu không thì null.
     */
    public static function scannedProductFromSession(array $session, int $now, string $messageId = ''): ?array
    {
        $snap = $session[LabelScanController::SESSION_KEY] ?? null;
        if (!is_array($snap)) {
            return null;
        }
        if (isset($snap['message_id']) && !hash_equals((string)$snap['message_id'], $messageId)) return null;
        $owner = hash('sha256', strtolower(trim((string)($session['user']['email'] ?? 'guest'))));
        if (isset($snap['owner']) && !hash_equals($owner, (string)$snap['owner'])) return null;
        $hasName = is_string($snap['name'] ?? null) && trim($snap['name']) !== '';
        $hasIng = is_array($snap['ingredients'] ?? null) && $snap['ingredients'] !== [];
        if (!$hasName && !$hasIng) {
            return null;
        }
        $at = $snap['scanned_at'] ?? null;
        if (!is_int($at) || $at > $now + 60 || $now - $at > LabelScanController::SESSION_TTL) {
            return null;
        }
        return $snap;
    }

    private function resolveProfile(string $email): ?array
    {
        try {
            if (is_callable($this->profileResolver)) {
                $result = ($this->profileResolver)($email);
                return is_array($result) ? $result : null;
            }
            if ($this->db === null) {
                return null;
            }
            require_once __DIR__ . '/../models/TaiKhoan.php';
            $model = new TaiKhoan($this->db);
            $skin = $model->getSelectedSkinProfileByEmail($email);
            $khachHang = $model->getCustomerForSelectedProfileByEmail($email);
            $profile = self::buildAgentProfile(is_array($skin) ? $skin : null, is_array($khachHang) ? $khachHang : null);
            if (is_array($skin) && trim((string)($skin['profile_id'] ?? '')) !== '') {
                $profile['profile_id'] = (string)$skin['profile_id'];
                $profile['profile_name'] = trim((string)($skin['display_name'] ?? 'Hồ sơ của tôi')) ?: 'Hồ sơ của tôi';
                $profile['profile_type'] = (string)($skin['profile_type'] ?? 'self');
            }
            return $profile;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Pure mapping from account rows to the canonical agent profile
     * (skin_type, concerns, goal, avoid_ingredients, budget_max). Empty keys are omitted.
     */
    public static function buildAgentProfile(?array $skinProfile, ?array $khachHang): array
    {
        $skinProfile = $skinProfile ?? [];
        $khachHang = $khachHang ?? [];
        $profile = [];

        $skinType = self::cleanProfileText($skinProfile['loai_da'] ?? '');
        if ($skinType !== '' && self::lower($skinType) !== 'chưa xác định') {
            $profile['skin_type'] = $skinType;
        }

        $concernsRaw = trim((string)($skinProfile['van_de_da'] ?? ''));
        if ($concernsRaw === '') {
            $concernsRaw = (string)($khachHang['van_de_da'] ?? '');
        }
        $concerns = self::cleanProfileList($concernsRaw);
        if ($concerns !== []) {
            $profile['concerns'] = $concerns;
        }

        $goal = self::cleanProfileText($khachHang['muc_tieu_cham_soc'] ?? '');
        if ($goal !== '') {
            $profile['goal'] = $goal;
        }

        $avoid = self::cleanProfileList((string)($khachHang['thanh_phan_tranh'] ?? ''));
        if ($avoid !== []) {
            $profile['avoid_ingredients'] = $avoid;
        }

        $budget = (int)($skinProfile['ngan_sach'] ?? 0);
        if ($budget <= 0) {
            $budget = (int)($khachHang['ngan_sach'] ?? 0);
        }
        if ($budget > 0) {
            $profile['budget_max'] = $budget;
        }

        $sensitivity = self::cleanProfileText($khachHang['muc_do_nhay_cam'] ?? '');
        if ($sensitivity !== '') {
            $profile['sensitivity'] = $sensitivity;
        }

        $updatedAt = $khachHang['updated_at'] ?? null;
        $updatedAtIso = '';
        if (is_object($updatedAt) && method_exists($updatedAt, 'toDateTime')) {
            $updatedAtIso = $updatedAt->toDateTime()->format('c');
        } elseif (is_string($updatedAt) && trim($updatedAt) !== '') {
            $updatedAtIso = trim($updatedAt);
        }
        if ($updatedAtIso !== '') {
            $profile['updated_at'] = $updatedAtIso;
        }
        return $profile;
    }

    private static function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    private static function isProfilePlaceholder(string $value): bool
    {
        $v = self::lower(trim($value));
        return $v === ''
            || $v === 'không có'
            || $v === 'không có / không quan tâm'
            || str_starts_with($v, 'chưa ghi nhận');
    }

    private static function cleanProfileText($value): string
    {
        $text = trim((string)$value);
        if (self::isProfilePlaceholder($text)) {
            return '';
        }
        return function_exists('mb_substr') ? mb_substr($text, 0, 200, 'UTF-8') : substr($text, 0, 200);
    }

    private static function cleanProfileList(string $raw): array
    {
        $items = [];
        foreach (explode(',', $raw) as $part) {
            $clean = self::cleanProfileText($part);
            if ($clean !== '') {
                $items[] = $clean;
            }
        }
        return array_slice($items, 0, 10);
    }

    private function cartSnapshot(): array
    {
        try {
            $cart = $_SESSION['gio_hang'] ?? [];
            if (!is_array($cart) || $cart === [] || $this->db === null) {
                return [];
            }

            require_once __DIR__ . '/../models/SanPham.php';
            require_once __DIR__ . '/../models/Voucher.php';
            require_once __DIR__ . '/../models/CustomerVoucher.php';
            require_once __DIR__ . '/../models/FlashSaleCampaign.php';
            require_once __DIR__ . '/../services/CheckoutCore.php';
            $db = $this->db;
            $productModel = new SanPham($db);
            $core = new CheckoutCore(
                $db,
                $productModel,
                new Voucher($db),
                new CustomerVoucher($db),
                static fn(string $id, array $product) => (new FlashSaleCampaign($db))->resolveEffectivePrice($id, null, $product)
            );
            $preview = $core->preview($cart);
            $snapshot = [];
            foreach (array_slice((array)($preview['items'] ?? []), 0, 50) as $item) {
                $product = is_array($item['product'] ?? null) ? $item['product'] : [];
                $snapshot[] = [
                    'id' => (string)($item['id'] ?? ''),
                    'name' => (string)($product['ten_san_pham'] ?? $product['name'] ?? ($item['id'] ?? '')),
                    'qty' => (int)($item['qty'] ?? 0),
                    'unit_price' => (int)($item['unit_price'] ?? 0),
                ];
            }
            return $snapshot;
        } catch (Throwable $e) {
            return [];
        }
    }

    private function loggedIn(): bool
    {
        return $this->loggedInResolver !== null ? (bool)($this->loggedInResolver)() : (function_exists('is_logged_in') && is_logged_in());
    }

    private function user(): array
    {
        if ($this->userResolver !== null) {
            $user = ($this->userResolver)();
            return is_array($user) ? $user : [];
        }
        $user = function_exists('current_user') ? current_user() : [];
        return is_array($user) ? $user : [];
    }

    private function withIdentity(array $user): array
    {
        $sub = ChatAgentIdentity::subFor($user);
        if ($sub === '') $sub = trim((string)($user['sub'] ?? ''));
        if ($sub !== '') $user['sub'] = $sub;

        $email = trim((string)($user['email'] ?? ''));
        if (($user['customer_id'] ?? '') === '' && $this->db !== null && $email !== '') {
            try {
                require_once __DIR__ . '/../models/TaiKhoan.php';
                $customer = (new TaiKhoan($this->db))->getKhachHangByEmail($email);
                if (is_array($customer) && ($customer['ma_kh'] ?? '') !== '') {
                    $user['customer_id'] = (string)$customer['ma_kh'];
                }
            } catch (Throwable $e) {
                // Customer lookup is only an enrichment; order confirmation still uses the session identity.
            }
        }
        return $user;
    }

    private function isStaff(array $user): bool
    {
        $role = function_exists('current_role') ? current_role() : ($user['role'] ?? ($user['vai_tro'] ?? ''));
        return in_array(strtolower(trim((string)$role)), ['admin', 'nhanvien'], true);
    }

    private function purchaseEnabled(): bool
    {
        if ($this->purchaseEnabledResolver !== null) return (bool)($this->purchaseEnabledResolver)();
        return ($this->gate ??= self::defaultGate())->purchaseEnabled();
    }

    private static function defaultGate(): ChatAgentGate
    {
        // Same source as ai_chat_widget.php so the widget flag and the stream gate always agree.
        $flag = function_exists('ss_env') ? ss_env('SYNA_AGENT_V2', '') : trim((string)($_ENV['SYNA_AGENT_V2'] ?? ''));
        $purchaseDisabled = function_exists('ss_env')
            ? ss_env('SYNA_AGENT_PURCHASE_DISABLED', '')
            : trim((string)($_ENV['SYNA_AGENT_PURCHASE_DISABLED'] ?? ''));
        return new ChatAgentGate(RedisLite::shared(), [
            'SYNA_AGENT_V2' => $flag,
            'SYNA_AGENT_PURCHASE_DISABLED' => $purchaseDisabled,
        ]);
    }

    private function checkOrigin(): void
    {
        $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
        $originHost = $origin === '' ? null : parse_url($origin, PHP_URL_HOST);
        $base = defined('BASE_URL') ? (string)BASE_URL : '';
        $baseHost = $base === '' ? null : parse_url($base, PHP_URL_HOST);
        if ($baseHost === null) {
            $host = (string)($_SERVER['HTTP_HOST'] ?? '');
            $baseHost = parse_url('http://' . $host, PHP_URL_HOST);
        }
        if (!is_string($originHost) || !is_string($baseHost) || strcasecmp($originHost, $baseHost) !== 0) {
            throw new DomainException('Nguồn yêu cầu không hợp lệ.', 403);
        }
    }

    private function audit(string $actor, array $params, string $outcome, string $action = 'chat_order_confirm'): void
    {
        if ($this->audit === null) {
            $this->audit = $this->db !== null
                ? ChatAgentAudit::forDb($this->db)
                : new ChatAgentAudit(static function (array $document): void {});
        }
        $this->audit->record($actor, $action, $params, $outcome);
    }

    private function fillAuditPaymentMethod(array &$params): void
    {
        if (($params['draft_id'] ?? '') === '' || ($params['payment_method'] ?? '') !== '') return;
        try {
            $params['payment_method'] = $this->service()->paymentMethod((string)$params['draft_id']);
        } catch (Throwable $e) {
            // Audit enrichment must never change the request result.
        }
    }

    private function errorCode(DomainException $error): string
    {
        if (method_exists($error, 'getErrorCode')) return (string)$error->getErrorCode();
        $status = (int)$error->getCode();
        return match ($status) {
            400 => 'invalid_request', 403 => 'forbidden', 404 => 'not_found', 405 => 'method_not_allowed',
            409 => 'already_used', 410 => 'expired', 413 => 'payload_too_large', 422 => 'invalid_request',
            429 => 'rate_limited', default => 'server_error',
        };
    }

    private function jsonHeaders(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
    }

    private function respond(array $body, int $status): void
    {
        http_response_code($status);
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
