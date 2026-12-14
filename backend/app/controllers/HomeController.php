<?php
// backend/app/controllers/HomeController.php
require_once __DIR__ . '/../services/AccountAccess.php';
require_once __DIR__ . '/../services/StorefrontTiming.php';
require_once __DIR__ . '/../services/ShippingPolicy.php';
require_once __DIR__ . '/../models/SanPham.php';
require_once __DIR__ . '/../models/ProductFavorite.php';
require_once __DIR__ . '/../models/GoiYContentBased.php';
require_once __DIR__ . '/../models/TaiKhoan.php';
require_once __DIR__ . '/../models/HoaDon.php';
require_once __DIR__ . '/../models/QuanTri.php';
require_once __DIR__ . '/../models/Voucher.php';
require_once __DIR__ . '/../models/PhienLive.php';
require_once __DIR__ . '/../services/ProductEventTracker.php';
require_once __DIR__ . '/../services/SkincareProductClassifier.php';
require_once __DIR__ . '/../services/RecommendationExplainer.php';
require_once __DIR__ . '/../services/SupportKnowledge.php';
require_once __DIR__ . '/ShopAssistantController.php';
require_once __DIR__ . '/../services/HomeGraphRecommender.php';
require_once __DIR__ . '/../services/HomeRotation.php';
require_once __DIR__ . '/../services/HomeDiscovery.php';
require_once __DIR__ . '/../services/HomeCardReason.php';
require_once __DIR__ . '/../services/HomeBenefitChips.php';
require_once __DIR__ . '/../services/ChatAgentToken.php';
require_once __DIR__ . '/../services/SkinConsultationSession.php';

class HomeController {
    private $pdo;
    private SanPham $model;
    private ProductFavorite $favoriteModel;
    private GoiYContentBased $goiYModel;
    private ?RecommendationExplainer $recommendationExplainer = null;
    private bool $homeIntroStreamed = false;
    private ?string $homeSuccessfulLoginMethod = null;
    private HoaDon $hoaDonModel;
    private Voucher $voucherModel;
    private const POINT_VALUE_VND = 1000;
    private const VIP_THRESHOLD = 500;
    private const DIAMOND_THRESHOLD = 1500;
    private const AI_CHAT_CACHE_TTL = 900;
    private const AI_CHAT_CACHE_MAX_ITEMS = 300;
    // Bump when retrieval/filtering or answer-grounding rules change so old
    // answers cannot survive a chatbot fix.
    private const AI_CHAT_CACHE_VERSION = 'public-ingredient-v6';

    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->model = new SanPham($pdo);
        $this->favoriteModel = new ProductFavorite($pdo);
        $this->goiYModel = new GoiYContentBased($pdo);
        $this->hoaDonModel = new HoaDon($pdo);
        $this->voucherModel = new Voucher($pdo);
    }

    private function getAiChatCachePath(): string {
        $cacheDir = dirname(__DIR__, 2) . '/storage/cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0777, true);
        }

        return $cacheDir . '/ai_chat_responses.json';
    }

    private function normalizeAiChatCacheKey(string $message, string $currentProductId = ''): string {
        $normalized = function_exists('mb_strtolower') ? mb_strtolower($message, 'UTF-8') : strtolower($message);
        $normalized = preg_replace('/\s+/u', ' ', trim($normalized)) ?? trim($normalized);
        return hash('sha256', self::AI_CHAT_CACHE_VERSION . '|' . $normalized . '|prod:' . $currentProductId);
    }

    private function loadAiChatCache(): array {
        $path = $this->getAiChatCachePath();
        if (!is_file($path)) {
            return [];
        }

        $decoded = json_decode((string)file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function saveAiChatCache(array $cache): void {
        @file_put_contents(
            $this->getAiChatCachePath(),
            json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }

    private function shouldUseAiResponseCache(string $message): bool {
        // Free-form prompts can contain private information. Share only a short,
        // context-free ingredient lookup with a known ingredient name.
        return preg_match('/\A(?:tác dụng của|công dụng của)\s+(?:niacinamide|retinol|azelaic acid|salicylic acid|hyaluronic acid|vitamin c)\s*\??\z/iu', trim($message)) === 1;
    }

    private function getCachedAiResponsePayload(string $message, string $currentProductId = ''): ?array {
        if (!$this->shouldUseAiResponseCache($message)) {
            return null;
        }

        $cache = $this->loadAiChatCache();
        $cacheKey = $this->normalizeAiChatCacheKey($message, $currentProductId);
        $entry = $cache[$cacheKey] ?? null;
        if (!is_array($entry)) {
            return null;
        }

        $createdAt = (int)($entry['created_at'] ?? 0);
        if ($createdAt <= 0 || (time() - $createdAt) > self::AI_CHAT_CACHE_TTL) {
            unset($cache[$cacheKey]);
            $this->saveAiChatCache($cache);
            return null;
        }

        $payload = $entry['payload'] ?? null;
        return is_array($payload) ? $payload : null;
    }

    private function storeAiResponsePayload(string $message, array $payload, string $currentProductId = ''): void {
        if (!$this->shouldUseAiResponseCache($message)) {
            return;
        }

        $answer = trim((string)($payload['answer'] ?? ''));
        if ($answer === '') {
            return;
        }

        $cache = $this->loadAiChatCache();
        $cache[$this->normalizeAiChatCacheKey($message, $currentProductId)] = [
            'created_at' => time(),
            'payload' => $payload,
        ];

        uasort($cache, static function ($left, $right): int {
            return (int)($right['created_at'] ?? 0) <=> (int)($left['created_at'] ?? 0);
        });

        if (count($cache) > self::AI_CHAT_CACHE_MAX_ITEMS) {
            $cache = array_slice($cache, 0, self::AI_CHAT_CACHE_MAX_ITEMS, true);
        }

        $this->saveAiChatCache($cache);
    }

    private function render($view, $data = []) {
        extract($data);
        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        if ($view === 'home' && ($_GET['home_sections_fragment'] ?? '') === '1') {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: private, no-store');
            if(!empty($dbUnavailableMessage)){http_response_code(503);echo '{"error":"catalog_unavailable"}';return;}
            ob_start();require $viewDir.'/home.php';$html=(string)ob_get_clean();
            $previous=libxml_use_internal_errors(true);$dom=new DOMDocument();
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
            $sections=[];
            foreach((new DOMXPath($dom))->query('//*[@data-home-secondary]') as $slot){
                $inner='';foreach($slot->childNodes as $child)$inner.=$dom->saveHTML($child);
                $sections[$slot->getAttribute('data-home-secondary')]=$inner;
            }
            libxml_clear_errors();libxml_use_internal_errors($previous);
            echo json_encode(['sections'=>$sections],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);return;
        }
        if ($view === '404') {
            require $viewDir . '/404.php';
            return;
        }
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'live-filter') {
            // live-filter.js chỉ lấy các vùng có id từ response; bỏ header/footer/menu để trả lời nhanh.
            header('Vary: X-Requested-With');
            header('Cache-Control: no-store');
            require $viewDir . '/' . $view . '.php';
            return;
        }
        // menuCats dùng chung layout. Nếu MongoDB tạm mất kết nối thì không để layout làm sập trang.
        try {
            $menuCats = $this->homeIntroStreamed ? [] : $this->model->menuTree();
        } catch (Throwable $e) {
            error_log('layout menu MongoDB error: ' . $e->getMessage());
            $menuCats = [];
        }
        // Includes retain this method's variable scope; only timing is optional.
        if(!$this->homeIntroStreamed){
            $started=microtime(true);require $viewDir . '/layouts/header.php';
            StorefrontTiming::finish('view.header',$started);
        }else{$homeIntroStreamed=true;$homeSuccessfulLoginMethod=$this->homeSuccessfulLoginMethod;$loadingAssets=StorefrontLoadingShell::assetBase();}
        $started=microtime(true);require $viewDir . '/' . $view . '.php';
        StorefrontTiming::finish('view.body',$started);
        $started=microtime(true);require $viewDir . '/layouts/footer.php';
        StorefrontTiming::finish('view.footer',$started);
        if($this->homeIntroStreamed && empty($dbUnavailableMessage))echo '<meta name="ss-home-complete" content="1">';
    }

    /** Stream only real, session-validated HTML; catalog panels follow in this response. */
    private function streamHomepageIntro(bool $isLoggedIn, bool $synaSurveyCompleted): void {
        try{$menuCats=StorefrontTiming::measure('shell.menu',fn()=> $this->model->menuTree());}
        catch(Throwable $error){return;} // Keep the ordinary error path before committing headers.
        require_once __DIR__.'/../services/CommerceCsrf.php';
        CommerceCsrf::token();ShopAssistantController::csrfToken();
        $_SESSION['home_quick_profile_csrf'] ??= bin2hex(random_bytes(32));
        $method=$_SESSION['successful_login_method']??null;
        if($isLoggedIn && is_string($method) && in_array($method,['google','facebook','email'],true)){
            $this->homeSuccessfulLoginMethod=$method;unset($_SESSION['successful_login_method']);
        }
        $viewDir=defined('VIEW_DIR')?VIEW_DIR:__DIR__.'/../views';$userProfile=[];
        header('X-Accel-Buffering: no');header('X-SS-Streaming-Page: 1');
        $started=microtime(true);require $viewDir.'/layouts/header.php';
        echo '<div class="container mt-4 home-shell">';require $viewDir.'/partials/home_hero.php';
        echo '<div data-home-primary-stream-placeholder aria-label="Đang tải sản phẩm">';
        readfile($viewDir.'/../public/assets/loading/skeleton.html');echo '</div><noscript><style>[data-home-primary-stream-placeholder]{display:none}</style></noscript>';
        $this->homeIntroStreamed=true;StorefrontTiming::finish('view.header_intro',$started);
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        if(PHP_SAPI!=='cli'){
            while(ob_get_level()>0)ob_end_flush();flush();
            ob_start(static fn($html)=>function_exists('fixMojibake')?fixMojibake($html):$html);
        }
    }

    public function index() {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['sale_toast'] ?? '') === '1') {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: private, no-store');
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            echo json_encode(function_exists('get_top_10_sale_products') ? get_top_10_sale_products() : [],
                JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
            return;
        }
        // Auth lives in the shared header modal. Opening it must not wait for
        // homepage catalog, Atlas discovery or optional Flask recommendations.
        if (!is_logged_in() && in_array($_GET['auth'] ?? '', ['login','register','forgot'], true)) {
            header('Cache-Control: private, no-store');
            $this->render('auth_entry');
            return;
        }
        $homeGraphFragment = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['home_graph_fragment'] ?? '') === '1';
        $homeSectionsFragment = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['home_sections_fragment'] ?? '') === '1';
        $homeSectionsDeferred = !$homeSectionsFragment && !$homeGraphFragment
            && ($_GET['home_graph_eager'] ?? '') !== '1' && ($_GET['home_sections_eager'] ?? '') !== '1';
        $homeGraphDeferred = !$homeGraphFragment && ($_GET['home_graph_eager'] ?? '') !== '1';
        // The graph client supplies exclusions from the rows already displayed.
        // Recomputing those rows here would repeat their catalog/ranking work.
        $skipMainRanking = $homeSectionsDeferred || ($homeGraphFragment && is_array($_GET['exclude'] ?? null));
        $latest = [];
        $cats = [];
        $homepageSections = [];
        $dbUnavailableMessage = '';
        $userProfile = null;
        $isLoggedIn = isset($_SESSION['user']) && !empty($_SESSION['user']['email']);
        $hasSurvey = false;
        // Loại da khách đã chọn ở tab routine mẫu (chỉ dùng khi chưa đăng nhập).
        $guestSkinType = $this->guestSkinTypeFromSession();
        $favoriteProductIds = [];
        $cartItems = [];
        $purchaseItems = [];
        $homeSkinProfileForRoutine = null;
        $homeSkinFromQuiz = false;
        $homepageRefreshSeed = null;
        $homeCategoryCards = [];
        $homeBrandCards = [];
        $homeLiveSession = null;
        $homeLiveProduct = null;
        $homeLiveProducts = [];
        $synaSurveyCompleted = !empty($_SESSION['syna_survey_success']);
        if (!$homeGraphFragment && !$homeSectionsFragment) unset($_SESSION['syna_survey_success']);
        if (($homeSectionsFragment || $homeGraphFragment) && session_status() === PHP_SESSION_ACTIVE) session_write_close();
        if($homeSectionsDeferred)$this->streamHomepageIntro($isLoggedIn,$synaSurveyCompleted);

        if ($isLoggedIn) {
            try {
                $email = (string)($_SESSION['user']['email'] ?? '');
                $userProfile = StorefrontTiming::measure('home.profile',fn()=> $this->buildRecommendationProfile($email,'account',!$skipMainRanking));
                $hasSurvey = $this->hasCompletedSurvey($userProfile);
            } catch (Throwable $e) {
                error_log('home skin profile error: ' . $e->getMessage());
                $userProfile = null;
                $hasSurvey = false;
            }

            try {
                $favoriteProductIds = $this->favoriteModel->idsForAccount('email:' . strtolower(trim((string)($_SESSION['user']['email'] ?? ''))));
            } catch (Throwable $e) {
                // Favorites enhance the homepage only; a temporary Mongo issue
                // must not remove the existing product sections.
                error_log('home favorites lookup skipped: ' . $e->getMessage());
                $favoriteProductIds = [];
            }
        }

        try {
            $recentViewed = is_array($_SESSION['recent_viewed_products'] ?? null)
                ? $_SESSION['recent_viewed_products']
                : [];

            // 1. Search signal (session MRU or logged-in keywords)
            $searchQueries = is_array($_SESSION['search_history'] ?? null)
                ? $_SESSION['search_history']
                : [];
            if (empty($searchQueries) && $isLoggedIn && !empty($userProfile['recent_keywords'])) {
                $searchQueries = $userProfile['recent_keywords'];
            }

            // 2. Cart signal
            $cartItems = [];
            if (!empty($_SESSION['gio_hang']) && is_array($_SESSION['gio_hang'])) {
                foreach ($_SESSION['gio_hang'] as $k => $v) {
                    if (is_array($v) && isset($v['ma_san_pham'])) {
                        $cartItems[(string)$v['ma_san_pham']] = (int)($v['so_luong'] ?? 1);
                    } else {
                        $cartItems[(string)$k] = is_numeric($v) ? (int)$v : 1;
                    }
                }
            }

            // 3. Purchases signal (accepted valid order statuses with time decay)
            $purchaseItems = [];
            if (!$skipMainRanking && $isLoggedIn && !empty($userProfile['customer_id'])) {
                $purchaseItems = $this->getValidPurchasedProductsForCustomer((int)$userProfile['customer_id']);
            }

            $behaviorSignals = [
                'search' => $searchQueries,
                'view' => $recentViewed,
                'cart' => $cartItems,
                'purchases' => $purchaseItems,
                'favorites' => $favoriteProductIds,
            ];

            // Phase P2.1 Optimization: Retrieve all public homepage lookups in 1 single Valkey roundtrip
            $publicData = StorefrontTiming::measure('home.public',fn()=> $this->getHomepagePublicData($homeSectionsDeferred || $homeGraphFragment));
            $latest = $publicData['latest'] ?? [];
            $cats = $publicData['cats'] ?? [];
            $preloadedFlashDeals = $publicData['flash_deals'] ?? [];
            $primaryFlashCampaign = $publicData['primary_campaign'] ?? null;

            // Mỗi request trang chủ có một seed mới để cửa sổ sản phẩm được khám phá
            // thay đổi khi người dùng bấm F5, nhưng vẫn nằm trong tập ứng viên đã lọc
            // theo hồ sơ và hành vi của người dùng.
            try {
                $homepageRefreshSeed = random_int(1, 2147483647);
            } catch (Throwable $e) {
                // Random là best-effort; không để lỗi nguồn random làm hỏng trang chủ.
                $homepageRefreshSeed = (int)(microtime(true) * 1000000) & 2147483647;
            }
            if (($homeGraphFragment || $homeSectionsFragment) && filter_var($_GET['home_seed'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]) !== false) {
                $homepageRefreshSeed = (int)$_GET['home_seed'];
            }
            $homeCategoryCards = $this->selectHomepageCardWindow(
                (array)($publicData['category_cards'] ?? []),
                24, // hiện đủ mọi danh mục cha để rail cuộn được
                $homepageRefreshSeed,
                'id'
            );
            $homeBrandCards = $this->selectHomepageCardWindow(
                (array)($publicData['brand_cards'] ?? []),
                9,
                $homepageRefreshSeed,
                'name'
            );
            $homepageSections = !$skipMainRanking && method_exists($this->model, 'getHomepageProductSections')
                ? StorefrontTiming::measure('home.rcm',fn()=> $this->model->getHomepageProductSections(8, $recentViewed, $userProfile, $behaviorSignals, $preloadedFlashDeals, $homepageRefreshSeed, $latest))
                : [];
            // Public trend data is kept separate from personalized ranking so
            // the homepage can render a real best-seller rail without changing
            // recommendation scores or user-specific signals.
            $homepageSections['bestSellers'] = $publicData['recent_top_sellers'] ?? [];
            $homepageSections['bestSellersMeta'] = [
                'source' => 'completed_orders_30d',
                'is_actual' => !empty($homepageSections['bestSellers']),
            ];
            $homepageSections['topSearches'] = $publicData['top_searches'] ?? [];
            if($homeSectionsDeferred)$homepageSections['forYou']=$latest;

            // Saved products are a first-party personalization signal. Use
            // real, visible catalog items similar to the saved products and
            // place them ahead of the generic fallback row. The saved SKUs
            // themselves are excluded to avoid showing the same item again.
            if (!$skipMainRanking && $favoriteProductIds !== []) {
                try {
                    $savedProducts = $this->model->findVisibleByIds($favoriteProductIds);
                    $savedSimilarProducts = [];
                    $savedSimilarIds = array_fill_keys(array_map('strval', $favoriteProductIds), true);
                    foreach ($savedProducts as $savedProduct) {
                        $similar = $this->model->findSimilarFallback($savedProduct, array_keys($savedSimilarIds), 4);
                        foreach ($similar as $candidate) {
                            $candidateId = trim((string)($candidate['ma_san_pham'] ?? $candidate['id'] ?? ''));
                            if ($candidateId === '' || isset($savedSimilarIds[$candidateId])) {
                                continue;
                            }
                            $candidate['recommender_meta'] = [
                                'algorithm' => 'favorite_similarity',
                                'algorithm_mode' => 'FAVORITE_SIMILAR',
                                'source_mode' => 'favorite_similarity',
                                'active_signals' => ['FAVORITES'],
                                'dominant_signal' => 'FAVORITES',
                                'reason_tags' => ['Dựa trên sản phẩm bạn đã lưu'],
                                'reason' => 'Dựa trên sản phẩm bạn đã lưu',
                                'source_favorite_ids' => $favoriteProductIds,
                            ];
                            $savedSimilarProducts[] = $candidate;
                            $savedSimilarIds[$candidateId] = true;
                            if (count($savedSimilarProducts) >= 8) {
                                break 2;
                            }
                        }
                    }
                    if ($savedSimilarProducts !== []) {
                        $homepageSections['forYou'] = array_merge($savedSimilarProducts, (array)($homepageSections['forYou'] ?? []));
                        $homepageSections['adaptiveForYou'] = array_merge($savedSimilarProducts, (array)($homepageSections['adaptiveForYou'] ?? []));
                    }
                } catch (Throwable $e) {
                    error_log('home favorite similarity skipped: ' . $e->getMessage());
                }
            }

            require_once __DIR__ . '/../models/FlashSaleCampaign.php';
            $flashSaleModel = new FlashSaleCampaign($this->pdo);

            // Phase 2D.2: Personalized Deal Ranking for Homepage Flash Sale Top 4
            $flashSalePersonalizedMeta = [
                'is_personalized' => false,
                'ranking_mode'    => 'BASELINE',
                'user_state'      => 'STATE_A',
            ];
            if (!$skipMainRanking && $primaryFlashCampaign && !empty($primaryFlashCampaign['hydrated_items'])) {
                $userContext = [
                    'profile'  => $userProfile,
                    'behavior' => $behaviorSignals,
                ];
                $rankResult = $flashSaleModel->rankCampaignCandidates($primaryFlashCampaign['hydrated_items'], $userContext);
                $primaryFlashCampaign['hydrated_items'] = $rankResult['ranked_items'];
                $flashSalePersonalizedMeta = [
                    'is_personalized' => $rankResult['is_personalized'],
                    'ranking_mode'    => $rankResult['ranking_mode'],
                    'user_state'      => $rankResult['user_state'],
                ];
            }

            // Bổ sung nhãn vấn đề/loại da cho thẻ đang hiển thị (SP từ cache gợi ý không có); lỗi -> bỏ qua.
            $this->enrichCardTags($homepageSections, $latest);

            // Home graph (Neo4j qua Flask): mọi lỗi -> null, các khối cũ không bị ảnh hưởng.
            $homeGraph = null;
            try {
                $homeGraphExclude = [];
                $homeGraphIdOf = static fn($p) => is_array($p) ? (string)($p['ma_san_pham'] ?? $p['id'] ?? '') : '';
                $homeGraphForYou = array_slice(array_values(array_filter($homepageSections['forYou'] ?? $homepageSections['bestSellers'] ?? [])), 0, 4);
                if (empty($homeGraphForYou)) {
                    $homeGraphForYou = array_slice($latest, 3, 4);
                }
                $homeGraphBlocks = [
                    $homeGraphForYou,
                    array_slice(array_values(array_filter($homepageSections['topRatedWeighted'] ?? [])), 0, 4),
                    array_slice($latest, 0, 4),
                    array_slice((array)($primaryFlashCampaign['hydrated_items'] ?? []), 0, 4),
                ];
                foreach ($homeGraphBlocks as $homeGraphBlock) {
                    foreach ($homeGraphBlock as $homeGraphProduct) {
                        $homeGraphPid = $homeGraphIdOf($homeGraphProduct);
                        if ($homeGraphPid !== '') {
                            $homeGraphExclude[] = $homeGraphPid;
                        }
                    }
                }
                // Hồ sơ từ khảo sát nhanh (session): khách, hoặc thành viên chưa có khảo sát đầy đủ.
                $guestProfile = $guestSkinType !== null
                    ? ['skin_type' => $guestSkinType, 'concerns' => $this->guestConcernsFromSession()]
                    : null;
                $homeGraphSkinProfile = $isLoggedIn
                    ? $this->homeGraphSkinProfile((string)($_SESSION['user']['email'] ?? ''))
                    : null;
                if ($homeGraphSkinProfile === null && $guestProfile !== null) {
                    $homeGraphSkinProfile = $guestProfile;
                    $homeSkinFromQuiz = true;
                }
                $homeSkinProfileForRoutine = $homeGraphSkinProfile;
                if (!$homeGraphDeferred) {
                if ($homeGraphFragment) {
                    if (is_array($_GET['exclude'] ?? null)) {
                        $homeGraphExclude = array_values(array_filter(array_slice($_GET['exclude'],0,80),
                            static fn($value): bool => is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$value) === 1));
                    }
                    // All session context is captured; optional AI must not lock
                    // cart, auth or other PHP requests from this browser tab.
                    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                }
                $homeGraph = StorefrontTiming::measure('home.flask',fn()=> $this->homeGraphRecommender()->build([
                    'seen_ids' => $recentViewed,
                    'cart_ids' => array_keys($cartItems),
                    'skin_profile' => $homeGraphSkinProfile,
                    'exclude_ids' => array_values(array_unique($homeGraphExclude)),
                    'sections' => ['seen', 'skin', 'concern'],
                ]));

                // The graph service is optional in local/dev. Preserve the
                // Syna homepage sections with grounded catalog fallbacks so a
                // temporary Flask/Neo4j outage does not make them disappear.
                $homeGraph = is_array($homeGraph) ? $homeGraph : [];
                $homeGraph['concern_keys'] = HomeGraphRecommender::CONCERN_NAMES;
                if (empty($homeGraph['seen']['products'])) {
                    $seenFallback = $this->buildHomeSeenFallback($recentViewed, $homeGraphExclude);
                    if ($seenFallback !== null) {
                        $homeGraph['seen'] = $seenFallback;
                        foreach ($seenFallback['products'] as $seenProduct) {
                            $seenProductId = $homeGraphIdOf($seenProduct);
                            if ($seenProductId !== '') {
                                $homeGraphExclude[] = $seenProductId;
                            }
                        }
                    }
                }
                if (empty($homeGraph['concern']['products'])) {
                    $preferredConcern = (string)($homeGraphSkinProfile['concerns'][0] ?? 'mun');
                    if (!isset(HomeGraphRecommender::CONCERN_NAMES[$preferredConcern])) {
                        $preferredConcern = 'mun';
                    }
                    $concernFallback = $this->buildHomeConcernFallback(
                        $preferredConcern,
                        array_values(array_unique($homeGraphExclude)),
                        HomeGraphRecommender::LIMITS['concern']
                    );
                    if ($concernFallback !== null) {
                        $homeGraph['concern'] = $concernFallback;
                    }
                }
                // Mỗi lần tải trang xáo thứ tự khối "Vì bạn đã xem" (có trọng số theo độ liên quan) để không cố định.
                if (!empty($homeGraph['seen']['products']) && is_array($homeGraph['seen']['products'])) {
                    $homeGraph['seen']['products'] = HomeRotation::weightedShuffle($homeGraph['seen']['products']);
                }
                }
            } catch (Throwable $e) {
                error_log('[HOME_GRAPH] index skipped: ' . get_class($e));
                $homeGraph = null;
            }
        } catch (Throwable $e) {
            error_log('home MongoDB error: ' . $e->getMessage());
            $dbUnavailableMessage = 'Hiện chưa thể tải dữ liệu sản phẩm. Vui lòng kiểm tra MongoDB hoặc thử lại sau.';
            $primaryFlashCampaign = null;
            $flashSalePersonalizedMeta = [
                'is_personalized' => false,
                'ranking_mode'    => 'BASELINE',
                'user_state'      => 'STATE_A',
            ];
        }

        if ($homeGraphFragment) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: private, no-store');
            if ($dbUnavailableMessage !== '') { http_response_code(503); echo '{"error":"catalog_unavailable"}'; return; }
            $partials = (defined('VIEW_DIR') ? VIEW_DIR : dirname(__DIR__,3).'/frontend/views').'/partials';
            $renderHomeProductCard = require $partials.'/home_product_card.php';
            $homeGuestSkinType = $guestSkinType;
            $homeGuestConcern = $this->guestConcernsFromSession()[0] ?? '';
            $fragments = [];
            foreach (['seen','skin','concern'] as $section) {
                ob_start(); require $partials.'/home_graph_'.$section.'.php';
                $fragments[$section] = (string)ob_get_clean();
            }
            echo json_encode(['sections'=>$fragments],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            return;
        }

        // Khối routine mẫu + khám phá nhanh cho khách chưa có khảo sát; lỗi -> ẩn khối.
        $routineStarter = [];
        $routineSkinType = $guestSkinType ?? 'da_dau';
        if (!$homeSectionsDeferred && !$hasSurvey) {
            try {
                $routineStarter = StorefrontTiming::measure('home.routine',fn()=> $this->model->routineStarter($routineSkinType));
            } catch (Throwable $e) {
                error_log('[HOME_ROUTINE] skipped: ' . get_class($e));
                $routineStarter = [];
            }
        }
        $routineProgress = [];
        if (!$homeSectionsDeferred && $hasSurvey) {
            $progressSkin = (string)($homeSkinProfileForRoutine['skin_type'] ?? '');
            if (!in_array($progressSkin, SearchSkinProfile::SKIN_TYPES, true)) {
                $progressSkin = 'moi_loai_da';
            }
            $routineProgress = $this->buildRoutineProgress(
                array_map('strval', array_keys($cartItems)),
                array_map('strval', array_column($purchaseItems, 'ma_san_pham')),
                $progressSkin
            );
        }
        $homeDiscovery=['trending'=>[],'actives'=>[]];
        if (!$homeSectionsFragment) {
        try {
            $homeDiscovery = StorefrontTiming::measure('home.discovery',fn()=> HomeDiscovery::data());
        } catch (Throwable $e) {
            $homeDiscovery = ['trending' => [], 'actives' => []];
        }

        // The homepage live banner must reflect a real session. Prefer a
        // currently active room, then the next scheduled/ready room. Never
        // label an arbitrary product or an empty room as "live".
        }
        if (!$homeSectionsDeferred) {
        try {
            $homeLiveSelection = $this->loadHomeLiveSelection();
            $homeLiveSession = $homeLiveSelection['session'];
            $homeLiveProducts = $homeLiveSelection['products'];

            // Keep real products from the selected room first, then complete
            // the showcase with the newest visible catalog items. This keeps
            // the homepage lively even when an upcoming room has one deal.
            $showcaseIds = [];
            foreach ($homeLiveProducts as $product) {
                $id = trim((string)($product['ma_san_pham'] ?? $product['id'] ?? ''));
                if ($id !== '') $showcaseIds[$id] = true;
            }
            foreach ((array)$latest as $product) {
                if (count($homeLiveProducts) >= 4 || !is_array($product)) break;
                $productId = trim((string)($product['ma_san_pham'] ?? $product['id'] ?? ''));
                if ($productId === '' || isset($showcaseIds[$productId]) || !$this->model->isProductAvailable($product)) {
                    continue;
                }
                $product['home_live_price'] = (float)($product['gia_ban'] ?? 0);
                $product['home_live_is_pinned'] = false;
                $homeLiveProducts[] = $product;
                $showcaseIds[$productId] = true;
            }
            $homeLiveProduct = $homeLiveProducts[0] ?? null;
        } catch (Throwable $e) {
            error_log('[HOME_LIVE] skipped: ' . get_class($e));
            $homeLiveSession = null;
            $homeLiveProduct = null;
            $homeLiveProducts = [];
        }

        }
        $this->render('home', [
            'homeSectionsDeferred' => $homeSectionsDeferred,
            'homePublicReady' => !empty($publicData['__public_ready']),
            'routineStarter' => $routineStarter,
            'routineSkinType' => $routineSkinType,
            'homeDiscovery' => $homeDiscovery,
            'latest' => $latest,
            'cats' => $cats,
            'homepageSections' => $homepageSections,
            'primaryFlashCampaign' => $primaryFlashCampaign,
            'flashSalePersonalizedMeta' => $flashSalePersonalizedMeta,
            'dbUnavailableMessage' => $dbUnavailableMessage,
            'isLoggedIn' => $isLoggedIn,
            'userProfile' => $userProfile,
            'hasSurvey' => $hasSurvey,
            'favoriteProductIds' => $favoriteProductIds,
            'homeGraph' => $homeGraph ?? null,
            'homeGraphDeferred' => $homeGraphDeferred,
            'homeGraphHasSeen' => !empty($recentViewed),
            'homeGraphHasSkin' => !empty($homeSkinProfileForRoutine),
            'homeGraphSeed' => $homepageRefreshSeed,
            'homeGraphExclude' => $homeGraphExclude ?? [],
            'homeCategoryCards' => $homeCategoryCards,
            'homeBrandCards' => $homeBrandCards,
            'homeLiveSession' => $homeLiveSession,
            'homeLiveProduct' => $homeLiveProduct,
            'homeLiveProducts' => $homeLiveProducts,
            'synaSurveyCompleted' => $synaSurveyCompleted,
            'routineProgress' => $routineProgress,
            'homeSkinFromQuiz' => $homeSkinFromQuiz,
            'homeGuestSkinType' => $guestSkinType,
            'homeGuestConcern' => $this->guestConcernsFromSession()[0] ?? '',
        ]);
    }

    /** Concern đã chọn ở khảo sát nhanh (session) nếu hợp lệ, trả về mảng 0-1 phần tử. */
    private function guestConcernsFromSession(): array {
        $c = $_SESSION['guest_concern'] ?? null;
        return (is_string($c) && in_array($c, SearchSkinProfile::CONCERNS, true)) ? [$c] : [];
    }

    /**
     * Tiến độ routine 4 bước cho thành viên đã khảo sát: bước nào đã có (giỏ hàng / đã mua) và gợi ý SP cho bước còn thiếu.
     * Lỗi bất kỳ -> [] để view quay về giao diện tĩnh.
     * @return array<int,array{step:string,label:string,status:string,source:?string,product:?array}>
     */
    private function buildRoutineProgress(array $cartIds, array $purchasedIds, string $skinKey): array {
        try {
            $cartIds = array_values(array_unique(array_filter(array_map('strval', $cartIds), 'strlen')));
            $purchasedIds = array_values(array_unique(array_filter(array_map('strval', $purchasedIds), 'strlen')));
            $allIds = array_values(array_unique(array_merge($cartIds, $purchasedIds)));
            $owned = [];
            if ($allIds !== []) {
                $byId = [];
                foreach ($this->model->findVisibleByIds($allIds) as $p) {
                    if (is_array($p)) {
                        $byId[(string)($p['ma_san_pham'] ?? $p['id'] ?? '')] = $p;
                    }
                }
                // Giỏ hàng trước (hiện tại), rồi đến đã mua.
                foreach ([['cart', $cartIds], ['purchased', $purchasedIds]] as [$source, $ids]) {
                    foreach ($ids as $id) {
                        $p = $byId[$id] ?? null;
                        $step = is_array($p) ? SanPham::routineStepOf($p) : null;
                        if ($step !== null && !isset($owned[$step])) {
                            $owned[$step] = ['source' => $source, 'product' => $p];
                        }
                    }
                }
            }
            $starter = [];
            foreach ($this->model->routineStarter($skinKey) as $item) {
                $starter[(string)($item['step'] ?? '')] = $item['product'] ?? null;
            }
            $out = [];
            foreach (SanPham::routineStepLabels() as $step => $label) {
                if (isset($owned[$step])) {
                    $out[] = ['step' => $step, 'label' => $label, 'status' => 'owned', 'source' => $owned[$step]['source'], 'product' => $owned[$step]['product']];
                } else {
                    $sp = $starter[$step] ?? null;
                    $out[] = ['step' => $step, 'label' => $label, 'status' => 'missing', 'source' => null, 'product' => is_array($sp) ? $sp : null];
                }
            }
            return $out;
        } catch (Throwable $e) {
            error_log('[HOME_ROUTINE_PROGRESS] skipped: ' . get_class($e));
            return [];
        }
    }

    /** POST index.php?r=home_quick_profile: lưu loại da (+ vấn đề) từ khảo sát nhanh vào session rồi quay lại trang chủ. */
    public function quickProfile(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Phương thức không được hỗ trợ';
            return;
        }
        $token = $_POST['csrf'] ?? null;
        $expected = $_SESSION['home_quick_profile_csrf'] ?? '';
        if (!is_string($token) || $expected === '' || !hash_equals($expected, $token)) {
            http_response_code(403);
            return;
        }
        $skin = $_POST['skin'] ?? '';
        $concern = $_POST['concern'] ?? '';
        $concern = is_string($concern) ? $concern : '';
        if (!is_string($skin) || !in_array($skin, SearchSkinProfile::SKIN_TYPES, true)
            || ($concern !== '' && !in_array($concern, SearchSkinProfile::CONCERNS, true))) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Yêu cầu không hợp lệ';
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['guest_skin_type'] = $skin;
            $_SESSION['guest_concern'] = $concern;
            session_write_close();
        }
        header('Location: ' . BASE_URL . '/index.php#home-graph-skin', true, 303);
    }

    /** Loại da khách đã chọn (session) nếu hợp lệ, không thì null. */
    private function guestSkinTypeFromSession(): ?string {
        $k = $_SESSION['guest_skin_type'] ?? null;
        return (is_string($k) && in_array($k, SearchSkinProfile::SKIN_TYPES, true)) ? $k : null;
    }

    /**
     * Chọn phiên live cho banner trang chủ + danh sách SP của phòng, cache ở key home:live_selection:v2.
     * Stale-while-revalidate như composite trang chủ: sau 30s (15s khi không có phiên) vẫn trả bản cache
     * ngay rồi làm mới sau khi đã gửi response; hết hạn cứng 10 phút. Lỗi khi dựng -> không cache, ném lên index().
     *
     * @return array{session: ?array, products: array}
     */
    private function loadHomeLiveSelection(): array {
        $cacheKey = 'home:live_selection:v2';
        $hasCache = class_exists('CacheService');
        if ($hasCache) {
            $c = CacheService::getInstance()->get($cacheKey);
            if (is_array($c) && array_key_exists('session', $c) && is_array($c['products'] ?? null)) {
                $isSoftExpired = time() >= (int)($c['__refresh_after'] ?? 0);
                if (!$isSoftExpired || function_exists('fastcgi_finish_request')) {
                    if ($isSoftExpired) {
                        require_once __DIR__ . '/../services/AfterResponse.php';
                        AfterResponse::defer(function () use ($cacheKey, $c): void {
                            CacheService::getInstance()->refreshIfCurrent(
                                $cacheKey,
                                $c,
                                fn(): array => $this->buildHomeLiveSelection()
                            );
                        });
                    }
                    return ['session' => is_array($c['session']) ? $c['session'] : null, 'products' => $c['products']];
                }
            }
        }

        [$selection, $ttl] = $this->buildHomeLiveSelection();
        if ($hasCache) {
            CacheService::getInstance()->set($cacheKey, $selection, $ttl);
        }
        return ['session' => $selection['session'], 'products' => $selection['products']];
    }

    /**
     * Dựng dữ liệu banner live từ MongoDB (2 truy vấn Atlas).
     *
     * @return array{0: array{session: ?array, products: array, __refresh_after: int}, 1: int} [dữ liệu, TTL cứng]
     */
    private function buildHomeLiveSelection(): array {
        $homeLiveSession = null;
        $homeLiveProducts = [];
        $liveModel = new PhienLive($this->pdo);
        $allLives = array_filter($liveModel->getAllLives(), static fn(array $live): bool => ($live['quyen_xem'] ?? 'public') !== 'private');
        foreach ($allLives as $candidateLive) {
            if (($candidateLive['status'] ?? '') === 'live') {
                $homeLiveSession = $candidateLive;
                break;
            }
        }
        if ($homeLiveSession === null) {
            foreach ($allLives as $candidateLive) {
                if (in_array(($candidateLive['status'] ?? ''), ['scheduled', 'ready'], true)) {
                    $homeLiveSession = $candidateLive;
                    break;
                }
            }
        }
        if ($homeLiveSession !== null) {
            $pinnedProductId = trim((string)($homeLiveSession['ma_san_pham_ghim'] ?? ''));
            $recentDeals = array_reverse((array)($homeLiveSession['danh_sach_deal'] ?? []));
            $recentByProduct = [];

            foreach ($recentDeals as $deal) {
                $productId = trim((string)($deal['ma_san_pham'] ?? ''));
                if ($productId === '' || isset($recentByProduct[$productId])) {
                    continue;
                }
                $recentByProduct[$productId] = (array)$deal;
                if (count($recentByProduct) >= 4) {
                    break;
                }
            }

            // Legacy sessions may only have a pinned product and no deal queue.
            if (!$recentByProduct && $pinnedProductId !== '') {
                $recentByProduct[$pinnedProductId] = [
                    'ma_san_pham' => $pinnedProductId,
                    'gia_uu_dai_live' => (float)($homeLiveSession['gia_uu_dai_live'] ?? 0),
                ];
            }

            $catalogProducts = $this->model->findManyByIds(array_keys($recentByProduct));
            foreach ($recentByProduct as $productId => $deal) {
                $product = $catalogProducts[$productId] ?? null;
                if (!$product || !$this->model->isProductAvailable($product)) {
                    continue;
                }
                $catalogPrice = (float)($product['gia_ban'] ?? 0);
                $livePrice = (float)($deal['gia_uu_dai_live'] ?? 0);
                $product['home_live_price'] = $livePrice > 0 ? $livePrice : $catalogPrice;
                $product['home_live_is_pinned'] = $pinnedProductId !== '' && $pinnedProductId === $productId;
                $homeLiveProducts[] = $product;
            }
        }

        $slim = null;
        if ($homeLiveSession !== null) {
            $slim = [];
            foreach (['id', 'status', 'tieu_de', 'tom_tat_phien_live', 'streamer', 'khung_gio_bat_dau'] as $k) {
                $slim[$k] = (string)($homeLiveSession[$k] ?? '');
            }
        }
        return [[
            'session' => $slim,
            'products' => $homeLiveProducts,
            '__refresh_after' => time() + ($slim !== null ? 30 : 15),
        ], 600];
    }

    /**
     * Chép 3 trường nhãn (cong_dung/loai_da/van_de_da keys) vào SP đang hiển thị ở 3 khối còn thiếu nhãn.
     * Không đổi thứ tự/thành phần danh sách; cache 10 phút theo từng SP (home:card_tags:v2:<id>),
     * chỉ id chưa có cache mới gọi 1 truy vấn findTagFieldsByIds (projection hẹp 3 trường).
     */
    private function enrichCardTags(array &$sections, array &$latest): void {
        try {
            $fields = ['cong_dung_keys', 'loai_da_keys', 'van_de_da_keys'];
            $idOf = static fn($p): string => is_array($p) ? (string)($p['ma_san_pham'] ?? $p['id'] ?? '') : '';
            $forYouKey = isset($sections['forYou']) ? 'forYou' : 'bestSellers';
            // Chỉ lấy đúng các SP mà home.php sẽ hiển thị (4 đầu mỗi khối; "mới" = 4 đầu của $latest).
            $shown = [
                array_slice(array_values(array_filter((array)($sections[$forYouKey] ?? []))), 0, 4),
                array_slice(array_values(array_filter((array)($sections['topRatedWeighted'] ?? []))), 0, 4),
                array_slice($latest, 0, 4),
                array_slice($latest, 3, 4),
            ];
            $ids = [];
            foreach ($shown as $list) {
                foreach ($list as $p) {
                    $pid = $idOf($p);
                    if ($pid !== '' && ctype_digit($pid) && !array_key_exists('van_de_da_keys', $p)) {
                        $ids[$pid] = true;
                    }
                }
            }
            if (!$ids) {
                return;
            }
            $idList = array_keys($ids);
            sort($idList, SORT_STRING);
            $map = [];
            $hasCache = class_exists('CacheService');
            $missingIds = $idList;
            if ($hasCache) {
                $keys = [];
                foreach ($idList as $id) {
                    $keys['home:card_tags:v2:' . $id] = (string)$id;
                }
                $hits = CacheService::getInstance()->mget(array_keys($keys), null);
                $missingIds = [];
                foreach ($keys as $key => $id) {
                    $v = $hits[$key] ?? null;
                    if (is_array($v)) {
                        $map[$id] = $v;
                    } else {
                        $missingIds[] = $id;
                    }
                }
            }
            if ($missingIds) {
                foreach ($this->model->findTagFieldsByIds($missingIds, $fields) as $fid => $tags) {
                    $fid = (string)$fid;
                    $map[$fid] = $tags;
                    if ($hasCache) {
                        CacheService::getInstance()->set('home:card_tags:v2:' . $fid, $tags, 600);
                    }
                }
            }
            $apply = static function (array &$list) use ($map, $idOf, $fields): void {
                foreach ($list as &$p) {
                    if (!is_array($p)) {
                        continue;
                    }
                    $pid = $idOf($p);
                    if ($pid === '' || !isset($map[$pid]) || array_key_exists('van_de_da_keys', $p)) {
                        continue;
                    }
                    foreach ($fields as $f) {
                        $p[$f] = $map[$pid][$f] ?? [];
                    }
                }
                unset($p);
            };
            if (isset($sections[$forYouKey]) && is_array($sections[$forYouKey])) {
                $apply($sections[$forYouKey]);
            }
            if (isset($sections['topRatedWeighted']) && is_array($sections['topRatedWeighted'])) {
                $apply($sections['topRatedWeighted']);
            }
            $apply($latest);
        } catch (Throwable $e) {
            error_log('[HOME_TAGS] skipped: ' . get_class($e));
        }
    }

    /** GET index.php?r=home_routine&skin=<key>: HTML lưới routine mẫu 4 bước (không layout). */
    public function routine(): void {
        $key = $_GET['skin'] ?? '';
        if (!is_string($key) || !in_array($key, SearchSkinProfile::SKIN_TYPES, true)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Yêu cầu không hợp lệ';
            return;
        }
        // Nhớ lựa chọn của khách (chỉ khi chưa đăng nhập hoặc chưa có khảo sát) để khối "Hợp với ..." dùng lại.
        $loggedIn = isset($_SESSION['user']) && !empty($_SESSION['user']['email']);
        $noSurvey = !$loggedIn || empty($_SESSION['home_graph_skin_profile']['p']['skin_type']);
        if ($noSurvey && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['guest_skin_type'] = $key;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $routineError = false;
        $routineStarter = [];
        try {
            $routineStarter = $this->model->routineStarter($key);
        } catch (Throwable $e) {
            error_log('[HOME_ROUTINE] tab skipped: ' . get_class($e));
            $routineError = true;
        }
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store');
        $routineSkinType = $key;
        $partials = dirname(__DIR__, 3) . '/frontend/views/partials';
        if (defined('VIEW_DIR') && is_dir(VIEW_DIR . '/partials')) {
            $partials = VIEW_DIR . '/partials';
        }
        $renderHomeProductCard = require $partials . '/home_product_card.php';
        require $partials . '/home_routine_grid.php';
    }

    private function homeGraphRecommender(): HomeGraphRecommender {
        return new HomeGraphRecommender(
            HomeRecommendClient::fromEnv(),
            function (array $ids): array { return $this->cachedVisibleProductsByIds($ids); }
        );
    }

    /**
     * Như findVisibleByIds nhưng cache từng SP 10 phút (key home:visible_product:v1:<id>);
     * chỉ truy vấn DB cho id chưa có trong cache. Trả về danh sách đúng thứ tự $ids, bỏ id không tìm thấy.
     */
    private function cachedVisibleProductsByIds(array $ids): array {
        $order = [];
        foreach ($ids as $id) {
            $id = trim((string)$id);
            if ($id !== '' && ctype_digit($id) && !in_array($id, $order, true)) {
                $order[] = $id;
            }
        }
        if (!$order) {
            return [];
        }
        $found = [];
        $hasCache = class_exists('CacheService');
        if ($hasCache) {
            $keys = [];
            foreach ($order as $id) {
                $keys['home:visible_product:v1:' . $id] = $id;
            }
            $hits = CacheService::getInstance()->mget(array_keys($keys), null);
            foreach ($keys as $key => $id) {
                $v = $hits[$key] ?? null;
                if (is_array($v)) {
                    $found[$id] = $v;
                }
            }
        }
        $missing = array_values(array_filter($order, static fn(string $id): bool => !isset($found[$id])));
        if ($missing) {
            foreach ($this->model->findVisibleByIds($missing) as $p) {
                $pid = (string)($p['ma_san_pham'] ?? '');
                if ($pid === '' || !is_array($p)) {
                    continue;
                }
                $found[$pid] = $p;
                if ($hasCache) {
                    // Sửa SP ở admin đã xóa toàn bộ home:* (SanPham/QuanTri/FlashSale) nên giữ 10 phút như nhãn thẻ.
                    CacheService::getInstance()->set('home:visible_product:v1:' . $pid, $p, 600);
                }
            }
        }
        $out = [];
        foreach ($order as $id) {
            if (isset($found[$id])) {
                $out[] = $found[$id];
            }
        }
        return $out;
    }

    /**
     * Catalog-only fallback for "Vì bạn đã xem". It uses the real most-recent
     * product as the seed and never invents product, price or stock data.
     */
    private function buildHomeSeenFallback(array $seenIds, array $excludeIds = []): ?array {
        try {
            $cleanSeenIds = [];
            foreach ($seenIds as $seenId) {
                $seenId = trim((string)$seenId);
                if ($seenId !== '' && ctype_digit($seenId) && !in_array($seenId, $cleanSeenIds, true)) {
                    $cleanSeenIds[] = $seenId;
                }
            }
            if ($cleanSeenIds === []) {
                return null;
            }

            $seedProducts = $this->model->findVisibleByIds($cleanSeenIds);
            $seed = $seedProducts[0] ?? null;
            if (!is_array($seed)) {
                return null;
            }

            $excluded = array_values(array_unique(array_merge($cleanSeenIds, array_map('strval', $excludeIds))));
            $products = $this->model->findSimilarFallback($seed, $excluded, HomeGraphRecommender::LIMITS['seen']);
            if (count($products) < 4) {
                return null;
            }

            $seedName = trim((string)($seed['ten_san_pham'] ?? 'sản phẩm vừa xem'));
            $seedCategory = trim((string)($seed['loai_san_pham'] ?? $seed['danh_muc'] ?? ''));
            $reason = $seedCategory !== ''
                ? 'Cùng nhóm ' . mb_strtolower($seedCategory, 'UTF-8') . ' với sản phẩm bạn vừa xem'
                : 'Có đặc điểm gần với sản phẩm bạn vừa xem';
            foreach ($products as &$product) {
                $product['reason_code'] = 'catalog_seen_similarity';
                $product['reason_text'] = $reason;
            }
            unset($product);

            return [
                'title_data' => ['seed' => [
                    'id' => (string)($seed['ma_san_pham'] ?? $seed['id'] ?? ''),
                    'name' => $seedName,
                ]],
                'products' => array_slice($products, 0, HomeGraphRecommender::LIMITS['seen']),
                'fallback' => true,
            ];
        } catch (Throwable $e) {
            error_log('[HOME_GRAPH] seen catalog fallback skipped: ' . get_class($e));
            return null;
        }
    }

    /**
     * Catalog search fallback for the concern tabs. Results still come from
     * MongoDB and receive a conservative explanation tied to the search term.
     */
    private function buildHomeConcernFallback(string $key, array $excludeIds = [], int $limit = 8): ?array {
        if (!isset(HomeGraphRecommender::CONCERN_NAMES[$key])) {
            return null;
        }

        $queryMap = [
            'mun' => ['mụn'],
            'tham_mun' => ['thâm mụn', 'thâm'],
            'nam_tan_nhang' => ['nám tàn nhang', 'nám'],
            'lo_chan_long' => ['lỗ chân lông'],
            'dau_thua' => ['da dầu', 'kiềm dầu'],
            'kho_da' => ['da khô', 'dưỡng ẩm'],
            'kich_ung' => ['da nhạy cảm', 'làm dịu'],
            'lao_hoa' => ['lão hóa', 'nếp nhăn'],
            'xin_mau' => ['xỉn màu', 'dưỡng sáng'],
        ];
        $concernName = HomeGraphRecommender::CONCERN_NAMES[$key];
        $queries = $queryMap[$key] ?? [$concernName];
        $excluded = array_fill_keys(array_values(array_filter(array_map('strval', $excludeIds))), true);
        $selected = [];
        $selectedIds = [];

        try {
            foreach ($queries as $query) {
                $candidates = $this->model->publicRecommendationDiscovery(
                    ['q' => $query, 'sort' => 'popular'],
                    max(16, $limit * 2)
                );
                foreach ($candidates as $candidate) {
                    if (!is_array($candidate)) {
                        continue;
                    }
                    $productId = trim((string)($candidate['ma_san_pham'] ?? $candidate['id'] ?? ''));
                    if ($productId === '' || isset($excluded[$productId]) || isset($selectedIds[$productId])) {
                        continue;
                    }
                    $candidate['reason_code'] = 'catalog_concern_match';
                    $candidate['reason_text'] = 'Liên quan đến nhu cầu ' . mb_strtolower($concernName, 'UTF-8');
                    $selected[] = $candidate;
                    $selectedIds[$productId] = true;
                    if (count($selected) >= $limit) {
                        break 2;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[HOME_GRAPH] concern catalog fallback skipped: ' . get_class($e));
            return null;
        }

        if (count($selected) < 4) {
            return null;
        }

        return [
            'title_data' => ['concern' => ['key' => $key, 'name' => $concernName]],
            'products' => array_slice($selected, 0, $limit),
            'fallback' => true,
        ];
    }

    /** Hồ sơ da {skin_type, concerns} của khách đăng nhập (chỉ đọc khach_hang). Lỗi/không có -> null. */
    private function homeGraphSkinProfile(string $email, bool $allowLookup = true): ?array {
        if ($email === '') {
            return null;
        }
        // Cache trong session (chỉ {skin_type, concerns} đã làm sạch, khóa theo hash email, TTL 10 phút)
        // để không truy vấn Mongo lại ở mỗi lần tải trang chủ / bấm chip.
        $selectedProfile = null;
        try {
            $selectedProfile = (new TaiKhoan($this->pdo))->getSelectedSkinProfileByEmail($email);
        } catch (Throwable $e) {
            $selectedProfile = null;
        }
        $emailKey = hash('sha256', mb_strtolower($email, 'UTF-8') . '|' . (string)($selectedProfile['profile_id'] ?? 'self'));
        $cached = $_SESSION['home_graph_skin_profile'] ?? null;
        if (is_array($cached) && ($cached['k'] ?? '') === $emailKey && (time() - (int)($cached['t'] ?? 0)) < 600) {
            return is_array($cached['p'] ?? null) ? $cached['p'] : null;
        }
        if (!$allowLookup) {
            return null;
        }
        try {
            $taiKhoanModel = new TaiKhoan($this->pdo);
            $kh = $taiKhoanModel->getCustomerForSelectedProfileByEmail($email);
            $profile = SearchSkinProfile::fromCustomer($kh);
            $_SESSION['home_graph_skin_profile'] = [
                'k' => $emailKey,
                't' => time(),
                'p' => $profile === null ? null : [
                    'skin_type' => $profile['skin_type'] ?? null,
                    'concerns' => array_values($profile['concerns'] ?? []),
                ],
            ];
            return $profile;
        } catch (Throwable $e) {
            error_log('[HOME_GRAPH] skin profile skipped: ' . get_class($e));
            return null;
        }
    }

    /** GET index.php?r=home_concern&c=<key>: HTML lưới 8 SP theo vấn đề da (không layout). */
    public function concern(): void {
        $key = $_GET['c'] ?? '';
        if (!is_string($key) || !in_array($key, SearchSkinProfile::CONCERNS, true)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Yêu cầu không hợp lệ';
            return;
        }

        $block = null;
        $failed = false;
        try {
            $isLoggedIn = isset($_SESSION['user']) && !empty($_SESSION['user']['email']);
            $cartIds = [];
            if (!empty($_SESSION['gio_hang']) && is_array($_SESSION['gio_hang'])) {
                foreach ($_SESSION['gio_hang'] as $k => $v) {
                    $cartIds[] = (string)((is_array($v) && isset($v['ma_san_pham'])) ? $v['ma_san_pham'] : $k);
                }
            }
            $seenIds = is_array($_SESSION['recent_viewed_products'] ?? null) ? $_SESSION['recent_viewed_products'] : [];
            // Chỉ đọc cache session (do index() lưu), không truy vấn Mongo ở route này.
            $skinProfile = $isLoggedIn ? $this->homeGraphSkinProfile((string)$_SESSION['user']['email'], false) : null;
            // Nhả khóa session trước khi gọi Flask để các request song song không xếp hàng.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $result = $this->homeGraphRecommender()->build([
                'seen_ids' => $seenIds,
                'cart_ids' => $cartIds,
                'skin_profile' => $skinProfile,
                'concern' => $key,
                'sections' => ['concern'],
            ]);
            $block = $result['concern'] ?? null;
            $failed = !empty($result['failed']);
        } catch (Throwable $e) {
            error_log('[HOME_GRAPH] concern skipped: ' . get_class($e));
            $block = null;
            $failed = true;
        }

        if (empty($block['products'])) {
            $fallbackBlock = $this->buildHomeConcernFallback($key, [], HomeGraphRecommender::LIMITS['concern']);
            if ($fallbackBlock !== null) {
                $block = $fallbackBlock;
                $failed = false;
            }
        }

        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store');
        $concernKey = $key;
        $concernProducts = is_array($block) ? ($block['products'] ?? []) : [];
        // $error chỉ true khi lỗi thật (Flask/Mongo/exception); khối null do không đủ SP -> lưới hiện "Chưa có sản phẩm phù hợp".
        $error = $failed;
        $partials = dirname(__DIR__, 3) . '/frontend/views/partials';
        if (defined('VIEW_DIR') && is_dir(VIEW_DIR . '/partials')) {
            $partials = VIEW_DIR . '/partials';
        }
        $renderHomeProductCard = require $partials . '/home_product_card.php';
        require $partials . '/home_graph_concern_grid.php';
    }

    public function flashSale(): void {
        require_once __DIR__ . '/../models/FlashSaleCampaign.php';
        $flashSaleModel = new FlashSaleCampaign($this->pdo);

        // Resolve user context for All Deals page
        $isLoggedIn = !empty($_SESSION['user']);
        $userProfile = null;
        if ($isLoggedIn) {
            try {
                $email = (string)($_SESSION['user']['email'] ?? '');
                $userProfile = $this->buildRecommendationProfile($email);
            } catch (Throwable $e) {
                $userProfile = null;
            }
        }
        $recentViewed = is_array($_SESSION['recent_viewed_products'] ?? null) ? $_SESSION['recent_viewed_products'] : [];
        $searchQueries = is_array($_SESSION['search_history'] ?? null) ? $_SESSION['search_history'] : [];
        if (empty($searchQueries) && $isLoggedIn && !empty($userProfile['recent_keywords'])) {
            $searchQueries = $userProfile['recent_keywords'];
        }
        $cartItems = [];
        if (!empty($_SESSION['gio_hang']) && is_array($_SESSION['gio_hang'])) {
            foreach ($_SESSION['gio_hang'] as $k => $v) {
                if (is_array($v) && isset($v['ma_san_pham'])) {
                    $cartItems[(string)$v['ma_san_pham']] = (int)($v['so_luong'] ?? 1);
                } else {
                    $cartItems[(string)$k] = is_numeric($v) ? (int)$v : 1;
                }
            }
        }
        $purchaseItems = [];
        if ($isLoggedIn && !empty($userProfile['customer_id'])) {
            $purchaseItems = $this->getValidPurchasedProductsForCustomer((int)$userProfile['customer_id']);
        }
        $behaviorSignals = [
            'search'    => $searchQueries,
            'view'      => $recentViewed,
            'cart'      => $cartItems,
            'purchases' => $purchaseItems,
        ];
        $userContext = [
            'profile'  => $userProfile,
            'behavior' => $behaviorSignals,
        ];

        // Determine if user has usable personalization context
        $hasUsableContext = (!empty($userProfile['skin_type']) || !empty($searchQueries) || !empty($recentViewed) || !empty($cartItems));

        // Available sorts
        $allowedSorts = ['featured', 'for_you', 'discount', 'rating', 'price_asc', 'price_desc'];
        $sort = trim((string)($_GET['sort'] ?? ''));

        // Default sort policy: "for_you" if personalized context exists and sort not explicitly specified, else "featured"
        if ($sort === '') {
            $sort = $hasUsableContext ? 'for_you' : 'featured';
        } elseif (!in_array($sort, $allowedSorts, true)) {
            $sort = 'featured';
        }

        $activeCampaign = $flashSaleModel->getPrimaryActiveCampaign();
        $upcomingCampaign = null;
        $isPersonalizedRanking = false;
        $rankingMode = 'BASELINE';

        if ($activeCampaign && !empty($activeCampaign['hydrated_items'])) {
            $deals = $activeCampaign['hydrated_items'];
            if ($sort === 'for_you' && $hasUsableContext) {
                // Personalized "Dành cho bạn" sort
                $rankResult = $flashSaleModel->rankCampaignCandidates($deals, $userContext);
                $deals = $rankResult['ranked_items'];
                $isPersonalizedRanking = $rankResult['is_personalized'];
                $rankingMode = $rankResult['ranking_mode'];
            } else {
                // Explicit user-selected sorts or baseline featured
                $effectiveSort = ($sort === 'for_you') ? 'featured' : $sort;
                $flashSaleModel->sortCampaignDeals($deals, $effectiveSort);
            }
        } else {
            $deals = [];
            $upcomingCampaign = $flashSaleModel->getUpcomingCampaign();
        }

        $this->render('flash_sale', [
            'campaign'              => $activeCampaign,
            'upcomingCampaign'      => $upcomingCampaign,
            'deals'                 => $deals,
            'currentSort'           => $sort,
            'totalDeals'            => count($deals),
            'hasUsableContext'      => $hasUsableContext,
            'isPersonalizedRanking' => $isPersonalizedRanking,
            'rankingMode'           => $rankingMode,
        ]);
    }

    public function khaosat() {
        require_once __DIR__ . '/AuthController.php';
        (new AuthController($this->pdo))->khaosat();
    }

    public function luukhaosat() {
        require_once __DIR__ . '/AuthController.php';
        (new AuthController($this->pdo))->xulykhaosat();
    }

    public function xulykhaosat() {
        require_once __DIR__ . '/AuthController.php';
        (new AuthController($this->pdo))->xulykhaosat();
    }

    public function storeNetwork(): void {
        $storeAddress = SupportKnowledge::contact()['address'];
        $this->render('info/store-network', [
            'title' => 'Hệ thống cửa hàng SkinSyntax',
            'summary' => $storeAddress !== ''
                ? 'SkinSyntax có một cửa hàng duy nhất tại ' . $storeAddress . ' và không có chi nhánh khác. Ngoài cửa hàng, SkinSyntax phục vụ toàn quốc qua website: tra cứu sản phẩm, tư vấn routine, hỗ trợ đơn hàng và xử lý sau mua.'
                : 'SkinSyntax phục vụ toàn quốc qua website: tra cứu sản phẩm, tư vấn routine, hỗ trợ đơn hàng và xử lý sau mua.',
            'stats' => [
                ...($storeAddress !== '' ? [['value' => $storeAddress, 'label' => 'Cửa hàng duy nhất (mở cửa 8:00 - 20:00 hằng ngày)']] : []),
                ['value' => 'Toàn quốc', 'label' => 'Phạm vi phục vụ qua kênh online'],
                ['value' => SupportKnowledge::contact()['phone'] ?: 'Trung tâm hỗ trợ', 'label' => 'Hotline hỗ trợ (8:00 - 20:00 hằng ngày)'],
            ],
            'channels' => [
                [
                    'title' => 'Mua sắm online tập trung',
                    'text' => 'Tra cứu toàn bộ danh mục, so sánh thành phần, kiểm tra giá bán và đặt hàng trực tiếp trên website SkinSyntax mà không cần chuyển kênh.',
                    'icon' => 'fa-solid fa-bag-shopping',
                ],
                [
                    'title' => 'Tư vấn AI và chat hỗ trợ',
                    'text' => 'Bạn có thể hỏi AI về routine, thành phần, sản phẩm phù hợp hoặc mở khung chat hỗ trợ để trao đổi trực tiếp với bộ phận chăm sóc khách hàng.',
                    'icon' => 'fa-solid fa-headset',
                ],
                [
                    'title' => 'Theo dõi đơn hàng rõ trạng thái',
                    'text' => 'Từ lúc đặt đơn, áp voucher, thanh toán đến khi nhận hàng và hậu mãi, bạn luôn biết đơn hàng của mình đang ở bước nào.',
                    'icon' => 'fa-solid fa-truck-fast',
                ],
            ],
            'serviceSteps' => [
                'Bước 1: Tìm sản phẩm hoặc làm khảo sát da để hệ thống hiểu nhu cầu chăm sóc da của bạn.',
                'Bước 2: Đặt hàng, theo dõi đơn và lưu lịch sử mua sắm ngay trong tài khoản SkinSyntax.',
                'Bước 3: Khi cần hỗ trợ sau mua, mở chat hỗ trợ hoặc gọi hotline để được hướng dẫn tiếp tục.',
            ],
            'helpLinks' => [
                ['label' => 'Khám phá toàn bộ sản phẩm', 'url' => BASE_URL . '/index.php?r=tatca'],
                ['label' => 'Mở gợi ý routine', 'url' => BASE_URL . '/index.php?r=goiy'],
                ['label' => 'Trung tâm hỗ trợ khách hàng', 'url' => BASE_URL . '/index.php?r=ho_tro_khach_hang'],
                ['label' => 'Chính sách bảo hành', 'url' => BASE_URL . '/index.php?r=bao_hanh'],
            ],
        ]);
    }

    private static ?array $highlightedCategoriesCache = null;

    /**
     * Rotate only the server-selected homepage window. The DOM is not
     * reshuffled after render, and pinned rows remain ahead when supported by
     * an existing data source.
     */
    private function selectHomepageCardWindow(array $cards, int $limit, ?int $seed, string $keyField): array {
        $limit = max(1, min(24, $limit));
        $unique = [];
        foreach ($cards as $card) {
            if (!is_array($card)) {
                continue;
            }
            $key = trim((string)($card[$keyField] ?? ''));
            if ($key === '' || isset($unique[$key])) {
                continue;
            }
            $unique[$key] = $card;
        }
        $items = array_values($unique);
        if (count($items) <= 1) {
            return array_slice($items, 0, $limit);
        }

        $seedText = (string)($seed ?? 0);
        usort($items, static function (array $left, array $right) use ($seedText, $keyField): int {
            $leftPinned = !empty($left['is_pinned']) ? 1 : 0;
            $rightPinned = !empty($right['is_pinned']) ? 1 : 0;
            if ($leftPinned !== $rightPinned) {
                return $rightPinned <=> $leftPinned;
            }
            $leftHash = hash('sha256', $seedText . '|' . (string)($left[$keyField] ?? ''));
            $rightHash = hash('sha256', $seedText . '|' . (string)($right[$keyField] ?? ''));
            return strcmp($leftHash, $rightHash);
        });
        return array_slice($items, 0, $limit);
    }

    /**
     * Phase P2.1 Consolidated Public Homepage Lookups.
     * Bundles menu_tree, latest, cats, flash_deals, and primary_campaign into 1 Valkey key.
     */
    public function getHomepagePublicData(bool $primaryOnly = false): array {
        // v6 wraps the public snapshot for the existing miss lease/CAS contract.
        // Campaign boundaries below remain authoritative even within the TTL.
        $cacheKey = $primaryOnly ? 'home:composite_primary:v1' : 'home:composite_public:v6';
        if ($primaryOnly && class_exists('CacheService')) {
            $full=CacheService::getInstance()->get('home:composite_public:v6')['items'] ?? null;
            $now=time();$campaign=$full['primary_campaign']??null;
            if (is_array($full) && isset($full['latest'],$full['cats'],$full['flash_deals'],$full['best_sellers'],
                $full['recent_top_sellers'],$full['category_cards'],$full['brand_cards'],$full['top_searches'])
                && (($full['__next_transition_ts']??null)===null || $now<(int)$full['__next_transition_ts'])
                && (!$campaign || ($now>=(int)($campaign['start_at_ts']??0) && $now<(int)($campaign['end_at_ts']??0)))) {
                $full=$this->getHomepagePublicData();$full['__public_ready']=true;return $full;
            }
        }
        if (class_exists('CacheService')) {
            $entry = CacheService::getInstance()->get($cacheKey);
            $cached = is_array($entry) ? ($entry['items'] ?? null) : null;
            if (is_array($cached) && isset($cached['latest'], $cached['cats'], $cached['flash_deals'], $cached['best_sellers'], $cached['recent_top_sellers'], $cached['category_cards'], $cached['brand_cards'], $cached['top_searches'])) {
                // Không giữ cache Flash Sale qua mốc bắt đầu/kết thúc chiến dịch.
                $now = time();
                $isStale = false;
                if (!empty($cached['primary_campaign'])) {
                    $campaign = $cached['primary_campaign'];
                    $startTs = (int)($campaign['start_at_ts'] ?? 0);
                    $endTs = (int)($campaign['end_at_ts'] ?? 0);
                    if ($now < $startTs || $now >= $endTs) {
                        $isStale = true;
                    }
                }
                if (isset($cached['__next_transition_ts']) && $cached['__next_transition_ts'] !== null
                    && $now >= (int)$cached['__next_transition_ts']) {
                    $isStale = true;
                }
                if (!$isStale) {
                    if (is_int($cached['__refresh_after'] ?? null) && $now >= $cached['__refresh_after']
                        && function_exists('fastcgi_finish_request')) {
                        require_once __DIR__ . '/../services/AfterResponse.php';
                        AfterResponse::defer(function () use ($cacheKey, $entry, $primaryOnly): void {
                            CacheService::getInstance()->refreshIfCurrent(
                                $cacheKey,
                                $entry,
                                function () use ($primaryOnly): array {
                                    [$fresh,$ttl] = $this->buildHomepagePublicData($primaryOnly);
                                    return [['items'=>$fresh],$ttl];
                                }
                            );
                        });
                    }
                    if (!empty($cached['menu_tree']) && method_exists('SanPham', 'setMenuTreeCache')) {
                        SanPham::setMenuTreeCache($cached['menu_tree']);
                    }
                    return $cached;
                }
                CacheService::getInstance()->delete($cacheKey);
            }
        }

        if (class_exists('CacheService')) {
            $entry = CacheService::getInstance()->rememberCatalogPage($cacheKey,300,function () use ($primaryOnly): array {
                [$composite] = $this->buildHomepagePublicData($primaryOnly);
                return ['items'=>$composite];
            },10000);
            return $entry['items'];
        }
        [$composite] = $this->buildHomepagePublicData($primaryOnly);
        return $composite;
    }

    private function buildHomepagePublicData(bool $primaryOnly = false): array {
        require_once __DIR__ . '/../models/FlashSaleCampaign.php';
        $flashSaleModel = new FlashSaleCampaign($this->pdo);

        $startedAt = time();
        $menuTree = StorefrontTiming::measure('public.menu',fn()=> $this->model->menuTree());
        $latest = StorefrontTiming::measure('public.latest',fn()=> $this->model->latest(24, true, true, $primaryOnly));
        $recentTopSellers = !$primaryOnly && method_exists($this->model, 'recentTopSellers')
            ? StorefrontTiming::measure('public.recent',fn()=> $this->model->recentTopSellers(16, 30))
            : [];
        $categoryCards = method_exists($this->model, 'homepageCategoryCards')
            ? StorefrontTiming::measure('public.categories',fn()=> $this->model->homepageCategoryCards(12))
            : [];
        $brandCards = !$primaryOnly && method_exists($this->model, 'homepageBrandCards')
            ? StorefrontTiming::measure('public.brands',fn()=> $this->model->homepageBrandCards(12))
            : [];
        $cats = $this->getHighlightedCategories();
        $flashDeals = $primaryOnly ? [] : StorefrontTiming::measure('public.flash',fn()=> $this->model->getFlashSaleProducts(8));
        $primaryCampaign = $primaryOnly ? null : StorefrontTiming::measure('public.campaign',fn()=> $flashSaleModel->getPrimaryActiveCampaign());
        $topSearches = [];
        try {
            require_once __DIR__ . '/../services/SearchPopularity.php';
            $topSearches = SearchPopularity::top(8);
        } catch (Throwable $e) {
            error_log('homepage popular search lookup skipped: ' . $e->getMessage());
        }

        $composite = [
            'menu_tree' => $menuTree,
            'latest' => $latest,
            // Backward-compatible key; its source is now the completed-order
            // 30-day aggregate rather than the lifetime product counter.
            'best_sellers' => $recentTopSellers,
            'recent_top_sellers' => $recentTopSellers,
            'category_cards' => $categoryCards,
            'brand_cards' => $brandCards,
            'top_searches' => $topSearches,
            'cats' => $cats,
            'flash_deals' => $flashDeals,
            'primary_campaign' => $primaryCampaign,
        ];

        // Anchor the boundary to the start of this build so a transition during
        // the queries still invalidates the result on the next request.
        $nextTransitionTs = !$primaryOnly && class_exists('CacheService') ? $flashSaleModel->getNextCampaignTransitionTimestamp($startedAt) : null;
        $now = time();
        $ttl = $nextTransitionTs === null ? 300 : max(1, min(300, $nextTransitionTs - $now));
        $composite['__next_transition_ts'] = $nextTransitionTs;
        $composite['__refresh_after'] = $now + 120;
        return [$composite, $ttl];
    }

    /**
     * @deprecated Legacy category aggregation on san_pham.danh_muc_day_du string.
     * Retained for backward compatibility. Storefront mega menu and admin pages
     * strictly read from canonical collection `danh_muc` via SanPham::menuTree().
     */
    private function getHighlightedCategories(): array {
        if (self::$highlightedCategoriesCache !== null) {
            return self::$highlightedCategoriesCache;
        }

        if (class_exists('CacheService')) {
            $cached = CacheService::getInstance()->get('home:highlighted_categories');
            if (is_array($cached) && !empty($cached)) {
                self::$highlightedCategoriesCache = $cached;
                return $cached;
            }
        }

        $cacheFile = dirname(__DIR__, 2) . '/storage/cache/highlighted_categories.json';
        if (file_exists($cacheFile)) {
            $mtime = filemtime($cacheFile);
            if ($mtime !== false && (time() - $mtime) < 3600) {
                $cached = json_decode((string)@file_get_contents($cacheFile), true);
                if (is_array($cached) && !empty($cached)) {
                    self::$highlightedCategoriesCache = $cached;
                    return $cached;
                }
            }
        }

        // Pipeline gom nhóm và đếm danh mục bằng MongoDB
        try {
            $result = ProductQueryCache::remember('highlightedCategories', 600, function (): array {
                $pipeline = [
                    ['$match' => ['danh_muc_day_du' => ['$nin' => [null, '']]]],
                    ['$group' => ['_id' => '$danh_muc_day_du', 'so_luong' => ['$sum' => 1]]],
                    ['$sort' => ['so_luong' => -1]],
                    ['$limit' => 6]
                ];

                $cursor = $this->pdo->san_pham->aggregate($pipeline);
                $result = [];

                foreach ($cursor as $doc) {
                    $result[] = [
                        'danh_muc_day_du' => (string) $doc['_id'],
                        'so_luong' => (int) $doc['so_luong']
                    ];
                }
                return $result;
            });

            if (!empty($result)) {
                self::$highlightedCategoriesCache = $result;
                if (class_exists('CacheService')) {
                    CacheService::getInstance()->set('home:highlighted_categories', $result, 3600);
                }
            }

            return $result;
        } catch (Throwable $e) {
            error_log('highlight categories MongoDB error: ' . $e->getMessage());
            return [];
        }
    }

    /** Mã chủ suất giữ giá live mascot của khách đang đăng nhập ('' nếu không phải khách hàng). */
    private function mascotLiveOwner(): string {
        if (!function_exists('current_role') || current_role() !== 'khach_hang') return '';
        require_once __DIR__ . '/../services/LiveOffer.php';
        return LiveOffer::mascotOwnerId(current_user() ?? []);
    }

    /** Số giây còn lại của suất giá live đang giữ theo sản phẩm (chỉ khách đăng nhập có suất còn hạn). */
    private function mascotHoldSecondsLeft(array $productIds): array {
        $owner = $this->mascotLiveOwner();
        if ($owner === '' || $productIds === []) return [];
        require_once __DIR__ . '/../services/LiveOffer.php';
        $out = [];
        try {
            $store = LiveOffer::mascotStore($this->pdo);
            $now = time();
            foreach ($productIds as $pid) {
                $hold = $store->activeHoldForOwner($owner, (string)$pid, $now);
                if ($hold) {
                    $left = (int)($hold['expires_at'] ?? 0) - $now;
                    if ($left > 0) $out[(string)$pid] = $left;
                }
            }
        } catch (Throwable $e) {
            error_log('Mascot hold countdown unavailable: ' . get_class($e));
        }
        return $out;
    }

    /** Số giây còn lại để chuyển khoản giữ giá live của một đơn (null nếu đơn không có suất giá live kèm hạn). */
    private function mascotPayWindowSecondsLeft(int $orderId): ?int {
        if ($orderId <= 0) return null;
        require_once __DIR__ . '/../services/LiveOffer.php';
        try {
            $payBy = LiveOffer::mascotStore($this->pdo)->payByForOrder($orderId);
        } catch (Throwable $e) {
            error_log('Mascot pay window unavailable: ' . get_class($e));
            return null;
        }
        return $payBy === null ? null : max(0, $payBy - time());
    }

    /** Trả suất mascot của một dòng giỏ bị xóa. */
    private function releaseMascotHold(string $productId): void {
        $owner = $this->mascotLiveOwner();
        if ($owner === '') return;
        require_once __DIR__ . '/../services/LiveOffer.php';
        LiveOffer::mascotCartChange($this->pdo, $owner, $productId, 0);
    }

    public function giohang() {
        // Xử lý POST requests
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? null;
            $product_id = $_POST['product_id'] ?? null;

            if ($action === 'clear_cart') {
                $expected = $_SESSION['clear_cart_csrf'] ?? '';
                $token = $_POST['csrf'] ?? null;
                if (!is_string($token) || $expected === '' || !hash_equals($expected, $token)) {
                    set_flash('error', 'Vui lòng tải lại trang giỏ hàng rồi thử lại.');
                    header('Location: ' . BASE_URL . '/index.php?r=giohang', true, 303);
                    return;
                }
                foreach (array_keys((array)($_SESSION['gio_hang'] ?? [])) as $clearedId) {
                    $this->releaseMascotHold((string)$clearedId);
                }
                unset($_SESSION['gio_hang'], $_SESSION['live_cart_offers'], $_SESSION['checkout_items'],
                    $_SESSION['checkout_voucher'], $_SESSION['checkout_points'], $_SESSION['checkout_payment_method'],
                    $_SESSION['checkout_address_choice'], $_SESSION['checkout_new_receiver'],
                    $_SESSION['checkout_preview_subtotal']);
                header('Location: ' . BASE_URL . '/index.php?r=giohang', true, 303);
                return;
            }
            
            if ($action === 'update_qty' && $product_id) {
                if (!isset($_SESSION['gio_hang'][$product_id])) {
                    http_response_code(409);
                    return;
                }
                $qty = max(1, (int)($_POST['qty'] ?? 1));
                require_once __DIR__ . '/../services/LiveOffer.php';
                $mascotOwner = $this->mascotLiveOwner();
                $mascotChange = LiveOffer::mascotCartChange($this->pdo, $mascotOwner, (string)$product_id, $qty);
                if (!$mascotChange['allowed']) {
                    http_response_code(422);
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => false, 'message' => $mascotChange['message'], 'max_qty' => (int)($mascotChange['hold']['qty'] ?? 0)], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $_SESSION['gio_hang'][$product_id] = $qty;
                if ((isset($_SESSION['live_cart_offers'][$product_id]) || $mascotChange['hold'] !== null) && ($_POST['include_price'] ?? '') === '1') {
                    $product = $this->model->findById((string)$product_id, true);
                    if ($product) {
                        require_once __DIR__ . '/../models/FlashSaleCampaign.php';
                        require_once __DIR__ . '/../services/LiveOffer.php';
                        $pricing = (new FlashSaleCampaign($this->pdo))->resolveEffectivePrice((string)$product_id, null, $product);
                        $pricing = LiveOffer::cartPricing($this->pdo, (string)$product_id, $qty, $pricing, $mascotOwner);
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['unit_price' => (int)$pricing['effective_price'], 'is_live_offer' => !empty($pricing['is_live_offer'])]);
                        exit;
                    }
                }
                http_response_code(200);
                exit;
            } elseif ($action === 'delete' && $product_id) {
                $this->releaseMascotHold((string)$product_id);
                unset($_SESSION['gio_hang'][$product_id], $_SESSION['live_cart_offers'][$product_id]);
                require_once __DIR__ . '/../services/InteractionLogger.php';
                InteractionLogger::logCartRemove($product_id);
                http_response_code(200);
                exit;
            }
        }
        
        // Hiển thị giỏ hàng
        $items = [];
        if (!empty($_SESSION['gio_hang'])) {
            require_once __DIR__ . '/../models/FlashSaleCampaign.php';
            $campaignModel = new FlashSaleCampaign($this->pdo);

            foreach ($_SESSION['gio_hang'] as $product_id => $qty) {
                $product = $this->model->findById($product_id, true);
                if ($product && (!method_exists($this->model, 'isProductAvailable') || $this->model->isProductAvailable($product))) {
                    $stock = method_exists($this->model, 'getProductStock') ? $this->model->getProductStock($product) : null;
                    if ($stock !== null && (int)$qty > $stock) {
                        $_SESSION['gio_hang'][$product_id] = $stock;
                        $qty = $stock;
                    }
                    $pricing = $campaignModel->resolveEffectivePrice((string)$product_id, null, $product);
                    require_once __DIR__ . '/../services/LiveOffer.php';
                    $pricing = LiveOffer::cartPricing($this->pdo, (string)$product_id, (int)$qty, $pricing, $this->mascotLiveOwner());
                    $items[$product_id] = [
                        'product' => $product,
                        'qty' => $qty,
                        'stock' => $stock,
                        'pricing' => $pricing,
                        'unit_price' => (int)$pricing['effective_price'],
                    ];
                } else {
                    unset($_SESSION['gio_hang'][$product_id], $_SESSION['live_cart_offers'][$product_id]);
                }
            }
        }
        $this->render('giohang', ['items' => $items, 'mascotHoldLeft' => $this->mascotHoldSecondsLeft(array_keys($items))]);
    }

    public function xoaGioHang() {
        $product_id = $_POST['product_id'] ?? $_GET['id'] ?? null;
        if ($product_id && isset($_SESSION['gio_hang'][$product_id])) {
            $this->releaseMascotHold((string)$product_id);
            unset($_SESSION['gio_hang'][$product_id], $_SESSION['live_cart_offers'][$product_id]);
            require_once __DIR__ . '/../services/InteractionLogger.php';
            InteractionLogger::logCartRemove($product_id);
        }
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true]);
            exit;
        }
        redirect(BASE_URL . '/index.php?r=giohang');
    }

    public function goiy() {
        $user = current_user() ?? [];
        $email = trim((string)($user['email'] ?? ''));
        $isLoggedIn = $email !== '';
        $filters = [
            'keyword' => trim((string)($_GET['keyword'] ?? '')),
            'danh_muc' => trim((string)($_GET['danh_muc'] ?? $_GET['category'] ?? '')),
            'thuong_hieu' => trim((string)($_GET['thuong_hieu'] ?? $_GET['brand'] ?? '')),
            'gia_tu' => trim((string)($_GET['gia_tu'] ?? $_GET['price_min'] ?? '')),
            'gia_den' => trim((string)($_GET['gia_den'] ?? $_GET['price_max'] ?? '')),
            'sort' => trim((string)($_GET['sort'] ?? 'default')),
            'loai_da' => trim((string)($_GET['loai_da'] ?? '')),
            'danh_gia' => trim((string)($_GET['danh_gia'] ?? '')),
            'giam_gia' => trim((string)($_GET['giam_gia'] ?? '')),
            'con_hang' => trim((string)($_GET['con_hang'] ?? '')),
        ];

        // Case A: Guest user (Not logged in)
        if (!$isLoggedIn) {
            $publicData = StorefrontTiming::measure('goiy.public',fn()=> $this->loadPublicRecommendationData($filters, 'goiy guest'));

            $this->render('goiy', [
                'userState' => 'guest',
                'isLoggedIn' => false,
                'hasSurvey' => false,
                'showPublicDiscovery' => true,
                'publicFilters' => $filters,
                'publicProducts' => $publicData['products'],
                'totalFiltered' => $publicData['totalFiltered'] ?? 0,
                'publicPagination' => $publicData['pagination'] ?? [],
                'publicSections' => $publicData['sections'],
                'brandOptions' => $publicData['brands'],
                'categoryOptions' => $publicData['categories'],
                'facets' => $publicData['facets'] ?? null,
                'mongoUnavailableMessage' => $publicData['message'],
            ]);
            return;
        }

        $temporaryConsultation = null;
        try {
            $profile = StorefrontTiming::measure('goiy.profile',fn()=> $this->buildRecommendationProfile($email));
            $temporaryConsultation = SkinConsultationSession::get($user);
            if ($profile && $temporaryConsultation) {
                $profile = $this->applyConsultationCheckIn($profile, $temporaryConsultation);
            }
            $hasValidProfile = $this->hasValidSkinProfile($profile);

            // Case B: Logged in but incomplete / no skin profile
            if (!$hasValidProfile) {
                $publicData = $this->loadPublicRecommendationData($filters, 'goiy incomplete profile');
                $this->render('goiy', [
                    'userState' => 'logged_in_no_profile',
                    'isLoggedIn' => true,
                    'hasSurvey' => false,
                    'showPublicDiscovery' => true,
                    'needsSurvey' => true,
                    'recommendationProfile' => $profile,
                    'surveyUrl' => BASE_URL . '/index.php?r=khaosat',
                    'skinProfilePromptMessage' => 'Hoàn thành khảo sát da để SkinSyntax hiểu làn da của bạn.',
                    'publicFilters' => $filters,
                    'publicProducts' => $publicData['products'],
                    'totalFiltered' => $publicData['totalFiltered'] ?? 0,
                    'publicPagination' => $publicData['pagination'] ?? [],
                    'publicSections' => $publicData['sections'],
                    'brandOptions' => $publicData['brands'],
                    'categoryOptions' => $publicData['categories'],
                    'facets' => $publicData['facets'] ?? null,
                    'mongoUnavailableMessage' => $publicData['message'],
                    'temporaryConsultation' => $temporaryConsultation,
                ]);
                return;
            }

            // Case C: Logged in and HAS skin profile
            $llamaResult = StorefrontTiming::measure('goiy.routine',fn()=> $this->fetchLlamaIndexRecommendations($profile ?? [], $user));
            $profileMessage = '';

            // A complete profile renders only the personalized workspace. The
            // public discovery rails/facets/options are not used in this branch.
            $publicData = [];
        } catch (Throwable $e) {
            error_log('goiy profile MongoDB error: ' . $e->getMessage());
            $profile = null;
            $llamaResult = [
                'ok' => false,
                'message' => 'Hiện chưa thể tải hồ sơ gợi ý. Vui lòng kiểm tra MongoDB hoặc thử lại sau.',
                'answer_text' => '',
                'products' => [],
            ];
            $profileMessage = 'Hiện chưa thể tải hồ sơ gợi ý. Vui lòng kiểm tra MongoDB hoặc thử lại sau.';
            $publicData = [
                'products' => [],
                'totalFiltered' => 0,
                'sections' => [],
                'brands' => [],
                'categories' => [],
                'message' => $profileMessage,
            ];
        }

        $this->render('goiy', [
            'userState' => 'logged_in_with_profile',
            'isLoggedIn' => true,
            'hasSurvey' => true,
            'needsSurvey' => false,
            'recommendationProfile' => $profile,
            'surveyUrl' => BASE_URL . '/index.php?r=khaosat',
            'llamaRecommendation' => $llamaResult,
            'publicSections' => $publicData['sections'] ?? [],
            'publicFilters' => $filters,
            'publicProducts' => $publicData['products'] ?? [],
            'totalFiltered' => $publicData['totalFiltered'] ?? 0,
            'publicPagination' => $publicData['pagination'] ?? [],
            'brandOptions' => $publicData['brands'] ?? [],
            'categoryOptions' => $publicData['categories'] ?? [],
            'facets' => $publicData['facets'] ?? null,
            'profileUnavailableMessage' => $profileMessage,
            'temporaryConsultation' => $temporaryConsultation,
        ]);
    }

    private function applyConsultationCheckIn(array $profile, array $consultation): array {
        $checkIn = is_array($consultation['skin_checkin'] ?? null) ? $consultation['skin_checkin'] : [];
        if (array_key_exists('muc_do_nhay_cam', $checkIn)) {
            $profile['sensitivity'] = trim((string)$checkIn['muc_do_nhay_cam']);
        }
        if (!empty($checkIn['van_de_da'])) {
            $profile['concerns'] = array_values(array_filter(array_map('strval', (array)$checkIn['van_de_da'])));
        }
        if (trim((string)($checkIn['muc_tieu_cham_soc'] ?? '')) !== '') {
            $profile['goal'] = trim((string)$checkIn['muc_tieu_cham_soc']);
            $profile['muc_tieu_cham_soc'] = $profile['goal'];
        }
        if ((int)($checkIn['ngan_sach'] ?? 0) > 0) {
            $profile['budget'] = (int)$checkIn['ngan_sach'];
            $profile['budget_label'] = number_format($profile['budget'], 0, ',', '.') . ' VND';
        }
        $prefs = is_array($consultation['product_preferences'] ?? null) ? $consultation['product_preferences'] : [];
        $profile['owned_product_ids'] = array_values(array_unique(array_map('strval', (array)($prefs['owned_product_ids'] ?? []))));
        $profile['profile_source'] = 'temporary_checkin';
        $profile['consultation_session_id'] = trim((string)($consultation['session_id'] ?? ''));
        return $profile;
    }

    public function saveConsultationPreference(): void {
        $user = current_user() ?? [];
        if (empty($user['email'])) {
            $this->jsonResponse(['ok' => false, 'message' => 'Vui lòng đăng nhập để lưu lựa chọn tư vấn.'], 401);
        }
        $productId = trim((string)($_POST['product_id'] ?? $_POST['ma_san_pham'] ?? ''));
        $preference = trim((string)($_POST['preference'] ?? ''));
        $product = $productId !== '' ? $this->model->findById($productId, true) : null;
        if (!$product || !$this->model->isProductAvailable($product)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Sản phẩm không còn khả dụng trong catalog.'], 422);
        }
        $record = SkinConsultationSession::get($user);
        if (!$record) {
            try {
                $email = trim((string)($user['email'] ?? ''));
                $profile = $email !== '' ? $this->buildRecommendationProfile($email) : null;
                if (!$profile || !$this->hasValidSkinProfile($profile)) {
                    $this->jsonResponse(['ok' => false, 'message' => 'Hãy hoàn thành hồ sơ da trước khi lưu sản phẩm đã có.'], 422);
                }
                $record = SkinConsultationSession::start($user, (string)($profile['profile_id'] ?? ''), [
                    'muc_do_nhay_cam' => (string)($profile['sensitivity'] ?? ''),
                    'van_de_da' => (array)($profile['concerns'] ?? []),
                    'muc_tieu_cham_soc' => (string)($profile['goal'] ?? ''),
                    'ngan_sach' => (int)($profile['budget'] ?? 0),
                ], 'quick');
            } catch (Throwable $e) {
                error_log('consultation preference session start failed: ' . $e->getMessage());
                $record = null;
            }
        }
        $record = $record ? SkinConsultationSession::updatePreference($user, $productId, $preference) : null;
        if (!$record) {
            $this->jsonResponse(['ok' => false, 'message' => 'Chưa có phiên tư vấn tạm thời để lưu lựa chọn.'], 422);
        }
        $this->jsonResponse([
            'ok' => true,
            'preference' => $preference,
            'product_id' => $productId,
            'message' => $preference === 'owned' ? 'Đã ghi nhận bạn đã có sản phẩm này.' : 'Đã lưu lựa chọn của bạn.',
        ]);
    }

    private function beautySwipeState(): array {
        $state = $_SESSION['skinsyntax_beauty_swipe_v1'] ?? [];
        if (!is_array($state)) $state = [];
        foreach (['pool_ids', 'seen_ids', 'liked_ids', 'skipped_ids', 'history', 'processed_request_ids'] as $key) {
            if (!is_array($state[$key] ?? null)) $state[$key] = [];
        }
        $state['current_id'] = trim((string)($state['current_id'] ?? ''));
        return $state;
    }

    private function beautySwipeProduct(string $id): ?array {
        try {
            $product = $this->model->findById($id, true);
            if (!$product || !$this->model->isProductAvailable($product)) return null;
            $product = (array)$product;
            $productId = trim((string)($product['id'] ?? $product['ma_san_pham'] ?? $id));
            $rawIngredients = $product['thanh_phan_chinh'] ?? $product['thanh_phan'] ?? [];
            if (!is_array($rawIngredients)) $rawIngredients = [$rawIngredients];
            $ingredients = [];
            foreach ($rawIngredients as $ingredient) {
                if (!is_scalar($ingredient)) continue;
                $ingredient = trim((string)$ingredient);
                if ($ingredient !== '') $ingredients[] = $ingredient;
            }
            $image = resolve_image_url(product_image_source($product)) ?: default_placeholder_image();
            $imageFallbacks = function_exists('product_image_urls') ? product_image_urls($product, 8) : [];
            $imageFallbacks = array_values(array_filter(array_map(
                static fn($url): string => resolve_image_url((string)$url),
                $imageFallbacks
            ), static fn(string $url): bool => $url !== '' && $url !== $image));
            return [
                'id' => $productId,
                'name' => trim((string)($product['ten_san_pham'] ?? $product['name'] ?? 'Sản phẩm SkinSyntax')),
                'brand' => trim((string)($product['thuong_hieu'] ?? $product['brand'] ?? '')),
                'price' => (int)($product['gia_ban'] ?? $product['price'] ?? 0),
                'original_price' => (int)($product['gia_thi_truong'] ?? $product['original_price'] ?? 0),
                'image' => $image,
                'image_fallbacks' => $imageFallbacks,
                'stock' => $this->model->getProductStock($product),
                'detail_url' => BASE_URL . '/index.php?r=chitiet&id=' . rawurlencode($productId),
                'ingredients' => array_values(array_unique($ingredients)),
            ];
        } catch (Throwable $e) {
            error_log('beauty swipe product lookup failed: ' . $e->getMessage());
            return null;
        }
    }

    private function beautySwipeNext(array &$state): ?array {
        foreach ($state['pool_ids'] as $id) {
            $id = trim((string)$id);
            if ($id === '' || in_array($id, $state['seen_ids'], true)) continue;
            $product = $this->beautySwipeProduct($id);
            if ($product) {
                $state['current_id'] = $id;
                return $product;
            }
            $state['seen_ids'][] = $id;
        }
        $state['current_id'] = '';
        return null;
    }

    public function beautySwipe(): void {
        $state = $this->beautySwipeState();
        if (!$state['pool_ids']) {
            try {
                foreach ($this->model->bestSellers(24) as $product) {
                    $id = trim((string)($product['id'] ?? $product['ma_san_pham'] ?? ''));
                    if ($id !== '' && $this->model->isProductAvailable($product)) $state['pool_ids'][] = $id;
                }
                $state['pool_ids'] = array_values(array_unique($state['pool_ids']));
            } catch (Throwable $e) {
                error_log('beauty swipe catalog error: ' . $e->getMessage());
            }
        }
        $product = $state['current_id'] !== '' ? $this->beautySwipeProduct($state['current_id']) : null;
        if (!$product) $product = $this->beautySwipeNext($state);
        $_SESSION['skinsyntax_beauty_swipe_v1'] = $state;
        $this->render('beauty_swipe', [
            'swipeProduct' => $product,
            'swipeRemaining' => max(0, count($state['pool_ids']) - count($state['seen_ids'])),
            'swipeLikedIds' => $state['liked_ids'],
        ]);
    }

    public function beautySwipeAction(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->jsonResponse(['ok' => false, 'message' => 'Method not allowed.'], 405);
        }
        $state = $this->beautySwipeState();
        $action = trim((string)($_POST['action'] ?? ''));
        $requestId = trim((string)($_POST['request_id'] ?? ''));
        if ($requestId !== '' && in_array($requestId, $state['processed_request_ids'], true)) {
            $current = $state['current_id'] !== '' ? $this->beautySwipeProduct($state['current_id']) : null;
            $this->jsonResponse(['ok' => true, 'duplicate' => true, 'product' => $current, 'remaining' => count($state['pool_ids']) - count($state['seen_ids'])]);
        }
        if ($requestId !== '') $state['processed_request_ids'][] = $requestId;
        $state['processed_request_ids'] = array_slice(array_values(array_unique($state['processed_request_ids'])), -40);

        if ($action === 'undo') {
            $last = array_pop($state['history']);
            if (is_array($last) && !empty($last['id'])) {
                $id = (string)$last['id'];
                $state['seen_ids'] = array_values(array_diff($state['seen_ids'], [$id]));
                $state['liked_ids'] = array_values(array_diff($state['liked_ids'], [$id]));
                $state['skipped_ids'] = array_values(array_diff($state['skipped_ids'], [$id]));
                $state['current_id'] = $id;
            }
        } elseif (in_array($action, ['like', 'skip', 'save'], true)) {
            $id = trim((string)($_POST['product_id'] ?? ''));
            if ($id === '' || $id !== $state['current_id'] || in_array($id, $state['seen_ids'], true)) {
                $this->jsonResponse(['ok' => false, 'message' => 'Thao tác đã cũ hoặc không hợp lệ.'], 409);
            }
            if (!$this->beautySwipeProduct($id)) {
                $this->jsonResponse(['ok' => false, 'message' => 'Sản phẩm không còn khả dụng.'], 422);
            }
            $state['seen_ids'][] = $id;
            $state['history'][] = ['id' => $id, 'action' => $action];
            if ($action === 'like' || $action === 'save') $state['liked_ids'][] = $id;
            if ($action === 'skip') $state['skipped_ids'][] = $id;
            $state['current_id'] = '';
            $state['liked_ids'] = array_values(array_unique($state['liked_ids']));
            $state['skipped_ids'] = array_values(array_unique($state['skipped_ids']));
        }
        $next = $state['current_id'] !== '' ? $this->beautySwipeProduct($state['current_id']) : $this->beautySwipeNext($state);
        $_SESSION['skinsyntax_beauty_swipe_v1'] = $state;
        $this->jsonResponse(['ok' => true, 'product' => $next, 'remaining' => max(0, count($state['pool_ids']) - count($state['seen_ids']))]);
    }

    private function loadPublicRecommendationData(array $filters, string $logContext = 'goiy'): array {
        $data = [
            'products' => [],
            'totalFiltered' => 0,
            'sections' => [],
            'brands' => [],
            'categories' => [],
            'facets' => null,
            'message' => '',
        ];

        try {
            $sortKey = trim((string)($filters['sort'] ?? 'default'));
            $hasActiveFilter = ($filters['keyword'] !== '') || ($filters['gia_tu'] !== '') || ($filters['gia_den'] !== '') || ($filters['danh_muc'] !== '') || ($filters['thuong_hieu'] !== '')
                || (($filters['loai_da'] ?? '') !== '') || (($filters['danh_gia'] ?? '') !== '') || (($filters['giam_gia'] ?? '') !== '') || (($filters['con_hang'] ?? '') !== '')
                || ($sortKey !== '' && $sortKey !== 'default');
            $extra = [
                'brand' => $filters['thuong_hieu'],
                'price_min' => $filters['gia_tu'],
                'price_max' => $filters['gia_den'],
                'skin' => in_array(($filters['loai_da'] ?? ''), ['dau', 'kho', 'nhay_cam', 'mun'], true) ? $filters['loai_da'] : '',
                'min_rating' => ($filters['danh_gia'] ?? '') === '4' ? 4 : 0,
                'on_sale' => ($filters['giam_gia'] ?? '') === '1',
                'in_stock' => ($filters['con_hang'] ?? '') === '1',
            ];
            if ($hasActiveFilter) {
                // Dùng cùng bộ tìm của trang tất cả (tách từ khóa, không phân biệt dấu, xếp hạng) thay vì regex nguyên cụm
                // Cache 120 s như trang tất cả: đổi qua lại bộ lọc trả về tức thì
                $goiySort = $sortKey !== '' ? $sortKey : 'default';
                $perPage = 24;
                $page = max(1, min(10000, filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1));
                $loadPage = fn(int $number): array => ProductQueryCache::remember(
                    'goiyFilter:' . md5(json_encode([$filters['keyword'], $filters['danh_muc'], $goiySort, $extra, $number, 'v' => 2], JSON_UNESCAPED_UNICODE)),
                    120,
                    fn() => $this->model->paginate($number, $perPage, $filters['keyword'], '', $filters['danh_muc'], '', true, '', $goiySort, $extra)
                );
                $searchResult = $loadPage($page);
                $lastPage = max(1, (int)ceil(($searchResult['total'] ?? 0) / $perPage));
                if ($page > $lastPage) {
                    $page = $lastPage;
                    $searchResult = $loadPage($page);
                }
                $data['products'] = $searchResult['items'] ?? [];
                $data['totalFiltered'] = (int)($searchResult['total'] ?? 0);
                $data['pagination'] = ['page' => $page, 'lastPage' => $lastPage];
            } else {
                // Các khối gợi ý chỉ hiện khi chưa lọc
                $data['sections'] = StorefrontTiming::measure('goiy.public.sections',fn()=> $this->model->publicRecommendationSections(6, $filters, $sortKey));
            }
            try {
                $data['facets'] = StorefrontTiming::measure('goiy.public.facets',fn()=> $this->model->catalogFacets($filters['keyword'], '', $filters['danh_muc'], $extra));
            } catch (Throwable $e) {
                error_log($logContext . ' facets error: ' . $e->getMessage());
                $data['facets'] = null;
            }
            $data['brands'] = method_exists($this->model, 'listBrandOptions') ? StorefrontTiming::measure('goiy.public.brands',fn()=>ProductQueryCache::remember('filterOptions:brands', 600, fn() => $this->model->listBrandOptions())) : [];
            $data['categories'] = method_exists($this->model, 'listCategoryOptions') ? StorefrontTiming::measure('goiy.public.categories',fn()=>ProductQueryCache::remember('filterOptions:categories', 600, fn() => $this->model->listCategoryOptions())) : [];
        } catch (Throwable $e) {
            error_log($logContext . ' MongoDB error: ' . $e->getMessage());
            $data['message'] = 'Hiện chưa thể tải dữ liệu sản phẩm. Vui lòng thử lại sau.';
        }

        return $data;
    }

    /**
     * Trang "Tất cả danh mục": danh mục cha + các danh mục lá (kèm số sản phẩm),
     * mỗi liên kết dẫn tới tatca lọc theo loai[].
     */
    public function danhmuc(): void {
        if (($_GET['view'] ?? null) === 'brands') {
            $this->brandDirectory();
            return;
        }

        $groups = [];
        $message = '';
        try {
            $cards = method_exists($this->model, 'homepageCategoryCards') ? $this->model->homepageCategoryCards(24) : [];
            $facets = $this->model->catalogFacets('', '', '', []);
            $countById = [];
            foreach ((array)($facets['categories'] ?? []) as $c) {
                $countById[(int)($c['id'] ?? 0)] = (int)($c['count'] ?? 0);
            }
            $hierarchy = $this->model->getCategoryHierarchyForDisplay();
            $byId = (array)($hierarchy['by_id'] ?? []);
            foreach ($cards as $card) {
                $pid = (int)($card['id'] ?? 0);
                $leafIds = array_values(array_unique(array_map('intval', (array)($hierarchy['leaf_ids_by_node'][$pid] ?? [$pid]))));
                $leaves = [];
                $total = 0;
                foreach ($leafIds as $lid) {
                    $cnt = (int)($countById[$lid] ?? 0);
                    if ($cnt <= 0) {
                        continue;
                    }
                    $total += $cnt;
                    $leaves[] = ['id' => $lid, 'name' => (string)($byId[$lid]['ten_danh_muc'] ?? ('#' . $lid)), 'count' => $cnt];
                }
                if (!$leaves) {
                    continue;
                }
                usort($leaves, static fn($a, $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);
                $groups[] = [
                    'id' => $pid,
                    'name' => (string)($card['name'] ?? ''),
                    'product' => is_array($card['product'] ?? null) ? $card['product'] : [],
                    'count' => $total,
                    'leaf_ids' => array_column($leaves, 'id'),
                    'leaves' => $leaves,
                ];
            }
        } catch (Throwable $e) {
            error_log('danhmuc MongoDB error: ' . $e->getMessage());
            $message = 'Hiện chưa thể tải danh mục sản phẩm. Vui lòng thử lại sau.';
        }
        $this->render('danhmuc', ['categoryGroups' => $groups, 'categoryMessage' => $message]);
    }

    public function skincareGuide(): void {
        require_once __DIR__ . '/../models/ContentArticle.php';
        $model = new ContentArticle($this->pdo);
        $topics = $model->publicTopics();
        $category = is_string($_GET['category'] ?? null) ? $_GET['category'] : '';
        if (!isset($topics[$category])) $category = '';
        $this->render('skincare_guide', [
            'result' => $model->publicList(max(1, (int)($_GET['page'] ?? 1)), 12, $category),
            'guideTopics' => $topics,
            'guideHasPublished' => $category !== '' || $model->hasPublished(),
            'guideCategory' => $category,
        ]);
    }

    public function skincareArticle(): void {
        require_once __DIR__ . '/../models/ContentArticle.php';
        $articleModel=new ContentArticle($this->pdo);
        $article=$articleModel->findBySlug(trim((string)($_GET['slug']??'')), true);
        if(!$article){http_response_code(404);$this->render('404');return;}
        $ids=array_values(array_filter(array_map('strval',(array)($article['related_product_ids']??[]))));
        $related=[];
        if($ids){$values=array_map(static fn(string $id)=>ctype_digit($id)?(int)$id:$id,$ids);foreach($this->pdo->san_pham->find(['ma_san_pham'=>['$in'=>$values]],['projection'=>['_id'=>0,'ma_san_pham'=>1,'ten_san_pham'=>1,'gia_ban'=>1,'link_hinh_anh'=>1,'hinh_anh'=>1]]) as $product)$related[]=(array)$product;}
        $article['body_html']=ContentCmsDomain::sanitizeHtml((string)($article['body_html']??''));
        $title=(string)($article['seo']['title']??$article['title']);$description=(string)($article['seo']['description']??$article['excerpt']??'');$url=BASE_URL.'/index.php?r=cam_nang_bai_viet&slug='.rawurlencode((string)$article['slug']);$this->render('skincare_article',['article'=>$article,'relatedProducts'=>$related,'pageTitle'=>$title,'seoDescription'=>$description,'seoOgTitle'=>$title,'seoOgDescription'=>$description,'seoOgUrl'=>$url,'seoOgImage'=>(string)($article['cover_media']['url']??''),'seoJsonLd'=>['@context'=>'https://schema.org','@type'=>'Article','headline'=>(string)$article['title'],'description'=>$description,'datePublished'=>(string)($article['published_at']??''),'dateModified'=>(string)($article['updated_at']??''),'mainEntityOfPage'=>['@type'=>'WebPage','@id'=>$url]]]);
    }

    private function brandDirectory(): void {
        $query = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
        $brands = [];
        $loadFailed = false;
        try {
            $brands = $this->model->catalogFacets('', '', '', [])['brands'] ?? [];
            if ($query !== '') {
                $brands = array_values(array_filter($brands, static fn(array $brand): bool =>
                    mb_stripos($brand['name'], $query, 0, 'UTF-8') !== false));
            }
        } catch (Throwable $e) {
            error_log('Brand directory: unable to load catalog facets');
            $loadFailed = true;
        }

        $pageSize = 48;
        $lastPage = max(1, (int)ceil(count($brands) / $pageSize));
        $requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
        $page = max(1, min($lastPage, $requestedPage));
        $this->render('brand_directory', [
            'brands' => array_slice($brands, ($page - 1) * $pageSize, $pageSize),
            'totalBrands' => count($brands),
            'query' => $query,
            'page' => $page,
            'lastPage' => $lastPage,
            'loadFailed' => $loadFailed,
        ]);
    }

    public function productCollection(): void {
        $type = trim((string)($_GET['type'] ?? 'best_seller'));
        $allowedTypes = ['best_seller', 'top_rated', 'discount', 'most_viewed', 'new'];
        $invalidType = !in_array($type, $allowedTypes, true);
        if ($invalidType) {
            $type = 'best_seller';
        }

        $filters = [
            'keyword' => trim((string)($_GET['keyword'] ?? '')),
            'danh_muc' => trim((string)($_GET['danh_muc'] ?? $_GET['category'] ?? '')),
            'thuong_hieu' => trim((string)($_GET['thuong_hieu'] ?? $_GET['brand'] ?? '')),
            'gia_tu' => trim((string)($_GET['gia_tu'] ?? $_GET['price_min'] ?? '')),
            'gia_den' => trim((string)($_GET['gia_den'] ?? $_GET['price_max'] ?? '')),
            'sort' => trim((string)($_GET['sort'] ?? 'default')),
        ];
        $page = max(1, (int)($_GET['page'] ?? 1));
        $result = ['type' => $type, 'items' => [], 'total' => 0, 'page' => $page, 'perPage' => 20, 'pages' => 1];
        $message = $invalidType ? 'Nhóm sản phẩm không hợp lệ, SkinSyntax đang hiển thị sản phẩm bán chạy nhất.' : '';

        try {
            $result = $this->model->getCollectionProducts($type, $filters, $page, 20, $filters['sort']);
        } catch (Throwable $e) {
            error_log('product_collection MongoDB error: ' . $e->getMessage());
            $message = 'Hiện chưa thể tải danh sách sản phẩm. Vui lòng thử lại sau.';
        }

        $brands = [];
        $categories = [];
        try {
            $brands = method_exists($this->model, 'listBrandOptions') ? ProductQueryCache::remember('filterOptions:brands', 600, fn() => $this->model->listBrandOptions()) : [];
            $categories = method_exists($this->model, 'listCategoryOptions') ? ProductQueryCache::remember('filterOptions:categories', 600, fn() => $this->model->listCategoryOptions()) : [];
        } catch (Throwable $e) {
            error_log('product_collection options MongoDB error: ' . $e->getMessage());
        }

        $this->render('product_collection', [
            'collectionType' => $type,
            'collectionResult' => $result,
            'publicFilters' => $filters,
            'brandOptions' => $brands,
            'categoryOptions' => $categories,
            'collectionMessage' => $message,
        ]);
    }

    private function buildRecommendationProfile(string $email, string $source = 'account', bool $includeBehavior = true): ?array {
        $taiKhoanModel = new TaiKhoan($this->pdo);
        $khachHang = $taiKhoanModel->getCustomerForSelectedProfileByEmail($email);
        if (!$khachHang) {
            return null;
        }

        $skinProfile = $taiKhoanModel->getSelectedSkinProfileByEmail($email) ?? [];
        $concerns = $this->parseConcernsFromRaw($khachHang['van_de_da'] ?? null);
        $avoidIngredients = $this->splitProfileValues($khachHang['thanh_phan_tranh'] ?? null);
        $avoidIngredients = array_values(array_filter($avoidIngredients, function (string $item): bool {
            $normalized = mb_strtolower($item, 'UTF-8');
            return $normalized !== 'không có / không quan tâm' && $normalized !== 'khong co';
        }));

        $budget = isset($khachHang['ngan_sach']) && $khachHang['ngan_sach'] !== null
            ? (int)$khachHang['ngan_sach']
            : null;

        // Phase 1.3: Q6 Goal (muc_tieu_cham_soc) -> canonical field goal
        $goal = trim((string)($khachHang['muc_tieu_cham_soc'] ?? ''));

        // Phase 1.4: Q7 + Q8 (tieu_chi_uu_tien) -> preferred_textures & desired_ingredients
        $priorities = $this->parsePrioritiesText($khachHang['tieu_chi_uu_tien'] ?? null);

        // Phase 1.5: Q11 (kinh_nghiem_skincare -> legacy source for preferred_countries)
        $preferredCountries = $this->splitProfileValues($khachHang['kinh_nghiem_skincare'] ?? null);

        // Phase 1.5: Q12 (so_buoc_skincare -> legacy source for preferred_brands)
        $preferredBrands = $this->splitProfileValues($khachHang['so_buoc_skincare'] ?? null);

        $isPrimaryProfile = !empty($skinProfile['is_primary']);
        $recentKeywords = $isPrimaryProfile && $includeBehavior ? $taiKhoanModel->getTuKhoaGanDay($email, 4) : [];
        $orderHistory = $isPrimaryProfile && $includeBehavior ? $taiKhoanModel->getOrderHistory((int)($khachHang['ma_kh'] ?? 0)) : [];
        $recentOrders = [];
        foreach (array_slice($orderHistory, 0, 3) as $order) {
            $productNames = [];
            foreach (array_slice($order['items'] ?? [], 0, 3) as $item) {
                $name = trim((string)($item['ten_san_pham'] ?? ''));
                if ($name !== '') {
                    $productNames[] = $name;
                }
            }

            $recentOrders[] = [
                'order_id' => (int)($order['ma_hoa_don'] ?? 0),
                'status' => trim((string)($order['trang_thai'] ?? '')),
                'items' => $productNames,
            ];
        }

        $updatedAtIso = isset($khachHang['updated_at']) && is_object($khachHang['updated_at']) && method_exists($khachHang['updated_at'], 'toDateTime')
            ? $khachHang['updated_at']->toDateTime()->format('c')
            : null;
        $createdAtIso = isset($khachHang['created_at']) && is_object($khachHang['created_at']) && method_exists($khachHang['created_at'], 'toDateTime')
            ? $khachHang['created_at']->toDateTime()->format('c')
            : null;

        return [
            'customer_id' => (int)($khachHang['ma_kh'] ?? 0),
            'email' => $email,
            'display_name' => trim((string)($khachHang['ho_ten'] ?? 'bạn')),
            'profile_id' => (string)($skinProfile['profile_id'] ?? 'self-' . (string)($khachHang['ma_kh'] ?? '')),
            'profile_name' => trim((string)($skinProfile['display_name'] ?? 'Hồ sơ của tôi')) ?: 'Hồ sơ của tôi',
            'profile_type' => (string)($skinProfile['profile_type'] ?? 'self'),
            'gioi_tinh' => trim((string)($khachHang['gioi_tinh'] ?? '')),
            'nam_sinh' => trim((string)($khachHang['nam_sinh'] ?? '')),
            'skin_type' => trim((string)($skinProfile['loai_da'] ?? '')),
            'concerns' => $concerns,
            'goal' => $goal,
            'muc_tieu_cham_soc' => $goal,
            'preferred_textures' => $priorities['preferred_textures'],
            'desired_ingredients' => $priorities['desired_ingredients'],
            'preferred_countries' => $preferredCountries, // Legacy field source: kinh_nghiem_skincare
            'preferred_brands' => $preferredBrands,       // Legacy field source: so_buoc_skincare
            'profile_source' => $source,                  // Phase 9: "account" | "temporary"
            'avoid_ingredients' => $avoidIngredients,
            'budget' => $budget,
            'budget_label' => $budget !== null && $budget > 0
                ? number_format($budget, 0, ',', '.') . ' VND'
                : 'Không xác định',
            'sensitivity' => trim((string)($khachHang['muc_do_nhay_cam'] ?? '')),
            'recent_keywords' => array_values(array_filter(array_map('strval', $recentKeywords))),
            'recent_orders' => $recentOrders,
            'updated_at' => $updatedAtIso,
            'created_at' => $createdAtIso,
        ];
    }

    private function parseConcernsFromRaw(?string $raw): array {
        $text = trim((string)($raw ?? ''));
        if ($text === '') {
            return [];
        }
        // Phase 1.1: Protect "Da khô căng, bong tróc" so explosion by comma doesn't split it into two concerns
        $textProtected = preg_replace('/Da khô căng,\s*bong tróc/iu', 'Da khô căng bong tróc', $text);
        $parts = preg_split('/\s*[,|]\s*/u', $textProtected) ?: [];
        $values = [];
        foreach ($parts as $part) {
            $v = trim((string)$part);
            if ($v === 'Da khô căng bong tróc') {
                $v = 'Da khô căng, bong tróc';
            }
            if ($v !== '' && stripos($v, 'loaida:') !== 0) {
                $values[] = $v;
            }
        }
        return array_values(array_unique($values));
    }

    private function parsePrioritiesText(?string $raw): array {
        $textures = [];
        $ingredients = [];
        if ($raw === null || trim($raw) === '') {
            return ['preferred_textures' => [], 'desired_ingredients' => []];
        }
        $sections = explode('|', $raw);
        foreach ($sections as $section) {
            $section = trim($section);
            if (mb_stripos($section, 'Kết cấu:') === 0) {
                $valStr = trim(mb_substr($section, mb_strlen('Kết cấu:')));
                $textures = array_values(array_filter(array_map('trim', explode(',', $valStr))));
            } elseif (mb_stripos($section, 'Hoạt chất:') === 0) {
                $valStr = trim(mb_substr($section, mb_strlen('Hoạt chất:')));
                $ingredients = array_values(array_filter(array_map('trim', explode(',', $valStr))));
            }
        }
        return [
            'preferred_textures' => $textures,
            'desired_ingredients' => $ingredients,
        ];
    }

    private function hasCompletedSurvey(?array $profile): bool {
        if (!$profile) {
            return false;
        }

        return ($profile['gioi_tinh'] ?? '') !== ''
            && ($profile['nam_sinh'] ?? '') !== ''
            && (
                ($profile['skin_type'] ?? '') !== ''
                || !empty($profile['concerns'])
                || !empty($profile['budget'])
            );
    }

    /**
     * Retrieve valid purchased products for a customer with accepted statuses and timestamps
     * Normalized valid statuses: completed, shipping, confirmed
     */
    private function getValidPurchasedProductsForCustomer(int $customerId): array {
        if ($customerId <= 0) return [];
        try {
            global $db;
            if (!$db) return [];

            require_once dirname(__DIR__) . '/services/ContentBasedRecommender.php';
            $accepted = ContentBasedRecommender::VALID_PURCHASE_STATUSES;

            $orders = iterator_to_array($db->hoa_don->find([
                'ma_kh' => $customerId,
                'trang_thai' => ['$in' => $accepted]
            ], [
                'projection' => ['ma_hoa_don' => 1, 'ngay_dat' => 1, 'trang_thai' => 1],
                'sort' => ['ngay_dat' => -1]
            ]));

            if (empty($orders)) return [];

            $orderDateMap = [];
            $orderIds = [];
            foreach ($orders as $ord) {
                $hid = (int)($ord['ma_hoa_don'] ?? 0);
                if ($hid > 0) {
                    $orderIds[] = $hid;
                    $orderDateMap[$hid] = $ord['ngay_dat'] ?? null;
                }
            }

            if (empty($orderIds)) return [];

            $details = iterator_to_array($db->chi_tiet_hoa_don->find([
                'ma_hoa_don' => ['$in' => $orderIds]
            ], [
                'projection' => ['ma_hoa_don' => 1, 'ma_san_pham' => 1, 'so_luong' => 1]
            ]));

            $purchasedItems = [];
            foreach ($details as $dt) {
                $pid = (string)($dt['ma_san_pham'] ?? '');
                $hid = (int)($dt['ma_hoa_don'] ?? 0);
                if ($pid !== '') {
                    $purchasedItems[] = [
                        'ma_san_pham' => $pid,
                        'so_luong' => max(1, (int)($dt['so_luong'] ?? 1)),
                        'ngay_dat' => $orderDateMap[$hid] ?? null,
                    ];
                }
            }
            return $purchasedItems;
        } catch (Throwable $e) {
            error_log('getValidPurchasedProducts error: ' . $e->getMessage());
            return [];
        }
    }

    private function hasValidSkinProfile(?array $profile): bool {
        if (!$profile) {
            return false;
        }

        $skinType = trim((string)($profile['skin_type'] ?? $profile['loai_da'] ?? ''));
        $concerns = $profile['concerns'] ?? $profile['van_de_da'] ?? $profile['skin_issues'] ?? [];
        $goal = trim((string)($profile['muc_tieu_cham_soc_da'] ?? $profile['goal'] ?? ''));
        $budget = $profile['budget'] ?? $profile['ngan_sach'] ?? null;

        return $skinType !== ''
            || (is_array($concerns) ? !empty(array_filter($concerns)) : trim((string)$concerns) !== '')
            || ((int)$budget > 0)
            || $goal !== '';
    }

    private function splitProfileValues(?string $raw): array {
        $text = trim((string)($raw ?? ''));
        if ($text === '') {
            return [];
        }

        $parts = preg_split('/\s*[,|]\s*/u', $text) ?: [];
        $values = [];
        foreach ($parts as $part) {
            $value = trim((string)$part);
            if ($value !== '' && stripos($value, 'loaida:') !== 0) {
                $values[] = $value;
            }
        }

        return array_values(array_unique($values));
    }

    private function buildCheckoutPreview(array $checkoutItems): array {
        $items = [];
        $subtotal = 0;
        $stockErrors = [];

        foreach ($checkoutItems as $productId => $qty) {
            $product = $this->model->findById((string)$productId);
            if (!$product) {
                continue;
            }

            $qty = max(1, (int)$qty);
            $stock = method_exists($this->model, 'getProductStock') ? $this->model->getProductStock($product) : null;
            $available = method_exists($this->model, 'isProductAvailable') ? $this->model->isProductAvailable($product) : true;
            if (!$available || ($stock !== null && $qty > $stock)) {
                $stockErrors[] = 'Sản phẩm ' . (string)($product['ten_san_pham'] ?? ('#' . $productId)) . ' chỉ còn ' . (int)($stock ?? 0) . ' sản phẩm trong kho.';
                continue;
            }
            require_once __DIR__ . '/../models/FlashSaleCampaign.php';
            $campaignModel = new FlashSaleCampaign($this->pdo);
            $pricing = $campaignModel->resolveEffectivePrice((string)$productId, null, $product);
            require_once __DIR__ . '/../services/LiveOffer.php';
            $pricing = LiveOffer::cartPricing($this->pdo, (string)$productId, $qty, $pricing, $this->mascotLiveOwner());
            $unitPrice = (int)$pricing['effective_price'];

            $lineTotal = $unitPrice * $qty;
            $subtotal += $lineTotal;

            $items[] = [
                'id' => (string)$productId,
                'product' => $product,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'pricing' => $pricing,
            ];
        }

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'stock_errors' => $stockErrors,
        ];
    }

    private function getAppliedVoucher(int $subtotal, bool $flashWhenInvalid = false): ?array {
        $voucherCode = trim((string)(($_SESSION['checkout_voucher']['code'] ?? '')));
        if ($voucherCode === '') {
            return null;
        }

        $result = $this->validateWebVoucher($voucherCode, $subtotal);
        if (empty($result['ok'])) {
            unset($_SESSION['checkout_voucher']);
            if ($flashWhenInvalid && !empty($result['message'])) {
                set_flash('error', (string)$result['message']);
            }
            return null;
        }

        $_SESSION['checkout_voucher'] = [
            'code' => (string)($result['voucher']['ma_code'] ?? $voucherCode),
        ];

        return $result;
    }

    private function validateWebVoucher(string $code, int $subtotal): array {
        require_once __DIR__ . '/../services/TierVoucher.php';
        if (TierVoucher::isCode($code)) {
            $customer = current_role() === 'khach_hang' ? $this->getCurrentCheckoutCustomer() : null;
            return (new TierVoucher($this->pdo))->validate($code, $subtotal, (int)($customer['ma_kh'] ?? 0));
        }
        return $this->voucherModel->validateForCheckout($code, $subtotal);
    }

    private function getCurrentCheckoutCustomer(): ?array {
        $user = current_user() ?? [];
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '') {
            return null;
        }

        $tkModel = new TaiKhoan($this->pdo);
        return $tkModel->getKhachHangByEmail($email);
    }

    private function getAppliedPointsRedemption(int $discountableSubtotal, ?array $customer = null, bool $flashWhenInvalid = false): array {
        $customer = $customer ?? $this->getCurrentCheckoutCustomer();
        $availablePoints = max(0, (int)($customer['diemtl'] ?? 0));
        $requestedPoints = max(0, (int)($_SESSION['checkout_points']['points'] ?? 0));
        $maxPointsByAmount = (int)floor(max(0, $discountableSubtotal) / self::POINT_VALUE_VND);
        $usablePoints = min($requestedPoints, $availablePoints, $maxPointsByAmount);

        if ($requestedPoints > 0 && $usablePoints <= 0) {
            unset($_SESSION['checkout_points']);
            if ($flashWhenInvalid) {
                set_flash('error', 'Điểm tích lũy không còn đủ để áp dụng cho đơn hàng hiện tại.');
            }
        } elseif ($requestedPoints > 0 && $usablePoints !== $requestedPoints) {
            $_SESSION['checkout_points'] = ['points' => $usablePoints];
            if ($flashWhenInvalid) {
                set_flash('error', 'Điểm áp dụng đã được điều chỉnh theo số dư hiện có hoặc giá trị đơn hàng.');
            }
        }

        return [
            'available_points' => $availablePoints,
            'points' => max(0, $usablePoints),
            'discount' => max(0, $usablePoints * self::POINT_VALUE_VND),
            'point_value_vnd' => self::POINT_VALUE_VND,
        ];
    }

    private function isQrTransferEnabled(): bool {
        return trim((string)(defined('BANK_TRANSFER_BANK_ID') ? BANK_TRANSFER_BANK_ID : '')) !== ''
            && trim((string)(defined('BANK_TRANSFER_ACCOUNT_NO') ? BANK_TRANSFER_ACCOUNT_NO : '')) !== ''
            && trim((string)(defined('BANK_TRANSFER_ACCOUNT_NAME') ? BANK_TRANSFER_ACCOUNT_NAME : '')) !== '';
    }

    private function getQrTransferConfig(): array {
        return [
            'enabled' => $this->isQrTransferEnabled(),
            'bank_id' => trim((string)(defined('BANK_TRANSFER_BANK_ID') ? BANK_TRANSFER_BANK_ID : '')),
            'bank_name' => trim((string)(defined('BANK_TRANSFER_BANK_NAME') ? BANK_TRANSFER_BANK_NAME : '')),
            'account_no' => trim((string)(defined('BANK_TRANSFER_ACCOUNT_NO') ? BANK_TRANSFER_ACCOUNT_NO : '')),
            'account_name' => trim((string)(defined('BANK_TRANSFER_ACCOUNT_NAME') ? BANK_TRANSFER_ACCOUNT_NAME : '')),
            'template' => trim((string)(defined('BANK_TRANSFER_QR_TEMPLATE') ? BANK_TRANSFER_QR_TEMPLATE : 'compact2')) ?: 'compact2',
        ];
    }

    private function getSupportedBankOptions(int $amount, string $content): array {
        $config = $this->getQrTransferConfig();
        $accountNo = $config['account_no'] !== '' ? $config['account_no'] : '0824719703';
        $accountName = $config['account_name'] !== '' ? $config['account_name'] : 'LAM NGUYEN MY NGOC';
        $template = $config['template'] !== '' ? $config['template'] : 'compact2';

        $buildUrl = function(string $bankCode) use ($accountNo, $accountName, $template, $amount, $content): string {
            $base = 'https://img.vietqr.io/image/'
                . rawurlencode($bankCode)
                . '-'
                . rawurlencode($accountNo)
                . '-'
                . rawurlencode($template)
                . '.png';
            $query = http_build_query([
                'amount' => max(0, $amount),
                'addInfo' => $content,
                'accountName' => $accountName,
            ]);
            return $base . '?' . $query;
        };

        return [
            [
                'id' => 'MB',
                'bin' => '970422',
                'name' => 'MB Bank (NHTMCP Quân Đội)',
                'short_name' => 'MB Bank',
                'account_no' => $accountNo,
                'account_name' => $accountName,
                'badge' => 'MB',
                'color' => '#001A9E',
                'app_scheme' => 'mbmobile://',
                'qr_url' => $buildUrl('970422'),
                'is_momo' => false,
            ],
            [
                'id' => 'VCB',
                'bin' => '970436',
                'name' => 'Vietcombank (Ngoại Thương)',
                'short_name' => 'Vietcombank',
                'account_no' => $accountNo,
                'account_name' => $accountName,
                'badge' => 'VCB',
                'color' => '#005C29',
                'app_scheme' => 'vietcombank://',
                'qr_url' => $buildUrl('970436'),
                'is_momo' => false,
            ],
            [
                'id' => 'TCB',
                'bin' => '970407',
                'name' => 'Techcombank (Kỹ Thương)',
                'short_name' => 'Techcombank',
                'account_no' => $accountNo,
                'account_name' => $accountName,
                'badge' => 'TCB',
                'color' => '#E20613',
                'app_scheme' => 'tcb://',
                'qr_url' => $buildUrl('970407'),
                'is_momo' => false,
            ],
            [
                'id' => 'CTG',
                'bin' => '970415',
                'name' => 'VietinBank (Công Thương)',
                'short_name' => 'VietinBank',
                'account_no' => $accountNo,
                'account_name' => $accountName,
                'badge' => 'CTG',
                'color' => '#004899',
                'app_scheme' => 'vietinbankipays://',
                'qr_url' => $buildUrl('970415'),
                'is_momo' => false,
            ],
            [
                'id' => 'BIDV',
                'bin' => '970418',
                'name' => 'BIDV (Đầu tư & Phát triển)',
                'short_name' => 'BIDV',
                'account_no' => $accountNo,
                'account_name' => $accountName,
                'badge' => 'BIDV',
                'color' => '#006758',
                'app_scheme' => 'bidvsmartbanking://',
                'qr_url' => $buildUrl('970418'),
                'is_momo' => false,
            ],
            [
                'id' => 'VBA',
                'bin' => '970405',
                'name' => 'Agribank (Nông nghiệp)',
                'short_name' => 'Agribank',
                'account_no' => $accountNo,
                'account_name' => $accountName,
                'badge' => 'VBA',
                'color' => '#8C001A',
                'app_scheme' => 'agribankemobile://',
                'qr_url' => $buildUrl('970405'),
                'is_momo' => false,
            ],
            [
                'id' => 'VPB',
                'bin' => '970432',
                'name' => 'VPBank (Việt Nam Thịnh Vượng)',
                'short_name' => 'VPBank',
                'account_no' => $accountNo,
                'account_name' => $accountName,
                'badge' => 'VPB',
                'color' => '#00B74F',
                'app_scheme' => 'vpbankneo://',
                'qr_url' => $buildUrl('970432'),
                'is_momo' => false,
            ],
            [
                'id' => 'TPB',
                'bin' => '970423',
                'name' => 'TPBank (Tiên Phong)',
                'short_name' => 'TPBank',
                'account_no' => $accountNo,
                'account_name' => $accountName,
                'badge' => 'TPB',
                'color' => '#5A2D81',
                'app_scheme' => 'tpbankmobile://',
                'qr_url' => $buildUrl('970423'),
                'is_momo' => false,
            ],
            [
                'id' => 'ACB',
                'bin' => '970416',
                'name' => 'ACB (Á Châu)',
                'short_name' => 'ACB',
                'account_no' => $accountNo,
                'account_name' => $accountName,
                'badge' => 'ACB',
                'color' => '#0054A6',
                'app_scheme' => 'acbone://',
                'qr_url' => $buildUrl('970416'),
                'is_momo' => false,
            ],
            [
                'id' => 'MOMO',
                'bin' => '970454',
                'name' => 'Ví Điện Tử MoMo',
                'short_name' => 'Ví MoMo',
                'account_no' => $accountNo,
                'account_name' => $accountName,
                'badge' => 'MoMo',
                'color' => '#A50064',
                'app_scheme' => 'momo://',
                'qr_url' => $buildUrl('MOMO'),
                'is_momo' => true,
            ],
        ];
    }

    private function buildVietQrUrl(int $amount, string $content): string {
        $config = $this->getQrTransferConfig();
        if (empty($config['enabled'])) {
            return '';
        }

        $base = 'https://img.vietqr.io/image/'
            . rawurlencode((string)$config['bank_id'])
            . '-'
            . rawurlencode((string)$config['account_no'])
            . '-'
            . rawurlencode((string)$config['template'])
            . '.png';

        $query = http_build_query([
            'amount' => max(0, $amount),
            'addInfo' => $content,
            'accountName' => (string)$config['account_name'],
        ]);

        return $base . '?' . $query;
    }

    private function getPaymentMethodLabel(string $method): string {
        $method = strtolower(trim($method));
        if ($method === 'bank_transfer_qr') {
            return 'Chuyển khoản qua QR';
        }
        if ($method === 'vnpay') {
            return 'Thanh toán online qua VNPAY';
        }

        return 'Thanh toán khi nhận hàng (COD)';
    }

    private function getSelectedCheckoutPaymentMethod(): string {
        $method = strtolower(trim((string)($_SESSION['checkout_payment_method'] ?? 'cod')));
        $allowed = ['cod', 'vnpay'];
        if ($this->isQrTransferEnabled()) {
            $allowed[] = 'bank_transfer_qr';
        }

        return in_array($method, $allowed, true) ? $method : 'cod';
    }

    private function storeCheckoutPaymentMethodFromRequest(): void {
        $method = strtolower(trim((string)($_POST['hinh_thuc_thanh_toan'] ?? '')));
        if ($method === 'bank_transfer_qr' && $this->isQrTransferEnabled()) {
            $_SESSION['checkout_payment_method'] = 'bank_transfer_qr';
            return;
        }
        if ($method === 'vnpay') {
            $_SESSION['checkout_payment_method'] = 'vnpay';
            return;
        }

        $_SESSION['checkout_payment_method'] = 'cod';
    }


    private function getDefaultCheckoutReceiver(?array $customer = null, array $user = []): array {
        $customer = $customer ?? $this->getCurrentCheckoutCustomer() ?? [];

        foreach ((array)($customer['shipping_addresses'] ?? []) as $rawAddress) {
            $address = is_array($rawAddress) ? $rawAddress : (array)$rawAddress;
            if (empty($address['is_default'])) continue;
            $parts = array_values(array_filter([
                trim((string)($address['street'] ?? '')),
                trim((string)($address['ward'] ?? '')),
                trim((string)($address['province'] ?? '')),
            ], static fn(string $part): bool => $part !== ''));
            $receiver = [
                'ten_nguoi_nhan' => trim((string)($address['receiver_name'] ?? '')),
                'sdt_nguoi_nhan' => trim((string)($address['phone'] ?? '')),
                'dia_chi_giao_hang' => implode(', ', $parts),
            ];
            if ($this->hasCompleteCheckoutReceiver($receiver)) return $receiver;
        }

        return [
            'ten_nguoi_nhan' => trim((string)($customer['ho_ten'] ?? ($user['ho_ten'] ?? ''))),
            'sdt_nguoi_nhan' => trim((string)($customer['so_dien_thoai'] ?? '')),
            'dia_chi_giao_hang' => trim((string)($customer['dia_chi'] ?? '')),
        ];
    }

    private function hasCompleteCheckoutReceiver(array $receiver): bool {
        return trim((string)($receiver['ten_nguoi_nhan'] ?? '')) !== ''
            && trim((string)($receiver['sdt_nguoi_nhan'] ?? '')) !== ''
            && trim((string)($receiver['dia_chi_giao_hang'] ?? '')) !== '';
    }

    private function extractCheckoutNewReceiverFromRequest(array $defaultReceiver = []): array {
        return [
            'ten_nguoi_nhan' => trim((string)($_POST['ten_nguoi_nhan'] ?? ($defaultReceiver['ten_nguoi_nhan'] ?? ''))),
            'sdt_nguoi_nhan' => trim((string)($_POST['sdt_nguoi_nhan'] ?? ($defaultReceiver['sdt_nguoi_nhan'] ?? ''))),
            'dia_chi_chi_tiet' => trim((string)($_POST['dia_chi_chi_tiet'] ?? '')),
            'phuong_xa' => trim((string)($_POST['phuong_xa'] ?? '')),
            'quan_huyen' => trim((string)($_POST['quan_huyen'] ?? '')),
            'tinh_thanh' => trim((string)($_POST['tinh_thanh'] ?? '')),
            'ghi_chu_giao_hang' => trim((string)($_POST['ghi_chu_giao_hang'] ?? '')),
            'save_as_default' => !empty($_POST['save_as_default']) ? '1' : '0',
        ];
    }

    private function buildDetailedShippingAddress(array $receiver): string {
        $parts = array_values(array_filter([
            trim((string)($receiver['dia_chi_chi_tiet'] ?? '')),
            trim((string)($receiver['phuong_xa'] ?? '')),
            trim((string)($receiver['quan_huyen'] ?? '')),
            trim((string)($receiver['tinh_thanh'] ?? '')),
        ], static fn(string $part): bool => $part !== ''));

        $address = implode(', ', $parts);
        $note = trim((string)($receiver['ghi_chu_giao_hang'] ?? ''));
        if ($address !== '' && $note !== '') {
            $address .= ' | Ghi chú: ' . $note;
        }

        return $address;
    }

    private function getCheckoutAddressChoice(bool $hasDefaultReceiver): string {
        $choice = strtolower(trim((string)($_SESSION['checkout_address_choice'] ?? '')));
        if (!in_array($choice, ['default', 'new'], true)) {
            $choice = $hasDefaultReceiver ? 'default' : 'new';
        }

        if ($choice === 'default' && !$hasDefaultReceiver) {
            return 'new';
        }

        return $choice;
    }

    private function storeCheckoutReceiverFromRequest(array $defaultReceiver): void {
        $hasDefaultReceiver = $this->hasCompleteCheckoutReceiver($defaultReceiver);
        $choice = strtolower(trim((string)($_POST['address_choice'] ?? ($hasDefaultReceiver ? 'default' : 'new'))));
        if (!in_array($choice, ['default', 'new'], true)) {
            $choice = $hasDefaultReceiver ? 'default' : 'new';
        }
        if ($choice === 'default' && !$hasDefaultReceiver) {
            $choice = 'new';
        }

        $_SESSION['checkout_address_choice'] = $choice;
        $_SESSION['checkout_new_receiver'] = $this->extractCheckoutNewReceiverFromRequest($defaultReceiver);
    }

    private function getCheckoutAddressState(array $defaultReceiver): array {
        $hasDefaultReceiver = $this->hasCompleteCheckoutReceiver($defaultReceiver);
        $storedNewReceiver = is_array($_SESSION['checkout_new_receiver'] ?? null)
            ? $_SESSION['checkout_new_receiver']
            : [];

        $newReceiver = array_merge([
            'ten_nguoi_nhan' => (string)($defaultReceiver['ten_nguoi_nhan'] ?? ''),
            'sdt_nguoi_nhan' => (string)($defaultReceiver['sdt_nguoi_nhan'] ?? ''),
            'dia_chi_chi_tiet' => '',
            'phuong_xa' => '',
            'quan_huyen' => '',
            'tinh_thanh' => '',
            'ghi_chu_giao_hang' => '',
            'save_as_default' => '0',
        ], $storedNewReceiver);
        $newReceiver['save_as_default'] = !empty($newReceiver['save_as_default']) ? '1' : '0';

        $choice = $this->getCheckoutAddressChoice($hasDefaultReceiver);
        $newAddress = $this->buildDetailedShippingAddress($newReceiver);
        $selectedReceiver = $choice === 'default' && $hasDefaultReceiver
            ? $defaultReceiver
            : [
                'ten_nguoi_nhan' => trim((string)($newReceiver['ten_nguoi_nhan'] ?? '')),
                'sdt_nguoi_nhan' => trim((string)($newReceiver['sdt_nguoi_nhan'] ?? '')),
                'dia_chi_giao_hang' => $newAddress,
            ];

        return [
            'address_choice' => $choice,
            'has_default_receiver' => $hasDefaultReceiver,
            'default_receiver' => $defaultReceiver,
            'new_receiver' => array_merge($newReceiver, ['dia_chi_giao_hang' => $newAddress]),
            'selected_receiver' => $selectedReceiver,
        ];
    }

    private function resolveCheckoutReceiverFromRequest(array $defaultReceiver): array {
        $hasDefaultReceiver = $this->hasCompleteCheckoutReceiver($defaultReceiver);
        $choice = strtolower(trim((string)($_POST['address_choice'] ?? ($hasDefaultReceiver ? 'default' : 'new'))));
        if (!in_array($choice, ['default', 'new'], true)) {
            $choice = $hasDefaultReceiver ? 'default' : 'new';
        }

        if ($choice === 'default') {
            if (!$hasDefaultReceiver) {
                return [
                    'ok' => false,
                    'message' => 'Địa chỉ mặc định chưa đủ thông tin. Vui lòng chọn địa chỉ mới để tiếp tục.',
                ];
            }

            return [
                'ok' => true,
                'choice' => 'default',
                'receiver' => $defaultReceiver,
                'new_receiver' => $this->extractCheckoutNewReceiverFromRequest($defaultReceiver),
            ];
        }

        $newReceiver = $this->extractCheckoutNewReceiverFromRequest($defaultReceiver);
        $address = $this->buildDetailedShippingAddress($newReceiver);
        if (
            trim((string)($newReceiver['ten_nguoi_nhan'] ?? '')) === ''
            || trim((string)($newReceiver['sdt_nguoi_nhan'] ?? '')) === ''
        ) {
            return [
                'ok' => false,
                'message' => 'Vui lòng điền đầy đủ thông tin nhận hàng.',
            ];
        }
        if (
            trim((string)($newReceiver['dia_chi_chi_tiet'] ?? '')) === ''
            || trim((string)($newReceiver['phuong_xa'] ?? '')) === ''
            || trim((string)($newReceiver['quan_huyen'] ?? '')) === ''
            || trim((string)($newReceiver['tinh_thanh'] ?? '')) === ''
        ) {
            return [
                'ok' => false,
                'message' => 'Vui lòng điền đầy đủ địa chỉ mới, bao gồm số nhà, phường xã, quận huyện và tỉnh thành.',
            ];
        }

        return [
            'ok' => true,
            'choice' => 'new',
            'receiver' => [
                'ten_nguoi_nhan' => trim((string)($newReceiver['ten_nguoi_nhan'] ?? '')),
                'sdt_nguoi_nhan' => trim((string)($newReceiver['sdt_nguoi_nhan'] ?? '')),
                'dia_chi_giao_hang' => $address,
            ],
            'new_receiver' => array_merge($newReceiver, ['dia_chi_giao_hang' => $address]),
        ];
    }

    private function jsonResponse(array $payload, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        if (!array_key_exists('success', $payload)) {
            $payload['success'] = !empty($payload['ok']);
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function getWebhookSecret(): string {
        return trim((string)(defined('BANK_TRANSFER_WEBHOOK_SECRET') ? BANK_TRANSFER_WEBHOOK_SECRET : ''));
    }

    private function isSePayPollingEnabled(): bool {
        return (defined('SEPAY_POLLING_ENABLED') ? (bool)SEPAY_POLLING_ENABLED : false)
            && trim((string)(defined('SEPAY_API_TOKEN') ? SEPAY_API_TOKEN : '')) !== ''
            && trim((string)(defined('SEPAY_ACCOUNT_NUMBER') ? SEPAY_ACCOUNT_NUMBER : '')) !== '';
    }

    private function getSePayApiToken(): string {
        return trim((string)(defined('SEPAY_API_TOKEN') ? SEPAY_API_TOKEN : ''));
    }

    private function getSePayAuthorizationHeaders(): array {
        $token = $this->getSePayApiToken();
        if ($token === '') {
            return [];
        }

        return [
            'Authorization: Apikey ' . $token,
            'Authorization: Bearer ' . $token,
        ];
    }

    private function getSePayAccountNumber(): string {
        return trim((string)(defined('SEPAY_ACCOUNT_NUMBER') ? SEPAY_ACCOUNT_NUMBER : ''));
    }

    private function getAiRecommendationEndpoint(): string {
        $configured = defined('AI_RECOMMENDATION_ENDPOINT') ? (string)AI_RECOMMENDATION_ENDPOINT : '';
        if (trim($configured) !== '') {
            return trim($configured);
        }

        $envValue = getenv('AI_RECOMMENDATION_ENDPOINT');
        if ($envValue !== false && trim((string)$envValue) !== '') {
            return trim((string)$envValue);
        }

        return 'http://127.0.0.1:5000/api/recommend/explain';
    }

    private function getAiRecommendationTimeout(): int {
        $configured = defined('AI_RECOMMENDATION_TIMEOUT') ? (int)AI_RECOMMENDATION_TIMEOUT : 0;
        if ($configured > 0) {
            return $configured;
        }

        $envValue = getenv('AI_RECOMMENDATION_TIMEOUT');
        if ($envValue !== false && ctype_digit((string)$envValue)) {
            return max(3, (int)$envValue);
        }

        return 20;
    }

    private function getAiHybridRecommendationEndpoint(): string {
        $configured = defined('AI_HYBRID_RECOMMENDATION_ENDPOINT') ? (string)AI_HYBRID_RECOMMENDATION_ENDPOINT : '';
        if (trim($configured) !== '') {
            return trim($configured);
        }

        $envValue = getenv('AI_HYBRID_RECOMMENDATION_ENDPOINT');
        if ($envValue !== false && trim((string)$envValue) !== '') {
            return trim((string)$envValue);
        }

        return 'http://127.0.0.1:5000/api/recommend/hybrid';
    }

    private function getAiHybridRecommendationTimeout(): int {
        $configured = defined('AI_HYBRID_RECOMMENDATION_TIMEOUT') ? (int)AI_HYBRID_RECOMMENDATION_TIMEOUT : 0;
        if ($configured > 0) {
            return $configured;
        }

        $envValue = getenv('AI_HYBRID_RECOMMENDATION_TIMEOUT');
        if ($envValue !== false && ctype_digit((string)$envValue)) {
            return max(5, (int)$envValue);
        }

        return 25;
    }

    private function getLlamaIndexRecommendationEndpoint(): string {
        $configured = defined('AI_LLAMA_INDEX_RECOMMENDATION_ENDPOINT') ? (string)AI_LLAMA_INDEX_RECOMMENDATION_ENDPOINT : '';
        if (trim($configured) !== '') {
            return trim($configured);
        }

        $envValue = getenv('AI_LLAMA_INDEX_RECOMMENDATION_ENDPOINT');
        if ($envValue !== false && trim((string)$envValue) !== '') {
            return trim((string)$envValue);
        }

        return 'http://127.0.0.1:5002/api/recommend';
    }

    private function getLlamaIndexRecommendationTimeout(): int {
        $configured = defined('AI_LLAMA_INDEX_RECOMMENDATION_TIMEOUT') ? (int)AI_LLAMA_INDEX_RECOMMENDATION_TIMEOUT : 0;
        if ($configured > 0) {
            return $configured;
        }

        $envValue = getenv('AI_LLAMA_INDEX_RECOMMENDATION_TIMEOUT');
        if ($envValue !== false && ctype_digit((string)$envValue)) {
            return max(8, (int)$envValue);
        }

        return 35;
    }

    private function getAiChatEndpoint(): string {
        $configured = defined('AI_CHAT_ENDPOINT') ? (string)AI_CHAT_ENDPOINT : '';
        if (trim($configured) !== '') {
            return trim($configured);
        }

        $envValue = getenv('AI_CHAT_ENDPOINT');
        if ($envValue !== false && trim((string)$envValue) !== '') {
            return trim((string)$envValue);
        }

        return 'http://127.0.0.1:5002/api/chat';
    }

    private function getAiChatTimeout(): int {
        $configured = defined('AI_CHAT_TIMEOUT') ? (int)AI_CHAT_TIMEOUT : 0;
        if ($configured > 0) {
            return $configured;
        }

        $envValue = getenv('AI_CHAT_TIMEOUT');
        if ($envValue !== false && ctype_digit((string)$envValue)) {
            return max(5, (int)$envValue);
        }

        return 60;
    }

    private function normalizeIngredientText(?string $value): string {
        $text = trim((string)($value ?? ''));
        if ($text === '') {
            return '';
        }

        $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        $text = str_replace(['\r', '\n', ';', '|'], ', ', $text);
        return preg_replace('/\s+/u', ' ', $text) ?? $text;
    }

    private function extractIngredientSource(array $product): string {
        $candidates = [
            // Mongo catalog uses these canonical fields. Keep the legacy aliases
            // below for records already normalized by SanPham.
            $product['thanh_phan_full'] ?? null,
            $product['thanh_phan_sach'] ?? null,
            $product['thanh_phan'] ?? null,
            $product['thanh_phan_day_du'] ?? null,
            $product['thanh_phan_chinh'] ?? null,
            $product['thanh_phan_clean'] ?? null,
            $product['mo_ta'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizeIngredientText((string)$candidate);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        return '';
    }

    private function buildAiCartContext(): array {
        $cart = $_SESSION['gio_hang'] ?? [];
        if (!is_array($cart) || empty($cart)) {
            return [];
        }

        $items = [];
        foreach ($cart as $productId => $qty) {
            $product = $this->model->findById((string)$productId);
            if (!$product || !is_array($product)) {
                continue;
            }

            $items[] = [
                'id' => (string)($product['ma_san_pham'] ?? $productId),
                'name' => trim((string)($product['ten_san_pham'] ?? '')),
                'brand' => trim((string)($product['thuong_hieu'] ?? '')),
                'qty' => max(1, (int)$qty),
                'ingredients' => $this->extractIngredientSource($product),
                'price' => (int)($product['gia_ban'] ?? 0),
            ];
        }

        return $items;
    }

    private function detectCartIngredientConflicts(array $cartItems): array {
        $rules = [
            [
                'id' => 'retinol_vitamin_c',
                'left_patterns' => ['retinol', 'retinal', 'tretinoin', 'adapalene'],
                'right_patterns' => ['vitamin c', 'ascorbic acid', 'l-ascorbic acid', 'ethyl ascorbic acid'],
                'warning' => 'Retinol và Vitamin C mạnh có thể làm routine dễ kích ứng nếu dùng cùng buổi.',
                'recommendation' => 'Nên tách sáng và tối, hoặc tăng tần suất từ từ nếu da nhạy cảm.',
            ],
            [
                'id' => 'retinol_aha_bha',
                'left_patterns' => ['retinol', 'retinal', 'tretinoin', 'adapalene'],
                'right_patterns' => ['aha', 'bha', 'salicylic acid', 'glycolic acid', 'lactic acid', 'mandelic acid'],
                'warning' => 'Retinol đi cùng AHA/BHA dễ làm da châm chích, bong tróc hoặc đỏ rát.',
                'recommendation' => 'Nên luân phiên ngày dùng hoặc giảm nồng độ của một trong hai nhóm.',
            ],
            [
                'id' => 'benzoyl_peroxide_retinol',
                'left_patterns' => ['benzoyl peroxide'],
                'right_patterns' => ['retinol', 'retinal', 'tretinoin', 'adapalene'],
                'warning' => 'Benzoyl Peroxide có thể làm routine với retinoid khô và kích ứng hơn.',
                'recommendation' => 'Nên tách buổi hoặc dùng cách ngày để da dễ thích nghi hơn.',
            ],
            [
                'id' => 'aha_bha_vitamin_c',
                'left_patterns' => ['aha', 'bha', 'salicylic acid', 'glycolic acid', 'lactic acid', 'mandelic acid'],
                'right_patterns' => ['vitamin c', 'ascorbic acid', 'l-ascorbic acid'],
                'warning' => 'AHA/BHA và Vitamin C acid mạnh dùng chung có thể làm da nhạy cảm hơn.',
                'recommendation' => 'Nên tách lịch sử dụng nếu bạn mới bắt đầu treatment hoặc da dễ kích ứng.',
            ],
        ];

        $matchesPatternGroup = static function (string $haystack, array $patterns): bool {
            foreach ($patterns as $pattern) {
                if ($pattern !== '' && str_contains($haystack, $pattern)) {
                    return true;
                }
            }
            return false;
        };

        $conflicts = [];
        for ($i = 0, $count = count($cartItems); $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $left = $cartItems[$i];
                $right = $cartItems[$j];
                $leftIngredients = $this->normalizeIngredientText((string)($left['ingredients'] ?? ''));
                $rightIngredients = $this->normalizeIngredientText((string)($right['ingredients'] ?? ''));

                if ($leftIngredients === '' || $rightIngredients === '') {
                    continue;
                }

                foreach ($rules as $rule) {
                    $directMatch = $matchesPatternGroup($leftIngredients, $rule['left_patterns'])
                        && $matchesPatternGroup($rightIngredients, $rule['right_patterns']);
                    $reverseMatch = $matchesPatternGroup($leftIngredients, $rule['right_patterns'])
                        && $matchesPatternGroup($rightIngredients, $rule['left_patterns']);

                    if (!$directMatch && !$reverseMatch) {
                        continue;
                    }

                    $conflicts[] = [
                        'id' => $rule['id'],
                        'product_a' => (string)($left['name'] ?? ''),
                        'product_b' => (string)($right['name'] ?? ''),
                        'warning' => (string)$rule['warning'],
                        'recommendation' => (string)$rule['recommendation'],
                    ];
                }
            }
        }

        $unique = [];
        foreach ($conflicts as $conflict) {
            $key = implode('|', [$conflict['id'], $conflict['product_a'], $conflict['product_b']]);
            $unique[$key] = $conflict;
        }

        return array_values($unique);
    }

    private function normalizeAiProductText(string $text): string {
        $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        return $text;
    }

    private function isExplicitNonFacialAiRequest(string $normalizedMessage): bool {
        return preg_match(
            '/son|môi|moi|trang điểm|trang diem|makeup|phấn|phan|má hồng|ma hong|kem nền|kem nen|cushion|mascara|dưỡng thể|duong the|body|sữa tắm|sua tam|dầu gội|dau goi|dầu xả|dau xa|tóc|toc|khử mùi|khu mui|lăn nách|lan nach/u',
            $normalizedMessage
        ) === 1;
    }

    private function isNonFacialAiProduct(array $product): bool {
        $text = $this->normalizeAiProductText(implode(' ', [
            (string)($product['name'] ?? $product['ten_san_pham'] ?? ''),
            (string)($product['category'] ?? $product['loai_san_pham'] ?? $product['danh_muc'] ?? ''),
        ]));

        return preg_match(
            '/\bson\b|son kem|son thỏi|son thoi|son dưỡng môi|son duong moi|má hồng|ma hong|phấn|phan|trang điểm|trang diem|makeup|che khuyết điểm|che khuyet diem|kem nền|kem nen|cushion|mascara|dưỡng thể|duong the|body|sữa tắm|sua tam|dầu gội|dau goi|dầu xả|dau xa|tóc|toc|khử mùi|khu mui|lăn nách|lan nach|trắng răng|trang rang|kem đánh răng|kem danh rang|nước súc miệng|nuoc suc mieng|nước hoa|nuoc hoa|parfum/u',
            $text
        ) === 1;
    }

    private function isAiProductDiscoveryRequest(string $message): bool {
        $normalized = $this->normalizeAiProductText($message);
        if ($this->isAiProductAdviceQuestion($normalized)) {
            return false;
        }
        $hasProductSignal = preg_match(
            '/sản phẩm|san pham|sản phảm|chai|lọ|lo|serum|toner|kem dưỡng|kem duong|sữa rửa mặt|sua rua mat|tẩy trang|tay trang|chống nắng|chong nang/u',
            $normalized
        ) === 1;
        $hasRecommendationSignal = preg_match(
            '/gợi ý|gợi|goi y|tìm|tim|kiếm|kiem|mua|nên mua|nen mua|đề xuất|de xuat|cho tôi|cho toi|cho tui|cho mình|cho minh|cho em|phù hợp|phu hop/u',
            $normalized
        ) === 1;
        return $hasProductSignal && $hasRecommendationSignal;
    }

    private function isAiRoutineRequest(string $message): bool {
        $normalized = $this->normalizeAiProductText($message);
        return preg_match(
            '/routine|rountine|chu trình|chu trinh|quy trình|quy trinh|skincare|dưỡng da|duong da|các bước|cac buoc|sáng tối|sang toi|buổi sáng|buoi sang|buổi tối|buoi toi|combo dưỡng|combo duong|bộ dưỡng|bo duong/u',
            $normalized
        ) === 1;
    }

    private function detectAiRequestedProductCategory(string $message): string {
        $normalized = $this->normalizeAiProductText($message);
        $categories = [
            'cleanser' => '/sữa rửa mặt|sua rua mat|rửa mặt|rua mat|cleanser|face wash|foaming wash/u',
            'remover' => '/tẩy trang|tay trang|micellar|cleansing water|cleansing oil|cleansing balm/u',
            'toner' => '/toner|nước cân bằng|nuoc can bang|nước hoa hồng|nuoc hoa hong/u',
            'sunscreen' => '/kem chống nắng|kem chong nang|chống nắng|chong nang|sunscreen|sunblock|kcn/u',
            'moisturizer' => '/kem dưỡng|kem duong|dưỡng ẩm|duong am|moisturizer|face cream|gel dưỡng|gel duong/u',
            'serum' => '/serum|tinh chất|tinh chat|essence|ampoule/u',
            'spot_treatment' => '/trị mụn|tri mun|chấm mụn|cham mun|kem mụn|kem mun|spot treatment/u',
        ];

        foreach ($categories as $category => $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return $category;
            }
        }

        return '';
    }

    private function aiProductMatchesRequestedCategory(array $product, string $category): bool {
        if ($category === '') {
            return true;
        }

        $name = $this->normalizeAiProductText((string)($product['name'] ?? $product['ten_san_pham'] ?? ''));
        $productCategory = $this->normalizeAiProductText((string)(
            $product['category'] ?? $product['loai_san_pham'] ?? $product['danh_muc_day_du'] ?? $product['danh_muc'] ?? ''
        ));
        $text = trim($name . ' ' . $productCategory);

        if ($this->isNonFacialAiProduct($product)) {
            return false;
        }

        $patterns = [
            'cleanser' => '/sữa rửa mặt|sua rua mat|rửa mặt|rua mat|cleanser|face wash|foaming wash|cleansing foam/u',
            'remover' => '/tẩy trang|tay trang|micellar|cleansing water|cleansing oil|cleansing balm/u',
            'toner' => '/toner|nước cân bằng|nuoc can bang|nước hoa hồng|nuoc hoa hong/u',
            'sunscreen' => '/chống nắng|chong nang|sunscreen|sunblock|spf/u',
            'moisturizer' => '/kem dưỡng|kem duong|dưỡng ẩm|duong am|moisturizer|face cream|gel dưỡng|gel duong|emulsion/u',
            'serum' => '/serum|tinh chất|tinh chat|essence|ampoule/u',
            'spot_treatment' => '/trị mụn|tri mun|chấm mụn|cham mun|kem mụn|kem mun|spot treatment/u',
        ];

        if (!isset($patterns[$category])) {
            return false;
        }

        // `loai_san_pham` is the catalog's leaf category. When it exists,
        // trust it over words in a combo title (for example a sunscreen serum
        // or a skincare set whose name contains several product types).
        if ($productCategory !== '' && preg_match($patterns[$category], $productCategory) !== 1) {
            return false;
        }
        if ($productCategory === '' && preg_match($patterns[$category], $name) !== 1) {
            return false;
        }

        // Không lấy serum chống nắng làm serum điều trị, hay combo nhiều bước
        // làm sản phẩm đơn lẻ khi người dùng đã chỉ rõ một loại.
        if ($category === 'serum' && preg_match('/chống nắng|chong nang|sunscreen|sunblock/u', $productCategory) === 1) {
            return false;
        }

        return true;
    }

    private function isAiProductAdviceQuestion(string $normalizedMessage): bool {
        $hasAdviceSignal = preg_match(
            '/\b(?:có nên|co nen|có cần|co can)\b.{0,60}\b(?:mua|dùng|dung|bắt đầu|bat dau)\b/u',
            $normalizedMessage
        ) === 1;
        $hasExplicitSearchSignal = preg_match(
            '/\b(?:tìm|tim|kiếm|kiem|gợi ý|goi y|đề xuất|de xuat|cho tôi|cho toi|cho tui|cho mình|cho minh|cho em)\b/u',
            $normalizedMessage
        ) === 1;
        return $hasAdviceSignal && !$hasExplicitSearchSignal;
    }

    private function requestedAiIngredients(string $message): array {
        $normalized = $this->normalizeAiProductText($message);
        $requested = [];
        $groups = [
            'retinol' => ['retinol', 'retinoid', 'retinal', 'vitamin a'],
            'vitamin c' => ['vitamin c', 'vit c', 'ascorbic', 'ascorbyl'],
            'niacinamide' => ['niacinamide', 'vitamin b3'],
            'bha' => ['bha', 'salicylic acid', 'salicylic'],
            'aha' => ['aha', 'glycolic acid', 'glycolic', 'lactic acid', 'lactic'],
            'ceramide' => ['ceramide'],
            'hyaluronic acid' => ['hyaluronic acid', 'hyaluronic'],
        ];
        foreach ($groups as $name => $aliases) {
            foreach ($aliases as $alias) {
                if (str_contains($normalized, $alias)) {
                    $requested[] = $name;
                    break;
                }
            }
        }
        return array_values(array_unique($requested));
    }

    private function hasAiIngredient(array $product, string $ingredient): bool {
        $product = $this->hydrateAiProductFacts($product);
        $ingredientFields = [
            (string)($product['ingredients'] ?? ''),
            (string)($product['thanh_phan_chinh'] ?? ''),
            (string)($product['thanh_phan_day_du'] ?? ''),
            (string)($product['thanh_phan_full'] ?? ''),
            (string)($product['thanh_phan_sach'] ?? ''),
            (string)($product['thanh_phan'] ?? ''),
            (string)($product['ingredient_list'] ?? ''),
        ];
        $ingredientText = trim(implode(' ', $ingredientFields));
        if ($ingredientText === '') {
            $ingredientText = (string)($product['summary'] ?? '');
        }
        $text = $this->normalizeAiProductText(implode(' ', [
            (string)($product['name'] ?? $product['ten_san_pham'] ?? ''),
            $ingredientText,
        ]));
        $aliases = [
            'retinol' => ['retinol', 'retinoid', 'retinal', 'vitamin a'],
            'vitamin c' => ['vitamin c', 'vit c', 'ascorbic', 'ascorbyl'],
            'niacinamide' => ['niacinamide', 'vitamin b3'],
            'bha' => ['bha', 'salicylic acid', 'salicylic'],
            'aha' => ['aha', 'glycolic acid', 'glycolic', 'lactic acid', 'lactic'],
            'ceramide' => ['ceramide'],
            'hyaluronic acid' => ['hyaluronic acid', 'hyaluronic'],
        ];
        foreach ($aliases[$ingredient] ?? [$ingredient] as $alias) {
            if (str_contains($text, $alias)) {
                return true;
            }
        }
        return false;
    }

    private function hydrateAiProductFacts(array $product): array {
        $productId = trim((string)($product['id'] ?? $product['product_id'] ?? ''));
        if ($productId === '' || !isset($this->model) || !method_exists($this->model, 'findById')) {
            return $product;
        }

        try {
            $detail = $this->model->findById($productId, true);
            if (!is_array($detail) || empty($detail)) {
                return $product;
            }

            return array_merge($product, [
                'name' => trim((string)($detail['ten_san_pham'] ?? $product['name'] ?? '')),
                'category' => trim((string)($detail['loai_san_pham'] ?? $detail['danh_muc_day_du'] ?? $product['category'] ?? '')),
                'loai_san_pham' => trim((string)($detail['loai_san_pham'] ?? $detail['danh_muc_day_du'] ?? $product['loai_san_pham'] ?? '')),
                'ingredients' => $this->extractIngredientSource($detail),
                'thanh_phan' => trim((string)($detail['thanh_phan'] ?? '')),
                'thanh_phan_full' => trim((string)($detail['thanh_phan_full'] ?? '')),
                'thanh_phan_sach' => trim((string)($detail['thanh_phan_sach'] ?? '')),
                'thanh_phan_chinh' => trim((string)($detail['thanh_phan_chinh'] ?? '')),
                'thanh_phan_day_du' => trim((string)($detail['thanh_phan_day_du'] ?? '')),
            ]);
        } catch (Throwable $e) {
            return $product;
        }
    }

    private function isAiRetinolCandidate(array $product): bool {
        $product = $this->hydrateAiProductFacts($product);
        $typeText = $this->normalizeAiProductText(implode(' ', [
            (string)($product['name'] ?? ''),
            (string)($product['category'] ?? $product['loai_san_pham'] ?? ''),
        ]));
        if (preg_match('/sữa rửa mặt|sua rua mat|mặt nạ|mat na|dưỡng thể|duong the|body|tẩy trang|tay trang/u', $typeText) === 1) {
            return false;
        }

        $explicitEvidence = $this->normalizeAiProductText(implode(' ', [
            (string)($product['thanh_phan_full'] ?? ''),
            (string)($product['thanh_phan_day_du'] ?? ''),
            (string)($product['thanh_phan_sach'] ?? ''),
        ]));
        return preg_match('/\bretinol\b/u', $this->normalizeAiProductText((string)($product['name'] ?? ''))) === 1
            || preg_match('/\bretinol\b/u', $explicitEvidence) === 1;
    }

    private function aiProductContainsAvoidedIngredient(array $product, array $avoidIngredients): bool {
        if (empty($avoidIngredients)) {
            return false;
        }

        $product = $this->hydrateAiProductFacts($product);
        $text = $this->normalizeAiProductText(implode(' ', [
            (string)($product['ingredients'] ?? ''),
            (string)($product['thanh_phan_full'] ?? ''),
            (string)($product['thanh_phan_day_du'] ?? ''),
            (string)($product['thanh_phan_sach'] ?? ''),
            (string)($product['thanh_phan'] ?? ''),
        ]));

        foreach ($avoidIngredients as $avoid) {
            $normalizedAvoid = $this->normalizeAiProductText((string)$avoid);
            if ($normalizedAvoid === '' || str_contains($normalizedAvoid, 'không có') || str_contains($normalizedAvoid, 'khong co')) {
                continue;
            }

            if (preg_match('/\balcohol\b|ethanol|alcohol denat|isopropyl alcohol/u', $normalizedAvoid)) {
                if (preg_match('/(?:^|[,;\s])(?:alcohol(?:\s|[,;.\)]|$)|alcohol denat|ethanol\b|sd alcohol|isopropyl alcohol)/u', $text)) {
                    return true;
                }
                continue;
            }

            $aliases = [$normalizedAvoid];
            if (str_contains($normalizedAvoid, 'essential oil') || str_contains($normalizedAvoid, 'tinh dau')) {
                $aliases = ['essential oil', 'lavender oil', 'tea tree oil', 'eucalyptus oil', 'peppermint oil', 'rosemary oil', 'citrus oil', 'lemon oil', 'orange oil', 'ylang ylang'];
            }
            foreach ($aliases as $alias) {
                if ($alias !== '' && str_contains($text, $alias)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function filterAiProductsForProfile(array $products, array $profile): array {
        $avoidIngredients = is_array($profile['avoid_ingredients'] ?? null) ? $profile['avoid_ingredients'] : [];
        if (empty($avoidIngredients)) {
            return array_values($products);
        }

        return array_values(array_filter($products, function ($product) use ($avoidIngredients): bool {
            return is_array($product) && !$this->aiProductContainsAvoidedIngredient($product, $avoidIngredients);
        }));
    }

    private function hasAmbiguousAiProductFormula(array $product): bool {
        $text = $this->normalizeAiProductText(implode(' ', [
            (string)($product['ingredients'] ?? ''),
            (string)($product['thanh_phan_full'] ?? ''),
            (string)($product['thanh_phan_sach'] ?? ''),
            (string)($product['thanh_phan'] ?? ''),
        ]));

        return preg_match(
            '/(?:^|\s)[2-9]\.\s+(?:kem|nước|serum|toner|sữa|gel|mặt nạ|dưỡng|tinh chất|dung dịch|combo)\b/u',
            $text
        ) === 1;
    }

    private function filterAiProductsForMessage(string $message, array $products): array {
        $normalizedMessage = $this->normalizeAiProductText($message);
        if ($this->isExplicitNonFacialAiRequest($normalizedMessage)) {
            return array_values($products);
        }

        $filtered = [];
        $requestedCategory = $this->isAiProductDiscoveryRequest($message)
            ? $this->detectAiRequestedProductCategory($message)
            : '';
        foreach ($products as $product) {
            if (!is_array($product) || $this->isNonFacialAiProduct($product)) {
                continue;
            }
            if ($requestedCategory !== '' && !$this->aiProductMatchesRequestedCategory($product, $requestedCategory)) {
                continue;
            }
            $filtered[] = $product;
        }

        if ($this->isAiProductDiscoveryRequest($message)) {
            $requiredIngredients = $this->requestedAiIngredients($message);
            if (!empty($requiredIngredients)) {
                $filtered = array_values(array_filter($filtered, function (array $product) use ($requiredIngredients): bool {
                    foreach ($requiredIngredients as $ingredient) {
                        if (!$this->hasAiIngredient($product, $ingredient)) {
                            return false;
                        }
                        if ($ingredient === 'retinol' && !$this->isAiRetinolCandidate($product)) {
                            return false;
                        }
                    }
                    return true;
                }));
            }
        }

        return array_values($filtered);
    }

    private function buildAiRelevantProducts(string $message, int $limit = 4): array {
        $normalizedMessage = function_exists('mb_strtolower') ? mb_strtolower($message, 'UTF-8') : strtolower($message);
        $queries = [$message];
        $allowNonFacial = $this->isExplicitNonFacialAiRequest($this->normalizeAiProductText($message));
        $requestedCategory = $this->isAiProductDiscoveryRequest($message)
            ? $this->detectAiRequestedProductCategory($message)
            : '';
        $requestedIngredients = $this->requestedAiIngredients($message);
        $strictIngredientDiscovery = !$allowNonFacial
            && $this->isAiProductDiscoveryRequest($message)
            && !empty($requestedIngredients);

        $keywordGroups = [
            ['da dầu mụn', 'mụn', 'acne', 'oil control', 'salicylic acid', 'niacinamide'],
            ['dưỡng ẩm', 'cap am', 'cấp ẩm', 'hyaluronic acid', 'ceramide', 'b5'],
            ['thâm', 'nám', 'vitamin c', 'tranexamic acid', 'arbutin'],
            ['lão hóa', 'retinol', 'peptide', 'collagen'],
            ['làm sạch', 'sữa rửa mặt', 'tẩy trang', 'cleanser', 'micellar'],
        ];

        $stopWords = [
            'goi y', 'gợi ý', 'de xuat', 'đề xuất', 'san pham', 'sản phẩm', 'cho', 'toi', 'tôi',
            'minh', 'mình', 'voi', 'với', 'loai', 'loại', 'da', 'can', 'cần', 'tu van', 'tư vấn',
            'routine', 'skincare', 'giup', 'giúp', 'nhe', 'nhé', 'nha', 'ạ', 'a', 'oi', 'ơi'
        ];

        $messageForSearch = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $normalizedMessage) ?? $normalizedMessage;
        $messageForSearch = preg_replace('/\s+/u', ' ', trim($messageForSearch)) ?? trim($messageForSearch);

        foreach ($stopWords as $stopWord) {
            $pattern = '/\b' . preg_quote($stopWord, '/') . '\b/u';
            $messageForSearch = preg_replace($pattern, ' ', $messageForSearch) ?? $messageForSearch;
        }

        $messageForSearch = preg_replace('/\s+/u', ' ', trim($messageForSearch)) ?? trim($messageForSearch);
        if ($messageForSearch !== '' && $messageForSearch !== $normalizedMessage) {
            $queries[] = $messageForSearch;
        }

        $tokens = preg_split('/\s+/u', $messageForSearch, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($tokens) >= 2) {
            $queries[] = implode(' ', array_slice($tokens, 0, min(4, count($tokens))));
        }

        if (str_contains($normalizedMessage, 'da dầu') || str_contains($normalizedMessage, 'da dau')) {
            $queries = array_merge($queries, ['kiềm dầu', 'oil control', 'mụn']);
        }

        if (str_contains($normalizedMessage, 'mụn') || str_contains($normalizedMessage, 'mun')) {
            $queries = array_merge($queries, ['mụn', 'salicylic acid', 'niacinamide']);
        }

        if (str_contains($normalizedMessage, 'nhạy cảm') || str_contains($normalizedMessage, 'nhay cam')) {
            $queries = array_merge($queries, ['da nhạy cảm', 'ceramide', 'panthenol']);
        }

        foreach ($keywordGroups as $groupKeywords) {
            foreach ($groupKeywords as $keyword) {
                $normalizedKeyword = function_exists('mb_strtolower') ? mb_strtolower($keyword, 'UTF-8') : strtolower($keyword);
                if (str_contains($normalizedMessage, $normalizedKeyword)) {
                    $queries = array_merge($queries, $groupKeywords);
                    break;
                }
            }
        }

        $products = [];
        $seen = [];

        $appendProduct = function (string $productId) use (&$products, &$seen, $limit, $allowNonFacial, $requestedCategory, $strictIngredientDiscovery, $requestedIngredients): void {
            if ($productId === '' || isset($seen[$productId]) || count($products) >= $limit) {
                return;
            }

            $detail = $this->model->findById($productId, true);
            if (!$detail || !is_array($detail)) {
                return;
            }

            $name = trim((string)($detail['ten_san_pham'] ?? ''));
            $nameLower = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
            $sensitiveKeywords = ["băng vệ sinh", "bao cao su", "bvs", "bcs", "durex", "diana", "kotex", "laurier", "sagami", "okamoto", "whisper", "sofy", "sanytène", "tampon", "phụ khoa"];
            foreach ($sensitiveKeywords as $kw) {
                if (str_contains($nameLower, $kw)) {
                    return; // Skip sensitive product
                }
            }

            $category = trim((string)($detail['loai_san_pham'] ?? $detail['danh_muc_day_du'] ?? ''));
            $skinType = trim((string)($detail['loai_da'] ?? ''));
            $ingredients = $this->extractIngredientSource($detail);
            $candidate = [
                'id' => (string)($detail['ma_san_pham'] ?? $productId),
                'name' => $name,
                'brand' => trim((string)($detail['thuong_hieu'] ?? '')),
                'price' => (int)($detail['gia_ban'] ?? 0),
                'market_price' => (int)($detail['gia_thi_truong'] ?? 0),
                'gia_thi_truong' => (int)($detail['gia_thi_truong'] ?? 0),
                'discount_percent' => (float)($detail['phan_tram_giam'] ?? 0),
                'phan_tram_giam' => (float)($detail['phan_tram_giam'] ?? 0),
                'savings' => (int)($detail['tien_tiet_kiem'] ?? 0),
                'tien_tiet_kiem' => (int)($detail['tien_tiet_kiem'] ?? 0),
                'image_url' => resolve_image_url(product_image_source($detail)),
                'detail_url' => BASE_URL . '/index.php?r=chitiet&id=' . rawurlencode((string)($detail['ma_san_pham'] ?? $productId)),
                'description' => trim((string)($detail['mo_ta'] ?? '')),
                'ingredients' => $ingredients,
                'summary' => $ingredients,
                'category' => $category,
                'loai_san_pham' => $category,
                'skin_type' => $skinType,
                'loai_da' => $skinType,
                'thanh_phan_chinh' => trim((string)($detail['thanh_phan_chinh'] ?? '')),
                'thanh_phan_day_du' => trim((string)($detail['thanh_phan_day_du'] ?? '')),
                'thanh_phan_full' => trim((string)($detail['thanh_phan_full'] ?? '')),
                'thanh_phan_sach' => trim((string)($detail['thanh_phan_sach'] ?? '')),
                'thanh_phan' => trim((string)($detail['thanh_phan'] ?? '')),
            ];

            if (!$allowNonFacial && $this->isNonFacialAiProduct($candidate)) {
                return;
            }

            if ($requestedCategory !== '' && !$this->aiProductMatchesRequestedCategory($candidate, $requestedCategory)) {
                return;
            }

            if ($strictIngredientDiscovery) {
                foreach ($requestedIngredients as $ingredient) {
                    if (!$this->hasAiIngredient($candidate, $ingredient) || $this->hasAmbiguousAiProductFormula($candidate)) {
                        return;
                    }
                    if ($ingredient === 'retinol' && !$this->isAiRetinolCandidate($candidate)) {
                        return;
                    }
                }
            }

            $seen[$productId] = true;
            $products[] = $candidate;
        };

        $searchLimit = $strictIngredientDiscovery ? max(20, $limit * 4) : $limit;
        foreach (array_unique(array_filter(array_map('trim', $queries))) as $query) {
            if (count($products) >= $limit) {
                break;
            }

            foreach ($this->model->searchSuggestions($query, $searchLimit, true) as $suggestion) {
                $appendProduct(trim((string)($suggestion['id'] ?? '')));
            }

            if (count($products) >= $limit) {
                break;
            }

            foreach ($this->model->searchLive($query, $searchLimit, true) as $item) {
                $appendProduct(trim((string)($item['ma_san_pham'] ?? $item['id'] ?? '')));
                if (count($products) >= $limit) {
                    break;
                }
            }

            // searchProducts supports the canonical Mongo ingredient fields and
            // gives strict ingredient requests a larger candidate pool than the
            // name-sorted autocomplete list.
            if ($strictIngredientDiscovery && count($products) < $limit && method_exists($this->model, 'searchProducts')) {
                $discovery = $this->model->searchProducts(['keyword' => $query], 'popular', 1, 48);
                foreach (($discovery['items'] ?? []) as $item) {
                    $appendProduct(trim((string)($item['ma_san_pham'] ?? $item['id'] ?? '')));
                    if (count($products) >= $limit) {
                        break;
                    }
                }
            }
        }

        if (count($products) < $limit) {
            foreach ($this->model->getTopTrending($limit * 2, true) as $item) {
                $appendProduct(trim((string)($item['id'] ?? '')));
                if (count($products) >= $limit) {
                    break;
                }
            }
        }

        return array_slice($this->filterAiProductsForMessage($message, $products), 0, $limit);
    }

    /**
     * Chuẩn hóa sản phẩm từ Flask hybrid RAG (/api/chat) sang format widget chat.
     *
     * @param array<int, mixed> $rows
     * @return array<int, array<string, mixed>>
     */
    private function mapHybridProductsForChatWidget(array $rows): array {
        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r)) {
                continue;
            }
            $id = trim((string)($r['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'name' => trim((string)($r['ten_san_pham'] ?? $r['name'] ?? '')),
                'brand' => trim((string)($r['thuong_hieu'] ?? $r['brand'] ?? '')),
                'price' => (int)($r['gia_ban'] ?? $r['price'] ?? 0),
                'market_price' => (int)($r['gia_thi_truong'] ?? $r['market_price'] ?? $r['original_price'] ?? 0),
                'gia_thi_truong' => (int)($r['gia_thi_truong'] ?? $r['market_price'] ?? $r['original_price'] ?? 0),
                'discount_percent' => (float)($r['phan_tram_giam'] ?? $r['discount_percent'] ?? $r['discount_pct'] ?? 0),
                'phan_tram_giam' => (float)($r['phan_tram_giam'] ?? $r['discount_percent'] ?? $r['discount_pct'] ?? 0),
                'savings' => (int)($r['tien_tiet_kiem'] ?? $r['savings'] ?? 0),
                'tien_tiet_kiem' => (int)($r['tien_tiet_kiem'] ?? $r['savings'] ?? 0),
                'image_url' => resolve_image_url(product_image_source($r)),
                'detail_url' => BASE_URL . '/index.php?r=chitiet&id=' . rawurlencode($id),
                'description' => trim((string)($r['llm_explanation'] ?? $r['description'] ?? '')),
                'ingredients' => trim((string)($r['ingredients'] ?? $r['thanh_phan_full'] ?? $r['thanh_phan_day_du'] ?? '')),
                'summary' => trim((string)($r['summary'] ?? $r['thanh_phan_chinh'] ?? '')),
                'thanh_phan_full' => trim((string)($r['thanh_phan_full'] ?? $r['thanh_phan_day_du'] ?? '')),
                'thanh_phan_sach' => trim((string)($r['thanh_phan_sach'] ?? '')),
                'thanh_phan' => trim((string)($r['thanh_phan'] ?? '')),
                'category' => trim((string)($r['loai_san_pham'] ?? $r['category'] ?? '')),
                'loai_san_pham' => trim((string)($r['loai_san_pham'] ?? $r['category'] ?? '')),
                'skin_type' => trim((string)($r['loai_da'] ?? $r['skin_type'] ?? '')),
                'loai_da' => trim((string)($r['loai_da'] ?? $r['skin_type'] ?? '')),
            ];
        }

        return $out;
    }

    private function mapContentBasedProductsForChatWidget(array $rows): array {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $id = trim((string)($row['id'] ?? $row['ma_san_pham'] ?? ''));
            if ($id === '') {
                continue;
            }

            $ingredients = trim((string)($row['thanh_phan_day_du'] ?? $row['thanh_phan_chinh'] ?? ''));
            $out[] = [
                'id' => $id,
                'name' => trim((string)($row['ten_san_pham'] ?? '')),
                'brand' => trim((string)($row['thuong_hieu'] ?? '')),
                'price' => (int)($row['gia_ban'] ?? 0),
                'market_price' => (int)($row['gia_thi_truong'] ?? 0),
                'gia_thi_truong' => (int)($row['gia_thi_truong'] ?? 0),
                'discount_percent' => (float)($row['phan_tram_giam'] ?? 0),
                'phan_tram_giam' => (float)($row['phan_tram_giam'] ?? 0),
                'savings' => (int)($row['tien_tiet_kiem'] ?? 0),
                'tien_tiet_kiem' => (int)($row['tien_tiet_kiem'] ?? 0),
                'image_url' => resolve_image_url((string)($row['link_hinh_anh'] ?? '')),
                'detail_url' => BASE_URL . '/index.php?r=chitiet&id=' . rawurlencode($id),
                'description' => trim((string)($row['mo_ta'] ?? '')),
                'ingredients' => $ingredients,
                'summary' => $ingredients !== '' ? $ingredients : implode(' ', array_slice((array)($row['key_ingredients'] ?? []), 0, 3)),
                'thanh_phan_full' => trim((string)($row['thanh_phan_day_du'] ?? '')),
                'thanh_phan_sach' => '',
                'thanh_phan' => '',
                'category' => trim((string)($row['danh_muc_day_du'] ?? $row['danh_muc'] ?? $row['loai_san_pham'] ?? '')),
                'loai_san_pham' => trim((string)($row['loai_san_pham'] ?? $row['danh_muc_day_du'] ?? '')),
                'skin_type' => '',
                'loai_da' => '',
            ];
        }

        return $out;
    }

    private function buildAiRoutineChatProducts(string $message, array $profile): array {
        $concerns = is_array($profile['concerns'] ?? null) ? $profile['concerns'] : [];
        $normalizedMessage = $this->normalizeAiProductText($message);
        if (preg_match('/mụn|mun|acne|viêm|viem/u', $normalizedMessage) === 1) {
            $concerns[] = 'mụn';
        }

        $hasAcneConcern = preg_match('/mụn|mun|acne|viêm|viem/iu', implode(' ', array_map('strval', $concerns))) === 1;

        $avoidIngredients = $profile['avoid_ingredients'] ?? [];
        if (is_array($avoidIngredients)) {
            $avoidIngredients = implode(', ', array_filter(array_map('strval', $avoidIngredients)));
        }

        try {
            $rows = $this->goiYModel->recommendFromPost([
                'is_routine' => true,
                'skin_type' => trim((string)($profile['skin_type'] ?? '')),
                'concerns' => array_values(array_unique(array_filter(array_map('strval', $concerns)))),
                'avoid_ingredients' => (string)$avoidIngredients,
                'budget' => (string)($profile['budget'] ?? ''),
            ], $hasAcneConcern ? 7 : 6);

            return $this->mapContentBasedProductsForChatWidget($rows);
        } catch (Throwable $e) {
            error_log('AI routine chat catalog fallback error: ' . $e->getMessage());
            return [];
        }
    }

    private function aiRoutineChatStep(array $product): string {
        $text = $this->normalizeAiProductText(implode(' ', [
            (string)($product['name'] ?? ''),
            (string)($product['category'] ?? $product['loai_san_pham'] ?? ''),
        ]));

        if (preg_match('/tẩy trang|tay trang|micellar|cleansing water|cleansing oil|cleansing balm/u', $text) === 1) {
            return 'remover';
        }
        if (preg_match('/sữa rửa mặt|sua rua mat|rửa mặt|rua mat|cleanser|face wash|foaming wash|cleansing foam/u', $text) === 1) {
            return 'cleanser';
        }
        if (preg_match('/toner|nước cân bằng|nuoc can bang|nước hoa hồng|nuoc hoa hong/u', $text) === 1) {
            return 'toner';
        }
        if (preg_match('/trị mụn|tri mun|chấm mụn|cham mun|kem mụn|kem mun|spot treatment/u', $text) === 1) {
            return 'spot_treatment';
        }
        if (preg_match('/chống nắng|chong nang|sunscreen|sunblock|spf/u', $text) === 1) {
            return 'sunscreen';
        }
        if (preg_match('/serum|tinh chất|tinh chat|essence|ampoule|retinol|tretinoin|bha|aha|niacinamide|salicylic|benzoyl/u', $text) === 1) {
            return 'treatment';
        }
        if (preg_match('/kem dưỡng|kem duong|dưỡng ẩm|duong am|moisturizer|face cream|gel dưỡng|gel duong|emulsion|phục hồi|phuc hoi/u', $text) === 1) {
            return 'moisturizer';
        }

        return 'other';
    }

    private function buildAiRoutineChatAnswer(array $profile, array $products): string {
        $byStep = [];
        foreach ($products as $product) {
            $step = $this->aiRoutineChatStep($product);
            if ($step !== 'other' && !isset($byStep[$step])) {
                $byStep[$step] = $product;
            }
        }

        $formatProduct = static function (?array $product): string {
            if (!$product) {
                return 'Chưa có sản phẩm phù hợp trong catalog cho bước này.';
            }
            $name = trim((string)($product['name'] ?? 'Sản phẩm phù hợp'));
            $url = trim((string)($product['detail_url'] ?? ''));
            return $url !== '' ? '[' . $name . '](' . $url . ')' : $name;
        };

        $lines = [];
        $skinType = trim((string)($profile['skin_type'] ?? ''));
        $lines[] = $skinType !== ''
            ? 'Mình gợi ý routine sáng/tối tối giản cho ' . $skinType . ', dựa trên sản phẩm đang có trong catalog:'
            : 'Mình gợi ý routine sáng/tối tối giản dựa trên sản phẩm đang có trong catalog:';
        $lines[] = '';
        $lines[] = '**Buổi sáng**';
        $lines[] = '1. Sữa rửa mặt: ' . $formatProduct($byStep['cleanser'] ?? null);
        $lines[] = '2. Kem dưỡng: ' . $formatProduct($byStep['moisturizer'] ?? null);
        $lines[] = '3. Kem chống nắng: ' . $formatProduct($byStep['sunscreen'] ?? null);
        $lines[] = '';
        $lines[] = '**Buổi tối**';
        $lines[] = '1. Tẩy trang: ' . $formatProduct($byStep['remover'] ?? null);
        $lines[] = '2. Sữa rửa mặt: ' . $formatProduct($byStep['cleanser'] ?? null);
        $lines[] = '3. Toner: ' . $formatProduct($byStep['toner'] ?? null);
        $lines[] = '4. Serum/đặc trị: ' . $formatProduct($byStep['treatment'] ?? null);
        $lines[] = '5. Kem dưỡng: ' . $formatProduct($byStep['moisturizer'] ?? null);
        if (isset($byStep['spot_treatment'])) {
            $lines[] = '6. Kem đặc trị mụn (chỉ dùng khi cần): ' . $formatProduct($byStep['spot_treatment']);
        }

        $total = 0;
        foreach ($products as $product) {
            $total += max(0, (int)($product['price'] ?? 0));
        }
        $totalLabel = number_format($total, 0, ',', '.');
        $budget = (int)($profile['budget'] ?? 0);
        if ($budget > 0) {
            $budgetLabel = number_format($budget, 0, ',', '.');
            $budgetNote = $total <= $budget ? 'trong ngân sách ' . $budgetLabel . ' VNĐ' : 'cao hơn ngân sách tham chiếu ' . $budgetLabel . ' VNĐ';
            $lines[] = '';
            $lines[] = 'Tổng chi phí ước tính: ' . $totalLabel . ' VNĐ (' . $budgetNote . ').';
        } else {
            $lines[] = '';
            $lines[] = 'Tổng chi phí ước tính: ' . $totalLabel . ' VNĐ.';
        }
        $lines[] = '';
        $lines[] = 'Buổi sáng luôn kết thúc bằng kem chống nắng. Buổi tối không cần dùng tất cả treatment cùng lúc; nếu da châm chích, hãy giảm tần suất và ưu tiên dưỡng ẩm.';

        return implode("\n", $lines);
    }

    private function shouldAttachAiProducts(string $message, array $conflicts = []): bool {
        $normalized = function_exists('mb_strtolower') ? mb_strtolower($message, 'UTF-8') : strtolower($message);

        if ($this->isAiProductAdviceQuestion($normalized)) {
            return false;
        }

        if (!empty($conflicts) && preg_match('/gio hang|giỏ hàng|routine|xung dot|xung đột|ket hop|kết hợp/u', $normalized)) {
            return true;
        }

        $hasRecommendationSignal = preg_match(
            '/goi y|gợi ý|de xuat|đề xuất|nen mua|nên mua|nen dung|nên dùng|chon giup|chọn giúp|tìm|tim|kiem|kiếm|mua|cho tôi|cho toi|cho tui|cho mình|cho minh|cho em|phù hợp|phu hop|san pham nao|sản phẩm nào|serum nao|kem nao|toner nao|sua rua mat nao|tẩy trang nào|kem chống nắng nào|compare|so sanh|so sánh|dua ra vai san pham|đưa ra vài sản phẩm|chu trình|chu trinh|skincare|routine|bộ dưỡng|bo duong/u',
            $normalized
        ) === 1;
        $hasProductOrIngredientSignal = preg_match(
            '/sản phẩm|san pham|sản phảm|chai|lọ|lo|serum|toner|kem dưỡng|kem duong|sữa rửa mặt|sua rua mat|tẩy trang|tay trang|chống nắng|chong nang|retinol|retinoid|retinal|vitamin a|vitamin c|ascorbic|ascorbyl|niacinamide|vitamin b3|bha|salicylic|aha|glycolic|lactic|ceramide|hyaluronic/u',
            $normalized
        ) === 1;

        if ($hasRecommendationSignal && $hasProductOrIngredientSignal) {
            return true;
        }

        return preg_match(
            '/goi y|gợi ý|de xuat|đề xuất|nen mua|nên mua|nen dung|nên dùng|chon giup|chọn giúp|san pham nao|sản phẩm nào|serum nao|kem nao|toner nao|sua rua mat nao|tẩy trang nào|kem chống nắng nào|compare|so sanh|so sánh|dua ra vai san pham|đưa ra vài sản phẩm|chu trình|chu trinh|skincare|routine|bộ dưỡng|bo duong/u',
            $normalized
        ) === 1;
    }

    private function trimAiAnswer(string $answer): string {
        $answer = trim($answer);
        if ($answer === '') {
            return '';
        }

        $answer = preg_replace('/\n{3,}/', "\n\n", $answer) ?? $answer;

        $paragraphs = preg_split('/\n\s*\n/u', $answer) ?: [];
        $paragraphs = array_values(array_filter(array_map('trim', $paragraphs), static function (string $part): bool {
            return $part !== '';
        }));

        return trim(implode("\n\n", $paragraphs));
    }

    private function aiAnswerDeniesAvailableProducts(string $answer): bool {
        return preg_match(
            '/(?:không\s+(?:tìm thấy|tìm được|tìm ra|có)|chưa\s+(?:tìm thấy|tìm được|tìm ra|có))[^.\n]{0,160}(?:sản phẩm|lựa chọn|món|em này)/iu',
            $answer
        ) === 1;
    }

    private function buildGenericIngredientSafetyGuidance(): string {
        $lines = [];
        $lines[] = 'Mình tóm tắt nhanh cách nhìn các nhóm treatment phổ biến để bạn tham khảo ngay:';
        $lines[] = '- Retinoid: hỗ trợ mụn và chống lão hóa, nên bắt đầu 2-3 tối mỗi tuần rồi tăng dần.';
        $lines[] = '- AHA/BHA: thiên về làm sạch bề mặt da, hỗ trợ bí tắc và sần; không nên chồng cùng retinoid trong một buổi nếu da còn yếu.';
        $lines[] = '- Vitamin C: thường hợp buổi sáng để hỗ trợ làm sáng và chống oxy hóa; nhớ đi kèm kem chống nắng.';
        $lines[] = '- Niacinamide, B5, ceramide, HA: nhóm phục hồi và cấp ẩm, thường dễ ghép hơn với treatment mạnh.';
        $lines[] = 'Cách dùng an toàn: chỉ nên ưu tiên 1 treatment mạnh trong mỗi routine, test từ tần suất thấp, dưỡng ẩm đủ và chống nắng đều.';
        $lines[] = 'Nếu bạn muốn, mình có thể giải thích kỹ hơn từng chất như retinol, BHA, vitamin C hoặc gợi ý cách xếp routine sáng/tối.';

        return implode("\n", $lines);
    }

    private function buildAiCommonKnowledgeResponse(string $message, array $profile = []): ?string {
        $normalized = function_exists('mb_strtolower') ? mb_strtolower($message, 'UTF-8') : strtolower($message);
        $skinType = trim((string)($profile['skin_type'] ?? ''));

        if (preg_match('/toner.*serum|serum.*toner/u', $normalized)) {
            return implode("\n", [
                'Toner và serum khác nhau ở mục đích và độ cô đặc:',
                '- Toner là bước mỏng nhẹ sau rửa mặt, giúp cân bằng da và chuẩn bị cho các bước sau.',
                '- Serum là bước tinh chất cô đặc hơn, dùng để nhắm vào mục tiêu cụ thể như cấp ẩm, làm sáng, phục hồi hay hỗ trợ mụn.',
                '- Thứ tự cơ bản là toner trước, serum sau, rồi mới đến kem dưỡng.'
            ]);
        }

        if (preg_match('/bha.*retinol|retinol.*bha/u', $normalized)) {
            return implode("\n", [
                'BHA và retinol đều mạnh, nhưng vai trò khác nhau:',
                '- BHA đi sâu vào lỗ chân lông, hợp khi da bí tắc, dầu nhiều, mụn đầu đen hoặc mụn ẩn.',
                '- Retinol thiên về hỗ trợ mụn kéo dài, bề mặt da, thâm sau mụn và chống lão hóa.',
                '- Nếu mới bắt đầu, không nên chồng cả hai trong cùng một tối. Hãy tách lịch, ví dụ BHA 2 tối và retinol 2 tối mỗi tuần.',
                '- Luôn dưỡng ẩm và chống nắng kỹ vì cả hai đều có thể làm da nhạy hơn.'
            ]);
        }

        if (preg_match('/retinol|retinoid/u', $normalized)) {
            return implode("\n", [
                'Cách dùng retinol an toàn cho người mới:',
                '- Bắt đầu 2-3 tối mỗi tuần, lượng bằng hạt đậu cho toàn mặt.',
                '- Dùng trên da khô, sau đó khóa ẩm bằng kem dưỡng phục hồi.',
                '- Tránh dùng chung buổi với AHA/BHA nồng độ mạnh nếu da còn yếu.',
                '- Nếu đỏ rát hoặc bong nhiều, giảm tần suất trước khi tăng tiếp.'
            ]);
        }

        if (preg_match('/vitamin c/u', $normalized)) {
            return implode("\n", [
                'Vitamin C thường hợp buổi sáng hơn:',
                '- Mục tiêu chính là hỗ trợ làm sáng da và chống oxy hóa.',
                '- Nên đi cùng kem chống nắng để tối ưu hiệu quả bảo vệ da ban ngày.',
                '- Nếu da nhạy cảm, hãy bắt đầu từ tần suất thấp hoặc chọn dẫn xuất nhẹ hơn dạng L-AA mạnh.'
            ]);
        }

        if (preg_match('/niacinamide/u', $normalized)) {
            return implode("\n", [
                'Niacinamide là hoạt chất khá dễ phối trong routine:',
                '- Hỗ trợ điều tiết dầu, làm dịu, cải thiện bề mặt và hỗ trợ đều màu da.',
                '- Có thể dùng sáng hoặc tối, thường ghép được với B5, HA, ceramide và đa số routine phục hồi.',
                '- Nếu sản phẩm nồng độ cao làm châm chích, hãy giảm tần suất hoặc đổi sang nồng độ vừa hơn.'
            ]);
        }

        if (preg_match('/ceramide/u', $normalized)) {
            return implode("\n", [
                'Ceramide là nhóm hỗ trợ phục hồi hàng rào bảo vệ da:',
                '- Hợp khi da khô, yếu, dễ kích ứng hoặc đang treatment mạnh.',
                '- Thường nên ghép cùng kem dưỡng hoặc routine phục hồi buổi tối.',
                '- Ceramide không phải treatment mạnh, nên nhìn chung khá dễ kết hợp.'
            ]);
        }

        if (preg_match('/ha\b|hyaluronic/u', $normalized)) {
            return implode("\n", [
                'HA hay hyaluronic acid chủ yếu thiên về cấp nước:',
                '- Hợp với da thiếu ẩm, da treatment hoặc thời điểm da căng rít.',
                '- Nên dùng trên nền da còn hơi ẩm rồi khóa lại bằng kem dưỡng để giữ nước tốt hơn.',
                '- Nếu chỉ dùng HA mà không có bước khóa ẩm, da vẫn có thể thấy khô lại nhanh.'
            ]);
        }

        if (preg_match('/aha.*bha|bha.*aha|aha va bha|aha với bha/u', $normalized)) {
            return implode("\n", [
                'AHA và BHA khác nhau ở vùng tác động chính:',
                '- AHA thiên về bề mặt da, hỗ trợ da xỉn màu, sần và bề mặt không đều.',
                '- BHA đi sâu vào lỗ chân lông hơn, hợp da dầu, bí tắc và mụn đầu đen.',
                '- Nếu mới dùng acid, không cần chồng cả hai ngay từ đầu. Hãy chọn loại sát vấn đề da hơn.'
            ]);
        }

        if (preg_match('/kem chong nang|kem chống nắng|sunscreen/u', $normalized)) {
            return implode("\n", [
                'Kem chống nắng là bước bảo vệ bắt buộc vào ban ngày:',
                '- Bôi ở cuối routine sáng.',
                '- Nếu có treatment như retinol, AHA/BHA hoặc vitamin C, chống nắng càng quan trọng hơn.',
                '- Thoa đủ lượng và dặm lại khi ở ngoài nắng lâu mới hiệu quả thực tế.'
            ]);
        }

        if (preg_match('/tay trang|tẩy trang|double cleansing|lam sach kep|làm sạch kép/u', $normalized)) {
            return implode("\n", [
                'Làm sạch kép phù hợp khi bạn có chống nắng đậm, makeup hoặc da dầu dễ bí:',
                '- Bước 1 là tẩy trang để hòa tan lớp chống nắng, dầu và bụi bẩn bám chặt.',
                '- Bước 2 là sữa rửa mặt để làm sạch lại nền da.',
                '- Nếu da rất khô hoặc ít makeup, không phải lúc nào cũng cần làm sạch kép quá mạnh.'
            ]);
        }

        if (preg_match('/da nhay cam|da nhạy cảm|sensitive skin/u', $normalized)) {
            return implode("\n", [
                'Da nhạy cảm nên đi theo hướng ít bước nhưng ổn định:',
                '- Ưu tiên làm sạch dịu, dưỡng phục hồi và chống nắng đều.',
                '- Khi thêm treatment, chỉ nên thêm từng món một để dễ theo dõi phản ứng.',
                '- Các nhóm như B5, HA, ceramide, niacinamide nồng độ vừa thường dễ bắt đầu hơn treatment mạnh.'
            ]);
        }

        if (preg_match('/mụn ẩn|mun an|mụn đầu đen|mun dau den/u', $normalized)) {
            return implode("\n", [
                'Với bí tắc, mụn ẩn hoặc mụn đầu đen, hướng xử lý thường là làm sạch vừa đủ và giảm tắc nghẽn:',
                '- BHA là lựa chọn hay gặp vì thiên về lỗ chân lông.',
                '- Không cần dùng quá nhiều treatment cùng lúc vì da dễ kích ứng rồi mụn kéo dài hơn.',
                '- Hãy đi kèm dưỡng phục hồi và chống nắng để da chịu treatment tốt hơn.'
            ]);
        }

        if (preg_match('/routine sáng|routine sang|buổi sáng|buoi sang/u', $normalized)) {
            return implode("\n", [
                'Routine sáng cơ bản nên đi theo thứ tự nhẹ và bảo vệ:',
                '- Sữa rửa mặt dịu nhẹ.',
                '- Serum mục tiêu nếu cần, ví dụ vitamin C hoặc niacinamide.',
                '- Kem dưỡng nếu da cần thêm ẩm.',
                '- Kem chống nắng là bước bắt buộc.'
            ]);
        }

        if (preg_match('/routine tối|routine toi|buổi tối|buoi toi/u', $normalized)) {
            return implode("\n", [
                'Routine tối nên ưu tiên làm sạch và treatment có kiểm soát:',
                '- Tẩy trang nếu có chống nắng hoặc makeup.',
                '- Sữa rửa mặt.',
                '- Treatment chính như retinol hoặc BHA, chỉ nên chọn 1 treatment mạnh mỗi buổi.',
                '- Kem dưỡng phục hồi để giảm kích ứng.'
            ]);
        }

        if (preg_match('/da dầu mụn|da dau mun/u', $normalized)) {
            $skinHint = $skinType !== '' ? (' Với hồ sơ hiện tại của bạn đang nghiêng về ' . $skinType . ',') : '';
            return implode("\n", [
                'Da dầu mụn nên ưu tiên routine gọn và ổn định.' . $skinHint,
                '- Làm sạch dịu nhưng đủ, tránh chà rửa quá mạnh.',
                '- Chọn 1 treatment chính như BHA hoặc retinoid thay vì dùng nhiều hoạt chất mạnh cùng lúc.',
                '- Bổ sung bước phục hồi với B5, HA, niacinamide hoặc ceramide để da chịu treatment tốt hơn.',
                '- Chống nắng đều mỗi ngày để hạn chế thâm sau mụn.'
            ]);
        }

        if (preg_match('/da khô|da kho/u', $normalized)) {
            return implode("\n", [
                'Da khô nên ưu tiên giữ nước và giảm mất nước qua da:',
                '- Dùng sữa rửa mặt dịu, tránh làm sạch quá gắt.',
                '- Tăng các bước cấp nước và khóa ẩm như HA, B5, ceramide và kem dưỡng phù hợp.',
                '- Nếu dùng treatment, hãy tăng chậm hơn và theo dõi độ khô rát của da.'
            ]);
        }

        if (preg_match('/da hỗn hợp|da hon hop/u', $normalized)) {
            return implode("\n", [
                'Da hỗn hợp thường cần routine cân bằng hơn là quá nặng về một phía:',
                '- Tập trung kiểm dầu vừa phải ở vùng dễ đổ dầu nhưng vẫn giữ ẩm cho vùng khô.',
                '- Có thể chọn serum nhẹ và kem dưỡng không quá bí để dùng toàn mặt.',
                '- Treatment nên tăng từ từ để tránh vùng khô bị kích ứng trước.'
            ]);
        }

        return null;
    }

    private function detectAiIntent(string $message): string {
        $normalized = function_exists('mb_strtolower') ? mb_strtolower($message, 'UTF-8') : strtolower($message);

        if (preg_match('/xin chao|chao ai|hello|\bhi\b/u', $normalized)) {
            return 'greeting';
        }

        if (preg_match('/gio hang|giỏ hàng|xung dot|xung đột|ket hop|kết hợp|routine hiện tại|routine hien tai|phan tich nhanh gio hang|phân tích nhanh giỏ hàng/u', $normalized)) {
            return 'cart_conflict';
        }

        if ($this->shouldAttachAiProducts($message)) {
            return 'product_recommendation';
        }

        if (preg_match('/thanh phan|thành phần|ingredient|retinol|vitamin c|aha|bha|niacinamide|ceramide|treatment/u', $normalized)) {
            return 'ingredient_analysis';
        }

        return 'general';
    }

    private function isGreetingMessage(string $message): bool {
        $normalized = function_exists('mb_strtolower') ? mb_strtolower($message, 'UTF-8') : strtolower($message);
        return preg_match('/^\s*(xin chao|xin chào|chao|hello|hi|hey|alo|ad ơi|ai ơi)\s*[!,.?]*\s*$/u', $normalized) === 1;
    }

    private function buildDefaultGreetingResponse(array $profile = []): string {
        $displayName = trim((string)($profile['display_name'] ?? ''));
        $salutation = $displayName !== '' ? ('Xin chào ' . $displayName . ',') : 'Xin chào,';

        return implode("\n", [
            $salutation,
            'mình là SkinSyntax AI. Mình có thể hỗ trợ phân tích thành phần, kiểm tra routine, cảnh báo xung đột trong giỏ hàng và gợi ý sản phẩm khi bạn cần.',
            'Bạn có thể hỏi tiếp như: retinol dùng sao cho an toàn, routine da dầu mụn nên ưu tiên gì, hoặc nhờ mình phân tích giỏ hàng hiện tại.'
        ]);
    }

    private function buildAiAssistantPrompt(string $message, array $history, array $profile, array $cartItems, array $conflicts, array $products, string $currentProductId = '', array $supportArticles = []): string {
        $historyLines = [];
        foreach (array_slice($history, -6) as $turn) {
            if (!is_array($turn)) {
                continue;
            }
            $role = trim((string)($turn['role'] ?? 'user')) === 'assistant' ? 'AI' : 'Khach';
            $content = trim((string)($turn['content'] ?? ''));
            if ($content === '') {
                continue;
            }
            $historyLines[] = $role . ': ' . $content;
        }

        $profileSummary = [
            'customer_id' => (int)($profile['customer_id'] ?? 0),
            'email' => (string)($profile['email'] ?? ''),
            'skin_type' => (string)($profile['skin_type'] ?? ''),
            'concerns' => array_values($profile['concerns'] ?? []),
            'avoid_ingredients' => array_values($profile['avoid_ingredients'] ?? []),
            'budget' => (int)($profile['budget'] ?? 0),
            'updated_at' => $profile['updated_at'] ?? null,
            'created_at' => $profile['created_at'] ?? null,
            'sensitivity' => (string)($profile['sensitivity'] ?? ''),
        ];

        $payload = [
            'system_role' => 'Ban la AI Agent cua SkinSyntax. Nhiem vu: phan tich thanh phan, truy xuat du lieu that tu cua hang, phat hien conflict trong gio hang, va tra loi bang tieng Viet ro rang. Chi duoc dua vao du lieu context ben duoi; neu thieu du lieu hay noi ro la can kiem tra them. Tuyet doi khong bịa thông tin.',
            'customer_question' => $message,
            'current_product_id' => $currentProductId,
            'conversation_history' => $historyLines,
            'customer_profile' => $profileSummary,
            'cart_items' => $cartItems,
            'cart_conflicts' => $conflicts,
            'retrieved_products' => $products,
            'response_requirements' => [
                'Neu co conflict trong gio hang, phai canh bao som o dau cau tra loi.',
                'Tuyet doi chi su dung cac san pham thuc te trong danh sach `retrieved_products` (ket qua tu Hybrid Search & Reranked thuc te cua cua hang) de dua vao routine hoac de xuat, khong duoc tu bia ra san pham khac ngoai cua hang.',
                'Khi nguoi dung hoi routine skincare, hay dung chinh cac san pham thich hop trong `retrieved_products` de thiet ke mot chu trinh skincare chi tiet cho ho.',
                'Neu khach hoi retinol ma ho so da dang mun viem, rat de nhay cam, bong troc/do rat, hay noi ro rang shop co the co san pham retinol nhung chua khuyen mua ngay cho tinh trang hien tai; giai thich ly do bang giong tu van tu nhien, khong noi sai la he thong khong co retinol.',
                'Khong copy nguyen van mo ta san pham dai dong. Neu can nhac san pham, chi tom tat 1 y chinh ngan gon.',
                'Neu khong du du lieu, noi ro gioi han thay vi doan.',
                'Tra loi chi tiet, co cau truc, su dung bullet point va chu trinh ro rang, khong gioi han so doan van.',
            ],
        ];

        // Khóa duy nhất do Bước 04 thêm; danh sách rỗng -> payload giống hệt trước đây.
        $payload = SupportKnowledge::withSupportArticles($payload, $supportArticles);

        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $message;
    }

    private function buildAiAssistantFallback(string $message, array $conflicts, array $products, array $profile = []): string {
        $commonAnswer = $this->buildAiCommonKnowledgeResponse($message, $profile);
        if ($commonAnswer !== null) {
            return $commonAnswer;
        }

        $intent = $this->detectAiIntent($message);
        $lines = [];

        if ($intent === 'greeting') {
            $lines[] = 'Xin chào, mình là SkinSyntax AI.';
            $lines[] = 'Mình có thể hỗ trợ phân tích thành phần, kiểm tra giỏ hàng và gợi ý sản phẩm theo nhu cầu da.';
            return implode("\n", $lines);
        }

        if ($intent === 'cart_conflict') {
            if (empty($conflicts)) {
                $lines[] = 'Mình chưa phát hiện cặp hoạt chất xung đột rõ ràng trong giỏ hàng hiện tại dựa trên dữ liệu thành phần đang có.';
                $lines[] = 'Nếu routine có treatment mạnh, bạn vẫn nên giãn tần suất và theo dõi phản ứng của da.';
            } else {
                $lines[] = 'Mình đã quét giỏ hàng và thấy một số cặp cần lưu ý:';
                foreach (array_slice($conflicts, 0, 3) as $conflict) {
                    $lines[] = '- ' . $conflict['product_a'] . ' + ' . $conflict['product_b'] . ': ' . $conflict['warning'];
                    $lines[] = '  Gợi ý: ' . $conflict['recommendation'];
                }
            }

            if (!empty($products)) {
                $lines[] = 'Mình cũng đã ghim vài sản phẩm liên quan ở phần dữ liệu truy xuất bên dưới để bạn đối chiếu nhanh.';
            }

            return implode("\n", $lines);
        }

        if ($intent === 'ingredient_analysis') {
            $lines[] = 'AI đang tạm chuyển sang chế độ tư vấn nội bộ, nhưng mình vẫn có thể hỗ trợ theo nguyên tắc skincare an toàn.';
            if (!empty($products)) {
                $lines[] = 'Mình đã tìm thấy một số sản phẩm hoặc dữ liệu thành phần liên quan ở phần bên dưới.';
                $lines[] = 'Bạn có thể hỏi rõ hơn tên hoạt chất hoặc tên sản phẩm để mình tập trung vào công dụng, độ kích ứng và cách phối routine.';
            } else {
                return $this->buildGenericIngredientSafetyGuidance();
            }
            return implode("\n", $lines);
        }

        if ($intent === 'product_recommendation') {
            if (!empty($products)) {
                $lines[] = 'Mình đã tìm thấy vài sản phẩm liên quan với nhu cầu bạn đang hỏi.';
                $lines[] = 'Mình chỉ ghim danh sách ngắn ở bên dưới để bạn đối chiếu nhanh, không lặp lại toàn bộ mô tả dài.';
                $lines[] = 'Nếu muốn, bạn có thể hỏi tiếp: sản phẩm nào hợp da dầu mụn hơn, hoặc nên dùng sáng hay tối.';
            } else {
                $lines[] = 'Mình chưa lấy ra được sản phẩm thật sự sát với nhu cầu này từ dữ liệu hiện tại.';
                $lines[] = 'Bạn hãy nói rõ hơn loại da, vấn đề da và mức ngân sách để mình truy xuất chính xác hơn.';
            }
            return implode("\n", $lines);
        }

        $lines[] = 'AI đang tạm chuyển sang chế độ dự phòng của SkinSyntax để hỗ trợ bạn.';
        if (!empty($products)) {
            $lines[] = 'Mình đã truy xuất được ' . count($products) . ' sản phẩm liên quan ở phần bên dưới.';
        }
        if (!empty($conflicts)) {
            $lines[] = 'Giỏ hàng hiện cũng có cảnh báo conflict cần lưu ý.';
        }
        $lines[] = 'Bạn có thể hỏi cụ thể hơn về thành phần, loại da hoặc yêu cầu mình kiểm tra routine hiện tại.';

        return implode("\n", $lines);
    }

    private function resolveAiFallbackMeta(array $response, ?array $decodedBody = null): array {
        $status = (int)($response['status'] ?? 0);
        $errorText = strtolower(trim((string)($response['error'] ?? '')));
        $bodyError = strtolower(trim((string)($decodedBody['error'] ?? $decodedBody['message'] ?? '')));
        $combined = trim($errorText . ' ' . $bodyError);

        if ($status === 429 || strpos($combined, 'quota exceeded') !== false || strpos($combined, 'rate limit') !== false || strpos($combined, 'retry in') !== false) {
            return [
                'reason' => 'quota',
                'status_message' => 'AI đang dùng chế độ nội bộ vì quota Gemini tạm chạm giới hạn.',
                'fallback_note' => 'Phản hồi nội bộ do quota AI tạm đạt giới hạn',
            ];
        }

        return [
            'reason' => 'service_unavailable',
            'status_message' => 'Đang dùng dữ liệu dự phòng do AI service chưa phản hồi.',
            'fallback_note' => 'Phản hồi dự phòng từ dữ liệu hệ thống',
        ];
    }

    public function aiChatAssistant(): void {
        $phpStart = microtime(true);
        header('Content-Type: application/json; charset=utf-8');
        @set_time_limit(120);
        @ini_set('max_execution_time', '120');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['ok' => false, 'message' => 'Method not allowed.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $raw = file_get_contents('php://input');
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Payload không hợp lệ.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $message = trim((string)($data['message'] ?? ''));
        $history = is_array($data['history'] ?? null) ? $data['history'] : [];
        $currentProductId = isset($data['current_product_id']) ? trim((string)$data['current_product_id']) : '';
        $conversationId = isset($data['conversation_id']) ? trim((string)$data['conversation_id']) : '';

        if ($message === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Vui lòng nhập nội dung cần hỏi AI.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }
        if (mb_strlen($message, 'UTF-8') > 2000) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Tin nhắn phải có từ 1 đến 2000 ký tự.', 'error' => 'Tin nhắn phải có từ 1 đến 2000 ký tự.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $user = current_user() ?? [];
        require_once __DIR__ . '/../services/StorePolicyResponder.php';
        try {
            $policyReply = (new StorePolicyResponder($this->pdo))->reply($message, BASE_URL, $user ?: null, current_role());
            if ($policyReply !== null) {
                $policyReply['conversation_id'] = $conversationId !== '' ? $conversationId : null;
                echo json_encode($policyReply, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return;
            }
        } catch (Throwable $policyError) {
            error_log('Store policy lookup unavailable: ' . get_class($policyError));
            if (preg_match('/(?:đơn|hoàn|hủy|đổi trả|seal|voucher|\bxu\b)/iu',$message)) {
                echo json_encode(['ok'=>true,'answer'=>'Chưa tra cứu được thông tin chính sách hoặc đơn hàng đã xác minh. Vui lòng liên hệ nhân viên qua Trung tâm trợ giúp.',
                    'products'=>[],'conflicts'=>[],'intent_mode'=>'STORE_SUPPORT','pipeline_mode'=>'policy_unavailable'],JSON_UNESCAPED_UNICODE);
                return;
            }
        }
        $email = trim((string)($user['email'] ?? ''));
        $profile = $email !== '' ? ($this->buildRecommendationProfile($email) ?? []) : [];
        $isRoutineRequest = $this->isAiRoutineRequest($message);

        if ($this->isGreetingMessage($message)) {
            $payload = [
                'ok' => true,
                'answer' => $this->buildDefaultGreetingResponse($profile),
                'conflicts' => [],
                'products' => [],
                'fallback' => false,
            ];
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        // Cart reads and explicit purchase requests are answered by the PHP BFF
        // before Flask, so product offers stay session-bound and the cart is
        // never changed. Policy questions keep going to the Flask STORE_SUPPORT
        // branch below (LLM answer with fact check, canned answer as fallback).
        try {
            $isShopRequest = PurchaseIntent::isCartRequest($message) || PurchaseIntent::parse($message) !== null;
            $shopReply = $isShopRequest ? (new ShopAssistantController($this->pdo))->reply($message) : null;
            if (is_array($shopReply)) {
                $shopReply['conversation_id'] = $conversationId !== '' ? $conversationId : null;
                $shopReply['pipeline_mode'] = $shopReply['pipeline_mode'] ?? 'php_store_assistance';
                $shopReply['intent_mode'] = $shopReply['intent_mode'] ?? ($shopReply['commerce']['stage'] ?? 'STORE_SUPPORT');
                echo json_encode($shopReply, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return;
            }
        } catch (Throwable $shopError) {
            // A catalog/support failure must not take down the existing AI path.
            error_log('[STORE_SUPPORT] preflight_unavailable ' . get_class($shopError));
        }

        // Bài hỗ trợ cửa hàng liên quan (rank MỘT lần, chạy trước cache để quyết định bỏ qua cache).
        // Lỗi đọc kho -> bỏ qua, luồng cũ chạy tiếp.
        $supportKnowledge = null;
        $supportRanked = [];
        $supportArticles = [];
        try {
            $rankStart = microtime(true);
            $supportKnowledge = new SupportKnowledge();
            $supportRanked = $supportKnowledge->rank($message, 3, BASE_URL);
            $supportArticles = $supportKnowledge->toChatContext($supportRanked, $message);
            if ($supportRanked !== []) {
                error_log(sprintf('[STORE_SUPPORT] rank slug=%s score=%.2f n=%d ms=%.1f', $supportRanked[0]['article']['slug'], $supportRanked[0]['score'], count($supportRanked), (microtime(true) - $rankStart) * 1000));
            }
        } catch (Throwable $supportError) {
            error_log('[STORE_SUPPORT] knowledge_unavailable');
            $supportKnowledge = null;
            $supportRanked = [];
            $supportArticles = [];
        }

        $bypassAiCache = $email !== '' || $history !== [] || $conversationId !== '' || $currentProductId !== ''
            || !empty($_SESSION['gio_hang']) || $isRoutineRequest
            || SupportKnowledge::shouldBypassChatCache($supportRanked);
        if (!$bypassAiCache) {
            $cachedPayload = $this->getCachedAiResponsePayload($message, $currentProductId);
            if ($cachedPayload !== null) {
                echo json_encode($cachedPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return;
            }
        }

        $cartItems = $this->buildAiCartContext();
        $conflicts = $this->detectCartIngredientConflicts($cartItems);

        // Check for brand mentions to automatically attach products
        $hasBrandMention = false;
        $commonBrands = ['cerave', 'bioderma', 'senka', 'cetaphil', 'b.o.m', 'bom', 'klairs', 'la roche', 'laroche', 'vichy', 'eucerin', 'neutrogena', 'loreal', 'l\'oreal', 'simple', 'innisfree', 'cosrx', 'some by mi', 'anessa', 'sunplay', 'skin1004', 'cocoon', 'hada labo', 'hadalabo'];
        $normalizedMsg = function_exists('mb_strtolower') ? mb_strtolower($message, 'UTF-8') : strtolower($message);
        foreach ($commonBrands as $brand) {
            if (str_contains($normalizedMsg, $brand)) {
                $hasBrandMention = true;
                break;
            }
        }

        $products = [];
        $seenProductIds = [];

        // 1. Fetch current product first if viewing a product detail page.
        // Routine requests use a dedicated, category-complete catalog query.
        if (!$isRoutineRequest && $currentProductId !== '') {
            $detail = $this->model->findById($currentProductId, true);
            if ($detail && is_array($detail)) {
                $formatted = [
                    'id' => (string)($detail['ma_san_pham'] ?? $currentProductId),
                    'name' => trim((string)($detail['ten_san_pham'] ?? '')),
                    'brand' => trim((string)($detail['thuong_hieu'] ?? '')),
                    'price' => (int)($detail['gia_ban'] ?? 0),
                    'market_price' => (int)($detail['gia_thi_truong'] ?? 0),
                    'gia_thi_truong' => (int)($detail['gia_thi_truong'] ?? 0),
                    'discount_percent' => (float)($detail['phan_tram_giam'] ?? 0),
                    'phan_tram_giam' => (float)($detail['phan_tram_giam'] ?? 0),
                    'savings' => (int)($detail['tien_tiet_kiem'] ?? 0),
                    'tien_tiet_kiem' => (int)($detail['tien_tiet_kiem'] ?? 0),
                    'image_url' => resolve_image_url(product_image_source($detail)),
                    'detail_url' => BASE_URL . '/index.php?r=chitiet&id=' . rawurlencode((string)($detail['ma_san_pham'] ?? $currentProductId)),
                    'description' => trim((string)($detail['mo_ta'] ?? '')),
                    'ingredients' => $this->extractIngredientSource($detail),
                    'summary' => trim((string)($detail['thanh_phan_chinh'] ?? '')),
                    'category' => trim((string)($detail['loai_san_pham'] ?? $detail['danh_muc_day_du'] ?? '')),
                    'loai_san_pham' => trim((string)($detail['loai_san_pham'] ?? $detail['danh_muc_day_du'] ?? '')),
                    'skin_type' => trim((string)($detail['loai_da'] ?? '')),
                    'loai_da' => trim((string)($detail['loai_da'] ?? '')),
                    'thanh_phan_chinh' => trim((string)($detail['thanh_phan_chinh'] ?? '')),
                    'thanh_phan_day_du' => trim((string)($detail['thanh_phan_day_du'] ?? '')),
                    'thanh_phan_full' => trim((string)($detail['thanh_phan_full'] ?? '')),
                    'thanh_phan_sach' => trim((string)($detail['thanh_phan_sach'] ?? '')),
                    'thanh_phan' => trim((string)($detail['thanh_phan'] ?? '')),
                ];
                $products[] = $formatted;
                $seenProductIds[(string)($detail['ma_san_pham'] ?? $currentProductId)] = true;
            }
        }

        // 2. Fetch products. A routine must be assembled from one product per
        // routine step; free-text search would let a popular category hide the
        // other required steps.
        if ($isRoutineRequest) {
            $products = $this->buildAiRoutineChatProducts($message, $profile);
            foreach ($products as $routineProduct) {
                $routineId = (string)($routineProduct['id'] ?? '');
                if ($routineId !== '') {
                    $seenProductIds[$routineId] = true;
                }
            }
        } elseif ($this->shouldAttachAiProducts($message, $conflicts) || $hasBrandMention || $currentProductId !== '') {
            $relevant = $this->buildAiRelevantProducts($message, 6);
            foreach ($relevant as $rSp) {
                $rId = (string)($rSp['id'] ?? '');
                if ($rId !== '' && !isset($seenProductIds[$rId])) {
                    $products[] = $rSp;
                    $seenProductIds[$rId] = true;
                }
            }
        }

        $products = array_slice($this->filterAiProductsForProfile(
            $this->filterAiProductsForMessage($message, $products),
            $profile
        ), 0, $isRoutineRequest ? 7 : 5);

        $endpoint = $this->getAiChatEndpoint();

        $payload = [
            'message' => $this->buildAiAssistantPrompt($message, $history, $profile, $cartItems, $conflicts, $products, $currentProductId, $supportArticles),
            'conversation_id' => $conversationId !== '' ? $conversationId : null,
            'user_email' => $email !== '' ? $email : null,
        ];

        // The Flask service persists the message before this controller
        // returns the catalog-grounded response. Pass the same routine data
        // through so reopening a saved conversation cannot resurrect an LLM
        // product list or total that was not shown to the customer.
        if ($isRoutineRequest) {
            $routinePersistProductIds = [];
            foreach ($products as $routineProduct) {
                $routineProductId = trim((string)($routineProduct['id'] ?? ''));
                if ($routineProductId !== '' && !in_array($routineProductId, $routinePersistProductIds, true)) {
                    $routinePersistProductIds[] = $routineProductId;
                }
            }
            $payload['catalog_persist_answer'] = $this->buildAiRoutineChatAnswer($profile, $products);
            $payload['catalog_persist_product_ids'] = $routinePersistProductIds;
        }

        $response = $this->postJsonRequest($endpoint, $payload, $this->getAiChatTimeout(), $this->agentTokenHeader($conversationId));
        $answer = '';
        $decoded = null;
        // U10: Flask answered from Neo4j graph tools (price/stock re-read from Mongo, answer checked against the
        // returned product ids). Its product list and wording are authoritative for this reply: the text heuristics
        // below (category/ingredient regex, generic "found products" sentence) must not rewrite or empty them.
        $graphTool = null;

        if ((int)($response['status'] ?? 0) >= 200 && (int)($response['status'] ?? 0) < 300) {
            $decoded = json_decode((string)($response['body'] ?? ''), true);
            $answer = $this->trimAiAnswer((string)($decoded['answer'] ?? ''));
            if (is_array($decoded) && isset($decoded['graph_tool']) && is_array($decoded['graph_tool'])) {
                $graphTool = $decoded['graph_tool'];
            }
            if (is_array($decoded) && is_array($decoded['products'] ?? null) && ($graphTool !== null || !empty($decoded['products']))) {
                $mapped = $this->mapHybridProductsForChatWidget($decoded['products']);
                if ($graphTool === null) {
                    $mapped = $this->filterAiProductsForMessage($message, $mapped);
                }
                $mapped = $this->filterAiProductsForProfile($mapped, $profile);
                if ($graphTool !== null || (!$isRoutineRequest && !empty($mapped))) {
                    $products = $mapped;
                }
            }
        } else {
            $decoded = json_decode((string)($response['body'] ?? ''), true);
        }

        // Flask lỗi/timeout/non-2xx và bài hỗ trợ đầu đủ chắc chắn -> trả bản soạn sẵn từ kho chính thức.
        $supportFallback = null;
        if (!$isRoutineRequest && $supportKnowledge !== null && SupportKnowledge::flaskFailed($response, is_array($decoded) ? $decoded : null)) {
            $supportFallback = $supportKnowledge->fallbackResponse($supportRanked, $message);
            if ($supportFallback !== null) {
                error_log(sprintf('[STORE_SUPPORT] flask_fallback slug=%s status=%d', $supportFallback['support_topic'], (int)($response['status'] ?? 0)));
            }
        }

        if ($isRoutineRequest) {
            // The routine text and its total must be generated from the same
            // catalog rows shown in the cards, never from an LLM estimate.
            $answer = $this->buildAiRoutineChatAnswer($profile, $products);
        } elseif ($answer === '') {
            $answer = 'Tôi đề xuất những sản phẩm này';
        } else {
            $answer = $this->trimAiAnswer($answer);
        }

        // Do not show a denial together with real products returned by the catalog.
        // This can happen when an LLM follows an old "no result" phrase from history.
        $isStoreSupportReply = SupportKnowledge::isStoreSupportReply(is_array($decoded) ? $decoded : null);
        if (!$isStoreSupportReply && $graphTool === null && !empty($products) && $this->aiAnswerDeniesAvailableProducts($answer)) {
            $answer = $this->buildAiAssistantFallback($message, $conflicts, $products, $profile);
        }

        // For explicit catalog searches, product cards are the source of
        // truth. Do not let the LLM mention a different product than the rows
        // returned by MongoDB (for example an unreturned brand or a wrong
        // product type); the cards already contain the grounded details.
        if (!$isStoreSupportReply && !$isRoutineRequest && $graphTool === null && $this->isAiProductDiscoveryRequest($message) && !empty($products)) {
            $answer = 'Mình đã tìm thấy các sản phẩm đúng nhóm bạn đang tìm trong catalog. Bạn có thể xem thành phần, giá và link chi tiết ở các thẻ bên dưới.';
        }

        $isFallback = $isRoutineRequest
            ? false
            : (($decoded && isset($decoded['fallback'])) ? (bool)$decoded['fallback'] : ($answer === 'Tôi đề xuất những sản phẩm này'));
        $fallbackReason = '';
        if ($decoded && isset($decoded['fallback_reason']) && $decoded['fallback_reason'] !== '') {
            $fallbackReason = (string)$decoded['fallback_reason'];
        } else if ((int)($response['status'] ?? 0) !== 200) {
            $fallbackReason = 'agent failed: APIStatusError';
        }
        $fallbackNote = ($decoded && isset($decoded['fallback_note'])) ? (string)$decoded['fallback_note'] : '';
        
        $pipelineMode = $isRoutineRequest
            ? 'Catalog-grounded routine'
            : (($decoded && isset($decoded['pipeline_mode'])) ? (string)$decoded['pipeline_mode'] : ($isFallback ? 'Agent -> Fallback' : 'Pipeline'));
        $queryType = $isRoutineRequest
            ? 'complex routine query'
            : (($decoded && isset($decoded['query_type'])) ? (string)$decoded['query_type'] : 'simple single-intent query');
        $intentMode = $isRoutineRequest
            ? 'PRODUCT_INQUIRY'
            : (($decoded && isset($decoded['intent_mode'])) ? (string)$decoded['intent_mode'] : 'PRODUCT_INQUIRY');
        $evalScores = ($decoded && isset($decoded['eval_scores'])) ? $decoded['eval_scores'] : [
            'ar' => 1.0,
            'gr' => 1.0,
            'cr' => 1.0
        ];

        $latency = round(microtime(true) - $phpStart, 2);

        $payload = [
            'ok' => true,
            'answer' => $answer,
            'conflicts' => $conflicts,
            'products' => $products,
            'fallback' => $isFallback,
            'fallback_reason' => $fallbackReason,
            'status_message' => $fallbackReason,
            'fallback_note' => $fallbackNote,
            'pipeline_mode' => $pipelineMode,
            'query_type' => $queryType,
            'intent_mode' => $intentMode,
            'eval_scores' => $evalScores,
            'latency' => $latency,
        ];

        if ($decoded && isset($decoded['conversation_id'])) {
            $payload['conversation_id'] = $decoded['conversation_id'];
        }
        if ($graphTool !== null) {
            $payload['graph_tool'] = $graphTool;
        }

        // Khóa mới cho STORE_SUPPORT (sources, suggested_questions, support_topic); khóa cũ không đổi.
        $payload = array_merge($payload, SupportKnowledge::flaskSupportFields(is_array($decoded) ? $decoded : null));

        if ($supportFallback !== null) {
            // Sản phẩm PHP tự gắn không liên quan câu hỏi chính sách; không cache để Flask hồi phục thì trả lời lại bằng LLM.
            $payload = array_merge($payload, $supportFallback, ['products' => []]);
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        if (!$bypassAiCache && !$isFallback && $products === [] && $conflicts === []
            && empty($payload['conversation_id']) && $answer !== 'Tôi đề xuất những sản phẩm này') {
            $this->storeAiResponsePayload($message, $payload, $currentProductId);
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function aiChatApi(): void {
        $this->aiChatAssistant();
    }

    public function aiChatStream(): void {
        $this->aiChatAssistant();
    }

    public function goiyApi(): void {
        $this->xulygoiy();
    }

    public function aiClearHistory(): void {
        $this->jsonResponse(['ok' => true, 'message' => 'Lịch sử đã được xóa.']);
    }

    public function aiEvalScore(): void {
        $this->jsonResponse(['ok' => true, 'score' => 1.0]);
    }

    public function aiLiveMetrics(): void {
        $this->jsonResponse(['ok' => true]);
    }

    private function getAiBaseUrl(): string {
        $endpoint = $this->getAiChatEndpoint();
        $parsed = parse_url($endpoint);
        $scheme = $parsed['scheme'] ?? 'http';
        $host = $parsed['host'] ?? '127.0.0.1';
        $port = $parsed['port'] ?? 5001;
        
        if (file_exists('/.dockerenv') && ($host === '127.0.0.1' || $host === 'localhost')) {
            $host = 'ai-service';
        }
        
        return "$scheme://$host:$port";
    }

    private function callFlaskService(string $method, string $path, array $payload = [], ?string $email = null): array {
        $baseUrl = $this->getAiBaseUrl();
        $url = $baseUrl . $path;
        
        $headers = [
            'Accept: application/json',
        ];
        $conversationId = isset($payload['conversation_id']) ? (string)$payload['conversation_id'] : '';
        if ($conversationId === '' && preg_match('#^/api/chat/conversations/([^/]+)$#', $path, $matches) === 1) {
            $conversationId = rawurldecode($matches[1]);
        }
        $agentTokenHeader = $this->agentTokenHeader($conversationId);
        if ($agentTokenHeader !== null) {
            $headers[] = $agentTokenHeader;
        }

        $body = '';
        if ($method === 'POST' || $method === 'PUT') {
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'Content-Length: ' . strlen($body);
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            if ($body !== '') {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            $responseBody = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            return [
                'status' => $status,
                'body' => (string)$responseBody,
                'error' => $error,
            ];
        }

        return [
            'status' => 0,
            'body' => '',
            'error' => 'cURL not available',
        ];
    }

    private function agentTokenHeader(?string $conversationId = null): ?string {
        if (!defined('CHAT_AGENT_TOKEN_SECRET') || CHAT_AGENT_TOKEN_SECRET === '') {
            return null;
        }
        $user = current_user() ?? [];
        if (!is_array($user) || !isset($user['id'], $user['email'])) {
            return null;
        }
        $email = trim((string)$user['email']);
        if ($email === '') {
            return null;
        }
        try {
            return 'X-Agent-Token: ' . ChatAgentToken::issue([
                'sub' => (string)$user['id'],
                'em' => $email,
                'sid' => (string)($conversationId ?? ''),
                'scope' => ['chat'],
                'auth_context' => $_SESSION['auth_context'] ?? null,
            ], CHAT_AGENT_TOKEN_SECRET);
        } catch (Throwable $e) {
            return null;
        }
    }

    public function getConversations(): void {
        header('Content-Type: application/json; charset=utf-8');
        $user = current_user() ?? [];
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '') {
            http_response_code(401);
            echo json_encode(['ok' => false, 'message' => 'Unauthorized'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $response = $this->callFlaskService('GET', '/api/chat/conversations', [], $email);
        http_response_code($response['status'] >= 200 && $response['status'] < 300 ? $response['status'] : 500);
        echo $response['body'] !== '' ? $response['body'] : json_encode(['ok' => false, 'message' => $response['error']]);
    }

    public function getConversationMessages(): void {
        header('Content-Type: application/json; charset=utf-8');
        $user = current_user() ?? [];
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '') {
            http_response_code(401);
            echo json_encode(['ok' => false, 'message' => 'Unauthorized'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $id = trim((string)($_GET['conversation_id'] ?? ''));
        if ($id === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Thiếu mã cuộc trò chuyện.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $response = $this->callFlaskService('GET', '/api/chat/conversations/' . rawurlencode($id), [], $email);
        http_response_code($response['status'] >= 200 && $response['status'] < 300 ? $response['status'] : 500);
        $body = $response['body'];
        if ($body !== '' && $response['status'] >= 200 && $response['status'] < 300) {
            $body = $this->presentLabelScansInHistory($body);
        }
        echo $body !== '' ? $body : json_encode(['ok' => false, 'message' => $response['error']]);
    }

    /** Dựng lại thẻ quét nhãn trong lịch sử qua presenter (giá/hiển thị mới); lỗi bất kỳ -> trả nguyên body Flask. */
    private function presentLabelScansInHistory(string $body): string {
        try {
            $data = json_decode($body, true);
            $messages = is_array($data) ? ($data['conversation']['messages'] ?? null) : null;
            if (!is_array($messages) || strpos($body, '"label_scan"') === false) {
                return $body;
            }
            require_once __DIR__ . '/../services/SearchRecommendClient.php';
            require_once __DIR__ . '/../services/LabelScanPresenter.php';
            $lookup = function (array $ids): array {
                try {
                    return $this->model->findVisibleByIds($ids);
                } catch (Throwable $e) {
                    error_log('[LABEL_SCAN] history product lookup failed: ' . get_class($e));
                    return [];
                }
            };
            $data['conversation']['messages'] = LabelScanPresenter::presentHistory(
                $messages,
                ['SearchRecommendClient', 'validateLabelResponse'],
                $lookup
            );
            $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return is_string($encoded) ? $encoded : $body;
        } catch (Throwable $e) {
            return $body;
        }
    }

    public function createConversation(): void {
        header('Content-Type: application/json; charset=utf-8');
        $user = current_user() ?? [];
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '') {
            http_response_code(401);
            echo json_encode(['ok' => false, 'message' => 'Unauthorized'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $response = $this->callFlaskService('POST', '/api/chat/conversations', [], $email);
        http_response_code($response['status'] >= 200 && $response['status'] < 300 ? $response['status'] : 500);
        echo $response['body'] !== '' ? $response['body'] : json_encode(['ok' => false, 'message' => $response['error']]);
    }

    public function deleteConversation(): void {
        header('Content-Type: application/json; charset=utf-8');
        $user = current_user() ?? [];
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '') {
            http_response_code(401);
            echo json_encode(['ok' => false, 'message' => 'Unauthorized'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $id = trim((string)($_GET['conversation_id'] ?? ''));
        if ($id === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Thiếu mã cuộc trò chuyện.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $response = $this->callFlaskService('DELETE', '/api/chat/conversations/' . rawurlencode($id), [], $email);
        http_response_code($response['status'] >= 200 && $response['status'] < 300 ? $response['status'] : 500);
        echo $response['body'] !== '' ? $response['body'] : json_encode(['ok' => false, 'message' => $response['error']]);
    }

    private function postJsonRequest(string $url, array $payload, int $timeout = 20, ?string $agentTokenHeader = null): array {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            return [
                'status' => 0,
                'body' => '',
                'error' => 'JSON encoding failed.',
            ];
        }

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'Content-Length: ' . strlen($body),
        ];
        if ($agentTokenHeader !== null) {
            $headers[] = $agentTokenHeader;
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_TIMEOUT, max(3, $timeout));
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            if (defined('CURL_IPRESOLVE_V4')) {
                curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            }
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            $responseBody = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($status < 200 || $status >= 300) {
                error_log("[AI_CHAT] postJsonRequest failed for URL: {$url} with status: {$status}, error: {$error}");
            }

            return [
                'status' => $status,
                'body' => (string)$responseBody,
                'error' => $error,
            ];
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => max(3, $timeout),
            ],
        ]);

        $responseBody = @file_get_contents($url, false, $context);
        $status = 0;
        foreach (($http_response_header ?? []) as $line) {
            if (preg_match('#HTTP/\S+\s+(\d{3})#', $line, $matches)) {
                $status = (int)$matches[1];
                break;
            }
        }

        return [
            'status' => $status,
            'body' => (string)$responseBody,
            'error' => '',
        ];
    }

    private const GOIY_ROUTINE_CACHE_TTL = 600;
    private const GOIY_ROUTINE_ALTERNATIVES = 3;

    private function fetchLlamaIndexRecommendations(array $profile, array $sessionUser): array {
        // Trang goiy dùng engine content-based PHP làm nguồn chính: chấm điểm toàn bộ sản phẩm
        // thuộc các bước routine (~1.1k) và trả kèm lựa chọn thay thế cho từng bước.
        // /api/recommend/profile của AI service chạy cả LLM (~10s) trong khi trang không hiển thị
        // câu trả lời, nên chỉ gọi đồng bộ khi bật AI_GOIY_SYNC_AI=1. Khi bật, sản phẩm AI chọn
        // đứng trước (làm sản phẩm chính), engine PHP lấp các bước còn thiếu và phần thay thế.
        $syncAi = $this->isGoiySyncAiEnabled();
        require_once __DIR__ . '/../services/StorefrontLoadingShell.php';
        $catalogRevision = StorefrontLoadingShell::catalogRevision();
        // Include every ranking/explanation input, account and current catalog.
        // The former subset omitted age/gender, profile id and consultation preferences.
        $cacheKey = self::goiyRoutineCacheKey($profile, $sessionUser, $syncAi, $catalogRevision);
        $cached = $_SESSION[$cacheKey] ?? null;
        if ($catalogRevision !== null && is_array($cached) && is_array($cached['result'] ?? null) && (int)($cached['created_at'] ?? 0) > time() - self::GOIY_ROUTINE_CACHE_TTL) {
            return $cached['result'];
        }

        $contentProducts = [];
        $contentFailed = false;
        try {
            $contentProducts = $this->buildContentBasedRoutineProducts($profile);
        } catch (Throwable $e) {
            $contentFailed = true;
            error_log('goiy content-based routine error: ' . $e->getMessage());
        }

        $aiResult = $syncAi ? $this->fetchAiRoutineProducts($profile, $sessionUser) : ['products' => [], 'answer_text' => ''];

        $products = [];
        $seenIds = [];
        foreach (array_merge($aiResult['products'], $contentProducts) as $product) {
            $id = (string)($product['id'] ?? '');
            if ($id === '' || isset($seenIds[$id])) {
                continue;
            }
            $seenIds[$id] = true;
            $products[] = $product;
        }

        if (!$products && !$contentFailed) {
            // Hồ sơ hợp lệ nhưng không có sản phẩm phù hợp (ví dụ ngân sách quá thấp): không phải lỗi dịch vụ.
            return [
                'ok' => true,
                'source' => 'content_based',
                'answer_text' => '',
                'products' => [],
                'candidate_count' => $this->goiYModel->lastScoredCount(),
            ];
        }

        if (!$products) {
            return [
                'ok' => false,
                'message' => 'Hiện chưa thể tải gợi ý sản phẩm cá nhân hóa. Vui lòng thử lại sau.',
                'answer_text' => '',
                'products' => [],
            ];
        }

        $skinTypeStr = !empty($profile['skin_type']) ? $profile['skin_type'] : 'làn da';
        $result = [
            'ok' => true,
            'source' => $aiResult['products'] ? 'langchain_rag+content_based' : 'content_based',
            'answer_text' => $aiResult['answer_text'] !== ''
                ? $aiResult['answer_text']
                : "SkinSyntax đã phân tích hồ sơ da ({$skinTypeStr}) và lựa chọn chu trình sản phẩm phù hợp nhất dành cho bạn bên dưới.",
            'products' => $products,
            'candidate_count' => $this->goiYModel->lastScoredCount(),
        ];
        if (($profile['profile_source'] ?? '') === 'temporary_checkin') {
            SkinConsultationSession::setGeneratedRoutine($sessionUser, [
                'source' => $result['source'],
                'product_ids' => array_values(array_unique(array_filter(array_map(
                    static fn(array $product): string => trim((string)($product['id'] ?? '')),
                    $products
                )))),
                'generated_at' => time(),
            ]);
        }
        if ($catalogRevision !== null && session_status() === PHP_SESSION_ACTIVE) {
            foreach (array_keys($_SESSION) as $key) {
                if (is_string($key) && str_starts_with($key, 'goiy_routine_') && $key !== $cacheKey) unset($_SESSION[$key]);
            }
            $_SESSION[$cacheKey] = ['created_at' => time(), 'result' => $result];
        }
        return $result;
    }

    private static function goiyRoutineCacheKey(array $profile, array $sessionUser, bool $syncAi, ?int $revision): string {
        return 'goiy_routine_' . hash('sha256', serialize([
            'fit_explanation_v2', $profile, $sessionUser['id'] ?? '', $sessionUser['email'] ?? '',
            $sessionUser['role'] ?? '', $syncAi, $revision,
        ]));
    }

    private function isGoiySyncAiEnabled(): bool {
        $value = function_exists('ss_env') ? ss_env('AI_GOIY_SYNC_AI', '0') : (getenv('AI_GOIY_SYNC_AI') ?: '0');
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function buildContentBasedRoutineProducts(array $profile): array {
        $avoid = $profile['avoid_ingredients'] ?? '';
        $rows = $this->goiYModel->recommendFromPost([
            'skin_type' => $profile['skin_type'] ?? '',
            'concerns' => $profile['concerns'] ?? [],
            'goal' => $profile['goal'] ?? '',
            'avoid_ingredients' => is_array($avoid) ? implode(', ', $avoid) : (string)$avoid,
            'budget' => $profile['budget'] ?? null,
            'gioi_tinh' => $profile['gioi_tinh'] ?? '',
            'nam_sinh' => $profile['nam_sinh'] ?? '',
            'is_routine' => true,
            'routine_alternatives' => self::GOIY_ROUTINE_ALTERNATIVES,
            'query_text' => $profile['user_query'] ?? '',
        ], count(SkincareProductClassifier::ROUTINE_STEPS) * (1 + self::GOIY_ROUTINE_ALTERNATIVES));

        $products = [];
        foreach ($rows as $row) {
            if (is_array($row) && !SkincareProductClassifier::isNonFacial($row)) {
                $products[] = $this->formatGoiyRoutineProduct($row, $profile);
            }
        }
        return $products;
    }

    private function fetchAiRoutineProducts(array $profile, array $sessionUser): array {
        $empty = ['products' => [], 'answer_text' => ''];
        $endpoint = $this->getLlamaIndexRecommendationEndpoint();
        if ($endpoint === '') {
            return $empty;
        }

        $customerId = (int)($profile['customer_id'] ?? 0);
        $response = $this->postJsonRequest($endpoint, [
            'user_id' => $customerId > 0 ? $customerId : (int)($sessionUser['id'] ?? 0),
            'email' => trim((string)($sessionUser['email'] ?? '')),
            'session_user_id' => (int)($sessionUser['id'] ?? 0),
            'user_profile' => $profile,
        ], $this->getLlamaIndexRecommendationTimeout());
        $status = (int)($response['status'] ?? 0);
        $decoded = $status >= 200 && $status < 300 ? json_decode((string)($response['body'] ?? ''), true) : null;
        if (!is_array($decoded) || empty($decoded['ok'])) {
            return $empty;
        }

        $products = [];
        foreach ($decoded['recommendations'] ?? $decoded['products'] ?? [] as $row) {
            if (!is_array($row) || SkincareProductClassifier::isNonFacial($row)) {
                continue;
            }
            // Chạy candidate qua CompatibilityEngine chuẩn hóa của PHP để điểm/lý do đồng nhất với engine chính.
            $compat = $this->goiYModel->evaluateCompatibility($row, $profile);
            $row['retrieval_score'] = (float)($row['retrieval_score'] ?? $row['_rank_score'] ?? $row['score'] ?? 0.0);
            $row = array_merge($row, [
                'raw_compatibility_score' => $compat['raw_compatibility_score'],
                'compatibility_score' => $compat['compatibility_score'],
                'data_coverage' => $compat['data_coverage'],
                'data_status' => $compat['data_status'],
                'reasons' => $compat['reasons'],
                'personalization_reasons' => $compat['personalization_reasons'],
                'warnings' => $compat['warnings'],
                'evidence' => $compat['evidence'],
                'routine_role' => 'primary',
            ]);
            $products[] = $this->formatGoiyRoutineProduct($row, $profile);
        }

        return ['products' => $products, 'answer_text' => trim((string)($decoded['answer_text'] ?? ''))];
    }

    private function formatGoiyRoutineProduct(array $row, array $profile = []): array {
        $row['id'] = (string)($row['id'] ?? $row['product_id'] ?? $row['ma_san_pham'] ?? '');
        $row['image_url'] = resolve_image_url(product_image_source($row));
        $row['routine_step'] = (string)($row['routine_step'] ?? '') ?: SkincareProductClassifier::routineStep($row);
        $row['original_price'] = (int)($row['original_price'] ?? $row['gia_thi_truong'] ?? 0);
        // Gán key tương thích ngược cho template.
        $row['match_percent'] = $row['compatibility_score'] ?? null;
        $row['fit_status'] = $row['data_status'] ?? 'insufficient';

        // Khối "Kiểm tra an toàn" chỉ nên báo cảnh báo an toàn thật (thành phần cần tránh,
        // da nhạy cảm). Ghi chú độ phù hợp như "chưa thấy thông tin loại da" chuyển sang fit_notes.
        $warnings = array_values(array_filter(array_map('strval', is_array($row['warnings'] ?? null) ? $row['warnings'] : [])));
        $isSafety = static fn(string $warning): bool => preg_match('/thành phần bạn muốn tránh|Da bạn nhạy cảm/u', $warning) === 1;
        $row['warnings'] = array_values(array_filter($warnings, $isSafety));
        $row['fit_notes'] = array_values(array_filter($warnings, static fn(string $warning): bool => !$isSafety($warning)));

        $reasons = array_merge(
            is_array($row['reasons'] ?? null) ? $row['reasons'] : [],
            is_array($row['personalization_reasons'] ?? null) ? $row['personalization_reasons'] : []
        );
        $row['why_this_product'] = trim(implode(' ', array_slice(array_values(array_unique(array_filter(array_map('strval', $reasons)))), 0, 3)));

        // Lời giải thích Tình trạng -> Vấn đề -> Giải pháp cần evidence/mo_ta/thanh_phan_day_du nên dựng trước khi xoá.
        $row['fit_explanation'] = $this->getRecommendationExplainer()->explain($profile, $row);

        $ownedIds = array_values(array_map('strval', (array)($profile['owned_product_ids'] ?? [])));
        $row['already_owned'] = $row['id'] !== '' && in_array((string)$row['id'], $ownedIds, true);
        $row['usage_note'] = trim((string)($row['hdsd'] ?? ''));
        if ($row['usage_note'] === '') {
            $row['usage_note'] = $this->routineUsageNote((string)$row['routine_step']);
        }

        // Trường dài không dùng ở giao diện; bỏ để kết quả cache trong session gọn.
        unset($row['mo_ta'], $row['hdsd'], $row['thanh_phan_day_du'], $row['thanh_phan_full'], $row['evidence']);
        return $row;
    }

    private function routineUsageNote(string $step): string {
        return match ($step) {
            'remover' => 'Cách dùng gợi ý: dùng vào buổi tối khi cần làm sạch lớp chống nắng hoặc trang điểm, rồi rửa lại theo hướng dẫn trên nhãn.',
            'cleanser' => 'Cách dùng gợi ý: làm ướt da, massage nhẹ lượng vừa đủ và rửa sạch; ưu tiên làm theo hướng dẫn trên nhãn sản phẩm.',
            'toner' => 'Cách dùng gợi ý: dùng sau bước làm sạch theo cách ghi trên nhãn sản phẩm.',
            'treatment', 'spot_treatment' => 'Cách dùng gợi ý: dùng theo hướng dẫn trên nhãn và theo dõi phản ứng của da; không tự tăng tần suất khi chưa có cơ sở.',
            'moisturizer' => 'Cách dùng gợi ý: thoa lượng vừa đủ sau bước làm sạch hoặc treatment theo routine của bạn.',
            'sunscreen' => 'Cách dùng gợi ý: dùng ở bước cuối buổi sáng theo hướng dẫn trên nhãn; chọn sản phẩm có thông tin chống nắng rõ ràng.',
            default => 'Cách dùng gợi ý: xem hướng dẫn sử dụng trên nhãn sản phẩm trước khi dùng.',
        };
    }

    private function getRecommendationExplainer(): RecommendationExplainer {
        if ($this->recommendationExplainer === null) {
            $this->recommendationExplainer = new RecommendationExplainer($this->goiYModel);
        }
        return $this->recommendationExplainer;
    }

    private function buildRecommendationFallbackExplanation(array $profile, array $product): string {
        // Hàm này tạo câu giải thích tự nhiên khi AI service không trả được lời giải thích chi tiết.
        // Dữ liệu dùng để viết câu đều lấy từ sản phẩm trong MongoDB và hồ sơ người dùng, không bịa sản phẩm ngoài shop.
        $cleanText = static function ($value): string {
            // Chuẩn hóa một giá trị text đơn lẻ: ép về string và bỏ khoảng trắng thừa.
            $text = trim((string)$value);
            if ($text === '') {
                return '';
            }
            return $text;
        };

        $mapClean = static function ($items) use ($cleanText): array {
            // Chuẩn hóa một danh sách text, bỏ phần tử rỗng và bỏ trùng.
            if (!is_array($items)) {
                return [];
            }
            $out = [];
            foreach ($items as $item) {
                $v = $cleanText($item);
                if ($v !== '') {
                    $out[] = $v;
                }
            }
            return array_values(array_unique($out));
        };

        // Các mảng này được tạo từ model recommendation: vấn đề da khớp, thành phần chính, thành phần cần tránh, lý do chấm điểm.
        $concerns = $mapClean($product['matched_concerns'] ?? []);
        $keyIngredients = $mapClean($product['key_ingredients'] ?? []);
        $avoidHits = $mapClean($product['avoid_ingredient_hits'] ?? []);
        $reasons = $mapClean($product['reasons'] ?? []);

        // Tên sản phẩm dùng trong câu tư vấn. Nếu thiếu tên thì dùng câu mặc định.
        $name = $cleanText($product['ten_san_pham'] ?? '');
        if ($name === '') {
            $name = 'sản phẩm này';
        }

        // Câu người dùng nhập ở ô nhu cầu chi tiết, ví dụ "tui muốn mua sữa rửa mặt".
        $userQuery = $cleanText($profile['user_query'] ?? '');
        if (function_exists('mb_substr') && mb_strlen($userQuery, 'UTF-8') > 180) {
            // Giới hạn câu hỏi quá dài để phần giải thích không bị rối giao diện.
            $userQuery = mb_substr($userQuery, 0, 180, 'UTF-8') . '...';
        } elseif (strlen($userQuery) > 180) {
            $userQuery = substr($userQuery, 0, 180) . '...';
        }

        // Các thông tin hồ sơ dùng để giải thích vì sao sản phẩm phù hợp.
        $skin = $cleanText($profile['skin_type'] ?? '');
        $budget = (int)($profile['budget'] ?? 0);
        $price = (int)($product['gia_ban'] ?? 0);

        // Ghép từng mảnh câu thành một đoạn tư vấn giống người thật.
        $chunks = [];
        $chunks[] = 'Tui đọc lại mô tả của ' . $name . ' trong shop và thấy sản phẩm này khá khớp với nhu cầu bạn đang tìm.';
        if ($userQuery !== '') {
            $chunks[] = 'Bạn có ghi là "' . $userQuery . '", nên hệ thống ưu tiên các dòng có dữ liệu khớp với ý đó.';
        }
        if ($skin !== '') {
            $chunks[] = 'Hồ sơ da của bạn là ' . $skin . ', nên mình cân nhắc độ phù hợp với loại da này trước.';
        }
        if ($price > 0 && $budget > 0 && $price <= $budget) {
            // Nếu giá không vượt ngân sách thì nói rõ để người dùng hiểu vì sao được ưu tiên.
            $chunks[] = 'Giá khoảng ' . number_format($price, 0, ',', '.') . 'đ, nằm trong ngân sách bạn chọn.';
        } elseif ($price > 0) {
            // Nếu không có ngân sách hoặc vượt ngân sách thì vẫn báo giá để người dùng tự cân nhắc.
            $chunks[] = 'Giá khoảng ' . number_format($price, 0, ',', '.') . 'đ, bạn có thể cân nhắc thêm voucher nếu muốn tiết kiệm hơn.';
        }
        if (!empty($keyIngredients)) {
            $chunks[] = 'Thành phần nổi bật: ' . implode(', ', array_slice($keyIngredients, 0, 3)) . '.';
        }
        if (!empty($concerns)) {
            $chunks[] = 'Sản phẩm có tín hiệu liên quan đến vấn đề da: ' . implode(', ', array_slice($concerns, 0, 2)) . '.';
        }
        if (!empty($reasons)) {
            $chunks[] = implode(' ', array_slice($reasons, 0, 2));
        }
        if (!empty($avoidHits)) {
            // Cảnh báo nhẹ nếu sản phẩm có thành phần người dùng từng nhập là muốn tránh.
            $chunks[] = 'Lưu ý: sản phẩm có thành phần bạn muốn tránh (' . implode(', ', array_slice($avoidHits, 0, 3)) . '), nên đọc kỹ bảng thành phần trước khi dùng.';
        }

        // Trả về một chuỗi hoàn chỉnh để frontend hiển thị dưới mỗi sản phẩm.
        return trim(implode(' ', $chunks));
    }
    private function fetchAiRecommendationExplanations(array $profile, array $products): array {
        // Gửi hồ sơ người dùng + danh sách sản phẩm đã lọc sang AI để nhờ viết lời giải thích chi tiết hơn.
        // Nếu AI lỗi thì controller sẽ dùng buildRecommendationFallbackExplanation() ở trên.
        if (empty($products)) {
            return [
                'ok' => true,
                'items' => [],
                'message' => 'Không có sản phẩm để giải thích.',
            ];
        }

        // Payload chỉ gửi tối đa 5 sản phẩm để tiết kiệm token và tránh AI xử lý quá nhiều dữ liệu.
        $payload = [
            'user_profile' => [
                'gioi_tinh' => (string)($profile['gioi_tinh'] ?? ''),
                'nam_sinh' => (string)($profile['nam_sinh'] ?? ''),
                'skin_type' => (string)($profile['skin_type'] ?? ''),
                'concerns' => array_values($profile['concerns'] ?? []),
                'avoid_ingredients' => array_values($profile['avoid_ingredients'] ?? []),
                'budget' => (int)($profile['budget'] ?? 0),
                'sensitivity' => (string)($profile['sensitivity'] ?? ''),
                'user_query' => trim((string)($profile['user_query'] ?? '')),
            ],
            'products' => array_map(function (array $item): array {
                // Chuẩn hóa mỗi sản phẩm thành schema gọn cho AI: id, tên, giá, danh mục, mô tả, thành phần, lý do.
                return [
                    'id' => (string)($item['id'] ?? ''),
                    'name' => (string)($item['ten_san_pham'] ?? ''),
                    'brand' => (string)($item['thuong_hieu'] ?? ''),
                    'price' => (int)($item['gia_ban'] ?? 0),
                    'category' => (string)($item['danh_muc'] ?? ''),
                    'description' => (string)($item['mo_ta'] ?? ''),
                    'ingredients' => (string)($item['thanh_phan_chinh'] ?? $item['thanh_phan_day_du'] ?? ''),
                    'key_ingredients' => array_values($item['key_ingredients'] ?? []),
                    'reasons' => array_values($item['reasons'] ?? []),
                    'matched_concerns' => array_values($item['matched_concerns'] ?? []),
                    'avoid_ingredient_hits' => array_values($item['avoid_ingredient_hits'] ?? []),
                    'score' => (float)($item['score'] ?? 0),
                ];
            }, array_slice($products, 0, 5)),
        ];

        $endpoint = $this->getAiRecommendationEndpoint();
        if ($endpoint === '') {
            return [
                'ok' => false,
                'items' => [],
                'message' => 'AI recommendation endpoint chưa được cấu hình.',
            ];
        }

        $response = $this->postJsonRequest($endpoint, $payload, $this->getAiRecommendationTimeout());
        if ((int)($response['status'] ?? 0) < 200 || (int)($response['status'] ?? 0) >= 300) {
            return [
                'ok' => false,
                'items' => [],
                'message' => 'Không gọi được AI recommendation service.',
                'debug_status' => (int)($response['status'] ?? 0),
                'debug_error' => (string)($response['error'] ?? ''),
            ];
        }

        $decoded = json_decode((string)($response['body'] ?? ''), true);
        if (!is_array($decoded)) {
            return [
                'ok' => false,
                'items' => [],
                'message' => 'Phản hồi AI recommendation service không hợp lệ.',
            ];
        }

        $items = [];
        foreach (($decoded['recommendations'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $productId = trim((string)($row['product_id'] ?? ''));
            $explanation = trim((string)($row['llm_explanation'] ?? ''));
            if ($productId === '' || $explanation === '') {
                continue;
            }

            $items[$productId] = [
                'llm_explanation' => $explanation,
                'source' => trim((string)($row['source'] ?? 'llm')) ?: 'llm',
            ];
        }

        return [
            'ok' => !empty($decoded['status']) ? (string)$decoded['status'] === 'success' : !empty($items),
            'items' => $items,
            'message' => (string)($decoded['message'] ?? ''),
        ];
    }

    private function fetchAiHybridRecommendations(array $profile, string $queryText = ''): array {
        $endpoint = $this->getAiHybridRecommendationEndpoint();
        if ($endpoint === '') {
            return [
                'ok' => false,
                'items' => [],
                'summary' => '',
                'cached' => false,
                'message' => 'AI hybrid recommendation endpoint chưa được cấu hình.',
            ];
        }

        $queryText = trim($queryText);
        if ($queryText === '') {
            $segments = [];
            if (!empty($profile['skin_type'])) {
                $segments[] = 'Da ' . (string)$profile['skin_type'];
            }
            if (!empty($profile['concerns']) && is_array($profile['concerns'])) {
                $segments[] = 'quan tâm ' . implode(', ', array_slice($profile['concerns'], 0, 3));
            }
            if (!empty($profile['recent_keywords']) && is_array($profile['recent_keywords'])) {
                $segments[] = 'đang tìm ' . implode(', ', array_slice($profile['recent_keywords'], 0, 3));
            }
            if (!empty($profile['budget_label'])) {
                $segments[] = 'ngân sách ' . (string)$profile['budget_label'];
            }
            $queryText = implode('. ', $segments);
        }

        $interactionMode = 'chatbot';
        if (isset($profile['interaction_mode'])) {
            $mode = strtolower(trim((string)$profile['interaction_mode']));
            if ($mode === 'chatbot' || $mode === 'advisor') {
                $interactionMode = $mode;
            }
        }

        $payload = [
            'user_profile' => $profile,
            'query_text' => $queryText,
            'user_query' => $queryText,
            'interaction_mode' => $interactionMode,
        ];

        $response = $this->postJsonRequest($endpoint, $payload, $this->getAiHybridRecommendationTimeout());
        if ((int)($response['status'] ?? 0) < 200 || (int)($response['status'] ?? 0) >= 300) {
            return [
                'ok' => false,
                'items' => [],
                'summary' => '',
                'cached' => false,
                'message' => 'Không gọi được AI hybrid recommendation service.',
                'debug_status' => (int)($response['status'] ?? 0),
                'debug_error' => (string)($response['error'] ?? ''),
            ];
        }

        $decoded = json_decode((string)($response['body'] ?? ''), true);
        if (!is_array($decoded)) {
            return [
                'ok' => false,
                'items' => [],
                'summary' => '',
                'cached' => false,
                'message' => 'Phản hồi AI hybrid recommendation service không hợp lệ.',
            ];
        }

        $items = [];
        foreach (($decoded['products'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $row['image_url'] = resolve_image_url(product_image_source($row));
            $row['link_hinh_anh'] = (string)($row['image_url'] ?? '');
            $items[] = $row;
        }

        return [
            'ok' => ((string)($decoded['status'] ?? '') === 'success') || !empty($items),
            'items' => $items,
            'summary' => trim((string)($decoded['summary'] ?? '')),
            'cached' => !empty($decoded['cached']),
            'query' => trim((string)($decoded['query'] ?? $queryText)),
            'message' => trim((string)($decoded['message'] ?? '')),
        ];
    }

    private function sepayRequest(string $url): array {
        $baseHeaders = [
            'Accept: application/json',
            'Content-Type: application/json',
        ];
        $authHeaders = $this->getSePayAuthorizationHeaders();
        $attempts = [];

        if (function_exists('curl_init')) {
            foreach ($authHeaders as $authHeader) {
                $headers = array_merge($baseHeaders, [$authHeader]);
                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
                curl_setopt($ch, CURLOPT_TIMEOUT, 15);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                if (defined('CURL_SSLVERSION_TLSv1_2')) {
                    curl_setopt($ch, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
                }

                $body = curl_exec($ch);
                $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $error = curl_error($ch);
                curl_close($ch);

                $attempts[] = [
                    'auth' => stripos($authHeader, 'apikey ') !== false ? 'Apikey' : 'Bearer',
                    'status' => $status,
                    'error' => $error,
                ];

                if ($status >= 200 && $status < 300) {
                    return [
                        'status' => $status,
                        'body' => (string)$body,
                        'error' => $error,
                        'attempts' => $attempts,
                    ];
                }

                if ($status > 0 && !in_array($status, [401, 403], true)) {
                    return [
                        'status' => $status,
                        'body' => (string)$body,
                        'error' => $error,
                        'attempts' => $attempts,
                    ];
                }

                if ($status === 0 && $error !== '') {
                    return [
                        'status' => $status,
                        'body' => (string)$body,
                        'error' => $error,
                        'attempts' => $attempts,
                    ];
                }
            }
        }

        foreach ($authHeaders as $authHeader) {
            $headers = array_merge($baseHeaders, [$authHeader]);
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => implode("\r\n", $headers),
                    'ignore_errors' => true,
                    'timeout' => 15,
                ],
                'ssl' => [
                    'crypto_method' => defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')
                        ? STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT
                        : STREAM_CRYPTO_METHOD_TLS_CLIENT,
                ],
            ]);

            $body = @file_get_contents($url, false, $context);
            $status = 0;
            foreach (($http_response_header ?? []) as $line) {
                if (preg_match('#HTTP/\S+\s+(\d{3})#', $line, $matches)) {
                    $status = (int)$matches[1];
                    break;
                }
            }

            $attempts[] = [
                'auth' => stripos($authHeader, 'apikey ') !== false ? 'Apikey' : 'Bearer',
                'status' => $status,
                'error' => $body === false ? 'stream_request_failed' : '',
            ];

            if ($status >= 200 && $status < 300) {
                return [
                    'status' => $status,
                    'body' => (string)$body,
                    'error' => '',
                    'attempts' => $attempts,
                ];
            }

            if ($status > 0 && !in_array($status, [401, 403], true)) {
                return [
                    'status' => $status,
                    'body' => (string)$body,
                    'error' => '',
                    'attempts' => $attempts,
                ];
            }
        }

        $lastAttempt = !empty($attempts) ? $attempts[count($attempts) - 1] : [];

        return [
            'status' => (int)($lastAttempt['status'] ?? 0),
            'body' => '',
            'error' => (string)($lastAttempt['error'] ?? 'SePay request failed.'),
            'attempts' => $attempts,
        ];
    }

    private function resolveSePayFailureMessage(array $response): string {
        $status = (int)($response['status'] ?? 0);
        $error = strtolower(trim((string)($response['error'] ?? '')));

        if ($status === 0 || $status >= 500) {
            return 'Tạm thời chưa kết nối được. Hệ thống sẽ tự động thử lại.';
        }

        if (in_array($status, [401, 403], true)) {
            return 'SePay từ chối xác thực API. Hãy kiểm tra lại API token hoặc quyền User API trên tài khoản SePay.';
        }

        if (
            $status === 0
            && (
                strpos($error, 'ssl') !== false
                || strpos($error, 'tls') !== false
                || strpos($error, 'unexpected error occurred on a send') !== false
                || strpos($error, 'connection was closed') !== false
                || strpos($error, 'stream_request_failed') !== false
            )
        ) {
            return 'Máy chủ hiện không thiết lập được kết nối bảo mật TLS tới SePay. Nếu bạn đang chạy localhost/XAMPP, hãy ưu tiên webhook trên môi trường public hoặc kiểm tra tường lửa/chứng chỉ outbound.';
        }

        if ($status === 429) {
            return 'SePay đang giới hạn tần suất gọi API. Hãy đợi vài giây rồi thử lại.';
        }

        return 'Tạm thời chưa kết nối được. Hệ thống sẽ tự động thử lại.';
    }

    private function fetchSePayTransactionsForOrder(array $order): array {
        if (!$this->isSePayPollingEnabled()) {
            return [
                'ok' => false,
                'message' => 'SePay polling chưa được bật hoặc thiếu cấu hình.',
                'transactions' => [],
            ];
        }

        $params = [
            'account_number' => $this->getSePayAccountNumber(),
            'limit' => 30,
            'amount_in' => (int)($order['tong_tien'] ?? 0),
        ];

        $orderDate = trim((string)($order['ngay_dat'] ?? ''));
        $timestamp = $orderDate !== '' ? strtotime($orderDate) : false;
        if ($timestamp !== false) {
            $params['transaction_date_min'] = date('Y-m-d', $timestamp);
        }

        $url = 'https://my.sepay.vn/userapi/transactions/list?' . http_build_query($params);
        $response = $this->sepayRequest($url);

        if ((int)($response['status'] ?? 0) < 200 || (int)($response['status'] ?? 0) >= 300) {
            return [
                'ok' => false,
                'message' => $this->resolveSePayFailureMessage($response),
                'transactions' => [],
                'debug_status' => (int)($response['status'] ?? 0),
                'debug_error' => (string)($response['error'] ?? ''),
                'debug_attempts' => $response['attempts'] ?? [],
            ];
        }

        $payload = json_decode((string)($response['body'] ?? ''), true);
        if (!is_array($payload)) {
            return [
                'ok' => false,
                'message' => 'Phản hồi SePay API không hợp lệ.',
                'transactions' => [],
            ];
        }

        $transactions = $payload['transactions'] ?? [];
        if (!is_array($transactions)) {
            $transactions = [];
        }

        $normalized = [];
        foreach ($transactions as $item) {
            if (!is_array($item)) {
                continue;
            }

            $content = trim((string)($item['transaction_content'] ?? ''));
            $amount = (int)round((float)($item['amount_in'] ?? 0));
            $reference = trim((string)($item['reference_number'] ?? ''));
            $transactionId = trim((string)($item['id'] ?? ''));

            if ($content === '' || $amount <= 0) {
                continue;
            }

            $normalized[] = [
                'content' => $content,
                'amount' => $amount,
                'reference' => $reference !== '' ? $reference : $transactionId,
                'transaction_id' => $transactionId,
            ];
        }

        return [
            'ok' => true,
            'message' => 'Đã lấy giao dịch từ SePay.',
            'transactions' => $normalized,
        ];
    }

    private function getHeaderValue(string $name): string {
        $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return trim((string)($_SERVER[$serverKey] ?? ''));
    }

    private function isValidWebhookRequest(): bool {
        $secret = $this->getWebhookSecret();
        if ($secret === '') {
            return false;
        }

        $incoming = trim((string)($_GET['token'] ?? ''));
        if ($incoming === '') {
            $incoming = $this->getHeaderValue('X-Webhook-Secret');
        }
        if ($incoming === '') {
            $incoming = $this->getHeaderValue('Authorization');
            if (stripos($incoming, 'Bearer ') === 0) {
                $incoming = trim(substr($incoming, 7));
            } elseif (stripos($incoming, 'Apikey ') === 0) {
                $incoming = trim(substr($incoming, 7));
            }
        }

        return hash_equals($secret, $incoming);
    }

    private function normalizeWebhookTransactions(array $payload): array {
        $candidates = [];

        if (isset($payload['data']) && is_array($payload['data'])) {
            $candidates = $payload['data'];
        } elseif (isset($payload['transactions']) && is_array($payload['transactions'])) {
            $candidates = $payload['transactions'];
        } elseif (isset($payload['items']) && is_array($payload['items'])) {
            $candidates = $payload['items'];
        } else {
            $candidates = [$payload];
        }

        $normalized = [];
        foreach ($candidates as $item) {
            if (!is_array($item)) {
                continue;
            }

            $content = trim((string)(
                $item['description']
                ?? $item['content']
                ?? $item['transactionContent']
                ?? $item['remark']
                ?? $item['addDescription']
                ?? ''
            ));

            $amountRaw = $item['amount']
                ?? $item['transferAmount']
                ?? $item['creditAmount']
                ?? $item['transactionAmount']
                ?? 0;
            $amount = (int)preg_replace('/[^\d-]/', '', (string)$amountRaw);

            $transferType = strtolower(trim((string)($item['transferType'] ?? $item['type'] ?? $item['transactionType'] ?? '')));
            $reference = trim((string)(
                $item['referenceCode']
                ?? $item['reference']
                ?? $item['txnId']
                ?? $item['id']
                ?? ''
            ));

            if ($content === '' || $amount <= 0) {
                continue;
            }

            if ($transferType !== '' && !in_array($transferType, ['in', 'credit', 'incoming'], true)) {
                continue;
            }

            $normalized[] = [
                'content' => $content,
                'amount' => $amount,
                'reference' => $reference,
            ];
        }

        return $normalized;
    }

    private function extractOrderIdFromTransferContent(string $content): ?int {
        $content = strtoupper(trim($content));
        if ($content === '') {
            return null;
        }

        if (preg_match('/SKIN\s*HD\s*(\d{1,12})/i', $content, $matches)) {
            return (int)$matches[1];
        }

        return null;
    }

    public function chuandaithanhtoan() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        $selectedIds = $_POST['selected_items'] ?? [];
        if (!is_array($selectedIds)) {
            $selectedIds = [$selectedIds];
        }

        $cart = $_SESSION['gio_hang'] ?? [];
        $checkoutItems = [];

        foreach ($selectedIds as $idSp) {
            $idSp = trim((string)$idSp);
            if ($idSp === '') {
                continue;
            }

            if (!isset($cart[$idSp])) {
                continue;
            }

            $checkoutItems[$idSp] = max(1, (int)$cart[$idSp]);
        }

        if (empty($checkoutItems)) {
            set_flash('error', 'Vui lòng chọn sản phẩm để thanh toán.');
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        $_SESSION['checkout_items'] = $checkoutItems;
        unset($_SESSION['checkout_voucher'], $_SESSION['checkout_points'], $_SESSION['checkout_address_choice'], $_SESSION['checkout_new_receiver']);
        $_SESSION['checkout_payment_method'] = 'cod';
        redirect(BASE_URL . '/index.php?r=thanhtoan');
    }

    private function denyAdminCheckout(): bool {
        $role = current_role();
        if (in_array($role, ['admin', 'nhanvien'], true)) {
            set_flash('error', 'Tài khoản Quản trị / Nhân viên không được phép tự đặt hàng hoặc áp dụng voucher mua sắm để đảm bảo tính minh bạch.');
            redirect(BASE_URL . '/index.php?r=admin_dashboard');
            return true;
        }
        return false;
    }

    public function thanhtoan() {
        if (!is_logged_in()) {
            if (!empty($_SESSION['checkout_items']) && is_array($_SESSION['checkout_items'])) {
                $_SESSION['auth_return_route'] = 'thanhtoan';
            }
            set_flash('error', 'Vui lòng đăng nhập để thanh toán.');
            redirect(BASE_URL . '/index.php?r=dangnhap');
        }

        if ($this->denyAdminCheckout()) {
            return;
        }

        $checkoutItems = $_SESSION['checkout_items'] ?? [];
        if (empty($checkoutItems) || !is_array($checkoutItems)) {
            set_flash('error', 'Không có sản phẩm để thanh toán.');
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        $checkoutPreview = $this->buildCheckoutPreview($checkoutItems);
        if (!empty($checkoutPreview['stock_errors'])) {
            set_flash('error', (string)$checkoutPreview['stock_errors'][0]);
            redirect(BASE_URL . '/index.php?r=giohang');
        }
        $items = $checkoutPreview['items'];
        $subtotal = (int)($checkoutPreview['subtotal'] ?? 0);
        $_SESSION['checkout_preview_subtotal'] = $subtotal;

        if (empty($items)) {
            unset($_SESSION['checkout_items']);
            set_flash('error', 'Sản phẩm trong danh sách thanh toán không còn tồn tại.');
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        $user = current_user() ?? [];
        $tkModel = new TaiKhoan($this->pdo);
        $kh = $tkModel->getKhachHangByEmail((string)($user['email'] ?? ''));

        $appliedVoucher = $this->getAppliedVoucher($subtotal, true);
        $voucherDiscountAmount = (int)($appliedVoucher['discount'] ?? 0);
        $pointRedemption = $this->getAppliedPointsRedemption(max(0, $subtotal - $voucherDiscountAmount), $kh, true);
        $pointsDiscountAmount = (int)($pointRedemption['discount'] ?? 0);
        $discountAmount = $voucherDiscountAmount + $pointsDiscountAmount;
        $shippingFee = ShippingPolicy::fee($subtotal);
        $grandTotal = max(0, $subtotal - $discountAmount) + $shippingFee;
        $selectedPaymentMethod = $this->getSelectedCheckoutPaymentMethod();
        $hasMascotLiveLine = $this->checkoutHasMascotLiveLine($checkoutItems);
        if ($hasMascotLiveLine && $selectedPaymentMethod === 'vnpay') {
            $selectedPaymentMethod = 'cod';
        }
        $qrTransfer = $this->getQrTransferConfig();
        $transferPreview = null;
        if (!empty($qrTransfer['enabled'])) {
            $previewContent = 'SKINSYNTAX TAM GIU';
            $transferPreview = [
                'bank_name' => $qrTransfer['bank_name'] !== '' ? $qrTransfer['bank_name'] : $qrTransfer['bank_id'],
                'account_no' => $qrTransfer['account_no'],
                'account_name' => $qrTransfer['account_name'],
                'content' => $previewContent,
                'qr_url' => $this->buildVietQrUrl($grandTotal, $previewContent),
            ];
        }

        $defaultReceiver = $this->getDefaultCheckoutReceiver($kh, $user);
        $addressState = $this->getCheckoutAddressState($defaultReceiver);
        $receiver = $addressState['selected_receiver'];

        $this->render('thanhtoan', [
            'mascotHoldLeft' => $hasMascotLiveLine ? $this->mascotHoldSecondsLeft(array_keys($checkoutItems)) : [],
            'items' => $items,
            'receiver' => $receiver,
            'defaultReceiver' => $addressState['default_receiver'],
            'newReceiver' => $addressState['new_receiver'],
            'selectedReceiver' => $addressState['selected_receiver'],
            'addressChoice' => $addressState['address_choice'],
            'hasDefaultReceiver' => $addressState['has_default_receiver'],
            'subtotal' => $subtotal,
            'shippingFee' => $shippingFee,
            'discountAmount' => $discountAmount,
            'voucherDiscountAmount' => $voucherDiscountAmount,
            'pointRedemption' => $pointRedemption,
            'khachHang' => $kh,
            'grandTotal' => $grandTotal,
            'appliedVoucher' => $appliedVoucher,
            'selectedPaymentMethod' => $selectedPaymentMethod,
            'hideVnpay' => $hasMascotLiveLine,
            'qrTransfer' => $qrTransfer,
            'transferPreview' => $transferPreview,
        ]);
    }

    private function checkoutHasMascotLiveLine(array $checkoutItems): bool {
        $owner = $this->mascotLiveOwner();
        if ($owner === '') return false;
        require_once __DIR__ . '/../services/LiveOffer.php';
        return LiveOffer::hasMascotLine($this->pdo, $owner, $checkoutItems);
    }

    public function apDungVoucher(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=thanhtoan#voucher-card-box');
        }

        if (!is_logged_in()) {
            set_flash('error', 'Vui lòng đăng nhập để áp dụng mã giảm giá.');
            redirect(BASE_URL . '/index.php?r=dangnhap');
        }

        if ($this->denyAdminCheckout()) {
            return;
        }

        $this->storeCheckoutPaymentMethodFromRequest();
        $this->storeCheckoutReceiverFromRequest($this->getDefaultCheckoutReceiver($this->getCurrentCheckoutCustomer(), current_user() ?? []));

        $checkoutItems = $_SESSION['checkout_items'] ?? [];
        if (empty($checkoutItems) || !is_array($checkoutItems)) {
            set_flash('error', 'Không có sản phẩm để áp dụng mã giảm giá.');
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        $preview = $this->buildCheckoutPreview($checkoutItems);
        if (empty($preview['items'])) {
            unset($_SESSION['checkout_items'], $_SESSION['checkout_voucher']);
            set_flash('error', 'Sản phẩm trong danh sách thanh toán không còn tồn tại.');
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        $voucherCode = trim((string)($_POST['voucher_code'] ?? ''));
        $result = $this->validateWebVoucher($voucherCode, (int)($preview['subtotal'] ?? 0));
        if (empty($result['ok'])) {
            unset($_SESSION['checkout_voucher']);
            set_flash('error', (string)($result['message'] ?? 'Không thể áp dụng mã giảm giá.'));
            redirect(BASE_URL . '/index.php?r=thanhtoan#voucher-card-box');
        }

        $_SESSION['checkout_voucher'] = [
            'code' => (string)($result['voucher']['ma_code'] ?? ''),
        ];
        set_flash('success', (string)($result['message'] ?? 'Áp dụng mã giảm giá thành công.'));
        redirect(BASE_URL . '/index.php?r=thanhtoan#voucher-card-box');
    }

    public function boVoucher(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=thanhtoan#voucher-card-box');
        }

        $this->storeCheckoutPaymentMethodFromRequest();
        $this->storeCheckoutReceiverFromRequest($this->getDefaultCheckoutReceiver($this->getCurrentCheckoutCustomer(), current_user() ?? []));
        unset($_SESSION['checkout_voucher']);
        set_flash('success', 'Đã gỡ mã giảm giá khỏi đơn hàng.');
        redirect(BASE_URL . '/index.php?r=thanhtoan#voucher-card-box');
    }

    public function apDungDiem(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=thanhtoan#points-card-box');
        }

        if (!is_logged_in()) {
            set_flash('error', 'Vui lòng đăng nhập để dùng điểm thành viên.');
            redirect(BASE_URL . '/index.php?r=dangnhap');
        }

        if ($this->denyAdminCheckout()) {
            return;
        }

        $this->storeCheckoutPaymentMethodFromRequest();
        $this->storeCheckoutReceiverFromRequest($this->getDefaultCheckoutReceiver($this->getCurrentCheckoutCustomer(), current_user() ?? []));
        $checkoutItems = $_SESSION['checkout_items'] ?? [];
        if (empty($checkoutItems) || !is_array($checkoutItems)) {
            set_flash('error', 'Không có sản phẩm để áp dụng điểm.');
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        $preview = $this->buildCheckoutPreview($checkoutItems);
        if (empty($preview['items'])) {
            unset($_SESSION['checkout_items'], $_SESSION['checkout_voucher'], $_SESSION['checkout_points']);
            set_flash('error', 'Sản phẩm trong danh sách thanh toán không còn tồn tại.');
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        $customer = $this->getCurrentCheckoutCustomer();
        $availablePoints = max(0, (int)($customer['diemtl'] ?? 0));
        $requestedPoints = max(0, (int)($_POST['points_to_use'] ?? 0));
        $appliedVoucher = $this->getAppliedVoucher((int)($preview['subtotal'] ?? 0), false);
        $voucherDiscount = (int)($appliedVoucher['discount'] ?? 0);
        $maxPointsByAmount = (int)floor(max(0, ((int)($preview['subtotal'] ?? 0) - $voucherDiscount)) / self::POINT_VALUE_VND);

        if ($availablePoints <= 0) {
            unset($_SESSION['checkout_points']);
            set_flash('error', 'Tài khoản của bạn hiện chưa có điểm thành viên để sử dụng.');
            redirect(BASE_URL . '/index.php?r=thanhtoan#points-card-box');
        }

        if ($requestedPoints <= 0) {
            unset($_SESSION['checkout_points']);
            set_flash('error', 'Vui lòng nhập số điểm hợp lệ để áp dụng.');
            redirect(BASE_URL . '/index.php?r=thanhtoan#points-card-box');
        }

        $usablePoints = min($requestedPoints, $availablePoints, $maxPointsByAmount);
        if ($usablePoints <= 0) {
            unset($_SESSION['checkout_points']);
            set_flash('error', 'Giá trị đơn hàng hiện tại chưa đủ để quy đổi điểm thành giảm giá.');
            redirect(BASE_URL . '/index.php?r=thanhtoan#points-card-box');
        }

        $_SESSION['checkout_points'] = ['points' => $usablePoints];
        set_flash('success', 'Đã áp dụng ' . number_format($usablePoints, 0, ',', '.') . ' điểm thành viên cho đơn hàng.');
        redirect(BASE_URL . '/index.php?r=thanhtoan#points-card-box');
    }

    public function boDiem(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=thanhtoan#points-card-box');
        }

        $this->storeCheckoutPaymentMethodFromRequest();
        $this->storeCheckoutReceiverFromRequest($this->getDefaultCheckoutReceiver($this->getCurrentCheckoutCustomer(), current_user() ?? []));
        unset($_SESSION['checkout_points']);
        set_flash('success', 'Đã gỡ điểm thành viên khỏi đơn hàng.');
        redirect(BASE_URL . '/index.php?r=thanhtoan#points-card-box');
    }

    public function xulydathang() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        if (!is_logged_in()) {
            if (!empty($_SESSION['checkout_items']) && is_array($_SESSION['checkout_items'])) {
                $_SESSION['auth_return_route'] = 'thanhtoan';
            }
            set_flash('error', 'Vui lòng đăng nhập để đặt hàng.');
            redirect(BASE_URL . '/index.php?r=dangnhap');
        }

        if ($this->denyAdminCheckout()) {
            return;
        }

        require_once __DIR__ . '/../services/CommerceCsrf.php';
        $checkoutKey=$_POST['checkout_key'] ?? null;
        if (!CommerceCsrf::valid($_POST['commerce_csrf'] ?? null) || !is_string($checkoutKey)
            || !preg_match('/^[a-f0-9]{32}$/D',$checkoutKey)) {
            http_response_code(403);echo 'Phiên đặt hàng không hợp lệ. Vui lòng tải lại trang thanh toán.';return;
        }
        if (isset($_SESSION['commerce_completed_checkout'][$checkoutKey])) {
            redirect(BASE_URL.'/index.php?r=camon&ma_hoa_don='.(int)$_SESSION['commerce_completed_checkout'][$checkoutKey]);
        }
        if (!isset($_SESSION['commerce_checkout_key']) || !hash_equals((string)$_SESSION['commerce_checkout_key'],$checkoutKey)) {
            http_response_code(403);echo 'Phiên đặt hàng không hợp lệ. Vui lòng tải lại trang thanh toán.';return;
        }

        $checkoutItems = $_SESSION['checkout_items'] ?? [];
        if (empty($checkoutItems) || !is_array($checkoutItems)) {
            set_flash('error', 'Không có sản phẩm để đặt hàng.');
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        $checkoutPreview = $this->buildCheckoutPreview($checkoutItems);
        if (!empty($checkoutPreview['stock_errors'])) {
            set_flash('error', (string)$checkoutPreview['stock_errors'][0]);
            redirect(BASE_URL . '/index.php?r=giohang');
        }
        if (empty($checkoutPreview['items'])) {
            unset($_SESSION['checkout_items'], $_SESSION['checkout_voucher']);
            set_flash('error', 'Sản phẩm trong danh sách thanh toán không còn tồn tại.');
            redirect(BASE_URL . '/index.php?r=giohang');
        }

        $subtotal = (int)($checkoutPreview['subtotal'] ?? 0);

        if (isset($_SESSION['checkout_preview_subtotal']) && (int)$_SESSION['checkout_preview_subtotal'] !== $subtotal) {
            $_SESSION['checkout_preview_subtotal'] = $subtotal;
            set_flash('error', 'Một số sản phẩm ưu đãi Flash Sale vừa cập nhật giá hoặc hết hạn. Vui lòng xác nhận lại tổng tiền trước khi đặt hàng.');
            redirect(BASE_URL . '/index.php?r=thanhtoan');
            return;
        }

        $hinhThucThanhToan = strtolower(trim((string)($_POST['hinh_thuc_thanh_toan'] ?? 'cod')));

        $user = current_user() ?? [];
        $defaultReceiver = $this->getDefaultCheckoutReceiver($this->getCurrentCheckoutCustomer(), $user);
        $this->storeCheckoutPaymentMethodFromRequest();
        $this->storeCheckoutReceiverFromRequest($defaultReceiver);
        $receiverResolution = $this->resolveCheckoutReceiverFromRequest($defaultReceiver);
        if (empty($receiverResolution['ok'])) {
            set_flash('error', (string)($receiverResolution['message'] ?? 'Vui long kiem tra lai thong tin nhan hang.'));
            redirect(BASE_URL . '/index.php?r=thanhtoan');
        }

        $tenNguoiNhan = trim((string)($receiverResolution['receiver']['ten_nguoi_nhan'] ?? ''));
        $sdtNguoiNhan = trim((string)($receiverResolution['receiver']['sdt_nguoi_nhan'] ?? ''));
        $diaChiGiaoHang = trim((string)($receiverResolution['receiver']['dia_chi_giao_hang'] ?? ''));

        if ($tenNguoiNhan === '' || $sdtNguoiNhan === '' || $diaChiGiaoHang === '') {
            set_flash('error', 'Vui lòng điền đầy đủ thông tin nhận hàng.');
            redirect(BASE_URL . '/index.php?r=thanhtoan');
        }

        $allowedMethods = ['cod', 'vnpay'];
        if ($this->isQrTransferEnabled()) {
            $allowedMethods[] = 'bank_transfer_qr';
        }
        if (!in_array($hinhThucThanhToan, $allowedMethods, true)) {
            set_flash('error', 'Phương thức thanh toán không hợp lệ.');
            redirect(BASE_URL . '/index.php?r=thanhtoan');
        }

        $hasMascotLiveLine = $this->checkoutHasMascotLiveLine($checkoutItems);
        if ($hasMascotLiveLine && $hinhThucThanhToan === 'vnpay') {
            set_flash('error', 'Sản phẩm giá live chỉ thanh toán bằng COD hoặc chuyển khoản QR.');
            redirect(BASE_URL . '/index.php?r=thanhtoan');
            return;
        }

        if ($hinhThucThanhToan === 'vnpay') {
            $vnpayPreflight = new VnpayService();
            if (!$vnpayPreflight->isConfigured()) {
                set_flash('error', 'Cổng thanh toán VNPAY chưa được cấu hình tham số VNPAY_TMN_CODE / VNPAY_HASH_SECRET trong file .env.');
                redirect(BASE_URL . '/index.php?r=thanhtoan');
                return;
            }
        }

    $_SESSION['checkout_payment_method'] = $hinhThucThanhToan;
        $email = (string)($user['email'] ?? '');

        $requestedVoucherCode = trim((string)($_SESSION['checkout_voucher']['code'] ?? ''));
        $appliedVoucher = $this->getAppliedVoucher($subtotal, false);
        $voucherDiscountAmount = 0;
        if ($requestedVoucherCode !== '' && $appliedVoucher === null) {
            set_flash('error', 'Mã giảm giá không còn hợp lệ. Vui lòng kiểm tra lại đơn hàng.');
            redirect(BASE_URL . '/index.php?r=thanhtoan');
        }
        if ($appliedVoucher) {
            $voucherDiscountAmount = (int)($appliedVoucher['discount'] ?? 0);
        }

        $customer = $this->getCurrentCheckoutCustomer();
        $pointRedemption = $this->getAppliedPointsRedemption(max(0, $subtotal - $voucherDiscountAmount), $customer, false);
        $pointsDiscountAmount = (int)($pointRedemption['discount'] ?? 0);

        try {
            if (($receiverResolution['choice'] ?? '') === 'new' && !empty($receiverResolution['new_receiver']['save_as_default']) && $email !== '') {
                $tkModel = new TaiKhoan($this->pdo);
                $tkModel->saveThongTinKhachHang($email, [
                    'ho_ten' => $tenNguoiNhan,
                    'so_dien_thoai' => $sdtNguoiNhan,
                    'dia_chi' => $diaChiGiaoHang,
                ]);
            }

            $maHoaDon = $this->hoaDonModel->taoDonHang([ 
                'checkout_key' => $checkoutKey,
                'analytics_sid' => ProductEventTracker::sessionHash(),
                'email' => $email,
                'ho_ten_mac_dinh' => (string)($user['ho_ten'] ?? ''),
                'ten_nguoi_nhan' => $tenNguoiNhan,
                'sdt_nguoi_nhan' => $sdtNguoiNhan,
                'dia_chi_giao_hang' => $diaChiGiaoHang,
                'hinh_thuc_thanh_toan' => $hinhThucThanhToan,
                'phi_van_chuyen' => ShippingPolicy::fee($subtotal),
                'tam_tinh' => $subtotal,
                'so_tien_giam' => $voucherDiscountAmount,
                'diem_su_dung' => (int)($pointRedemption['points'] ?? 0),
                'tien_giam_diem' => $pointsDiscountAmount,
                'ma_voucher' => $appliedVoucher['voucher']['ma_voucher'] ?? null,
                'ma_giam_gia' => $appliedVoucher['voucher']['ma_code'] ?? '',
                'checkout_items' => $checkoutItems,
                'apply_live_offers' => (bool)array_intersect_key((array)($_SESSION['live_cart_offers'] ?? []), $checkoutItems),
                'apply_mascot_live' => $this->mascotLiveOwner() !== '',
                'mascot_owner' => $this->mascotLiveOwner(),
            ]);

            $_SESSION['commerce_completed_checkout'][$checkoutKey]=$maHoaDon;
            $_SESSION['commerce_completed_checkout']=array_slice($_SESSION['commerce_completed_checkout'],-10,null,true);
            unset($_SESSION['commerce_checkout_key']);
            foreach ($checkoutItems as $idSp => $_qty) {
                unset($_SESSION['gio_hang'][$idSp], $_SESSION['live_cart_offers'][$idSp]);
            }
            unset($_SESSION['checkout_items'], $_SESSION['checkout_voucher'], $_SESSION['checkout_points'], $_SESSION['checkout_payment_method'], $_SESSION['checkout_address_choice'], $_SESSION['checkout_new_receiver'], $_SESSION['checkout_preview_subtotal']);

            if ($hinhThucThanhToan === 'vnpay') {
                $order = $this->hoaDonModel->getOrderById((int)$maHoaDon);
                $amount = (int)($order['tong_tien'] ?? 0);

                $vnpayService = new VnpayService();
                if (!$vnpayService->isConfigured()) {
                    set_flash('error', 'Cổng thanh toán VNPAY chưa được cấu hình tham số VNPAY_TMN_CODE / VNPAY_HASH_SECRET trong file .env.');
                    redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$maHoaDon));
                    return;
                }

                try {
                    $ipAddr = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                    $paymentUrl = $vnpayService->createPaymentUrl((string)$maHoaDon, $amount, 'Thanh toan don hang #' . $maHoaDon, $ipAddr);
                    redirect($paymentUrl);
                    return;
                } catch (Throwable $ve) {
                    error_log('VNPAY payment URL generation error: ' . $ve->getMessage());
                    set_flash('error', 'Không thể khởi tạo cổng VNPAY: ' . $ve->getMessage());
                    redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$maHoaDon));
                    return;
                }
            }

            if ($hinhThucThanhToan === 'bank_transfer_qr') {
                set_flash('success', 'Đơn hàng đã được tạo. Vui lòng quét QR và chuyển khoản theo đúng nội dung để hoàn tất thanh toán.');
            } else {
                set_flash('success', 'Đặt hàng thành công. Cảm ơn bạn đã mua sắm tại SkinSyntax.');
            }
            redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$maHoaDon));
        } catch (Throwable $e) {
            error_log('xulydathang error: ' . $e->getMessage());
            $message = $e->getMessage();
            if (stripos($message, 'kho') === false && stripos($message, 'hết hàng') === false) {
                $message = 'Không thể đặt hàng lúc này. Vui lòng thử lại. Hãy kiểm tra lịch sử đơn hàng trước khi đặt lại để tránh tạo đơn trùng.';
            }
            set_flash('error', $message);
            redirect(BASE_URL . '/index.php?r=thanhtoan');
        }
    }

    public function vnpayReturn(): void {
        $queryParams = $_GET;
        $orderId = max(0, (int)($queryParams['vnp_TxnRef'] ?? 0));
        $vnpayService = new VnpayService();

        if ($orderId <= 0) {
            set_flash('error', 'Mã đơn hàng VNPAY không hợp lệ.');
            redirect(BASE_URL . '/index.php?r=home');
        }

        if (!$vnpayService->validateResponse($queryParams)) {
            error_log('VNPAY return checksum validation failed for order #' . $orderId);
            set_flash('error', 'Chữ ký xác thực VNPAY không hợp lệ (Checksum Failed).');
            redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$orderId));
        }

        $order = $this->hoaDonModel->getOrderById($orderId);
        if (!$order) {
            set_flash('error', 'Không tìm thấy đơn hàng VNPAY tương ứng.');
            redirect(BASE_URL . '/index.php?r=home');
        }

        $paymentMethod = strtolower(trim((string)($order['hinh_thuc_thanh_toan'] ?? '')));
        if ($paymentMethod === '') {
            $paymentMethod = strtolower(trim((string)($order['payment_method'] ?? '')));
        }
        if ($paymentMethod !== 'vnpay') {
            error_log('VNPAY return rejected: order #' . $orderId . ' is not a VNPAY order.');
            set_flash('error', 'Đơn hàng này không sử dụng phương thức VNPAY.');
            redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$orderId));
        }

        $vnpAmount = (int)($queryParams['vnp_Amount'] ?? 0);
        $expectedAmount = (int)($order['tong_tien'] ?? 0);
        if ($vnpAmount <= 0 || intdiv($vnpAmount, 100) !== $expectedAmount) {
            error_log('VNPAY return amount mismatch for order #' . $orderId);
            set_flash('error', 'Số tiền thanh toán VNPAY không khớp với đơn hàng.');
            redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$orderId));
        }

        $responseCode = trim((string)($queryParams['vnp_ResponseCode'] ?? ''));
        $transactionStatus = trim((string)($queryParams['vnp_TransactionStatus'] ?? ''));
        $transactionNo = trim((string)($queryParams['vnp_TransactionNo'] ?? ''));
        $payDate = trim((string)($queryParams['vnp_PayDate'] ?? ''));
        $message = $vnpayService->getResponseCodeMessage($responseCode);
        $isSuccess = $responseCode === '00' && ($transactionStatus === '' || $transactionStatus === '00');

        if ($isSuccess) {
            $res = $this->hoaDonModel->updateVnpayPaymentStatus($orderId, 'paid', $transactionNo, $payDate, $message);
            if (!empty($res['ok'])) {
                set_flash('success', 'Thanh toán qua VNPAY thành công. Đơn hàng của bạn đã được xác nhận.');
            } else {
                set_flash('info', (string)($res['message'] ?? 'Thanh toán thành công.'));
            }
        } else {
            $status = ($responseCode === '24' || $transactionStatus === '24') ? 'cancelled' : 'failed';
            $this->hoaDonModel->updateVnpayPaymentStatus($orderId, $status, $transactionNo, $payDate, $message);
            set_flash('error', 'Thanh toán VNPAY thất bại: ' . $message);
        }

        redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$orderId));
    }

    public function vnpayIpn(): void {
        $queryParams = $_GET;
        $vnpayService = new VnpayService();

        if (!$vnpayService->validateResponse($queryParams)) {
            $this->jsonResponse(['RspCode' => '97', 'Message' => 'Invalid Checksum']);
        }

        $orderId = max(0, (int)($queryParams['vnp_TxnRef'] ?? 0));
        $vnpAmount = max(0, (int)($queryParams['vnp_Amount'] ?? 0));
        $responseCode = trim((string)($queryParams['vnp_ResponseCode'] ?? ''));
        $transactionStatus = trim((string)($queryParams['vnp_TransactionStatus'] ?? ''));
        $transactionNo = trim((string)($queryParams['vnp_TransactionNo'] ?? ''));
        $payDate = trim((string)($queryParams['vnp_PayDate'] ?? ''));

        $order = $this->hoaDonModel->getOrderById($orderId);
        if (!$order) {
            $this->jsonResponse(['RspCode' => '01', 'Message' => 'Order Not Found']);
        }

        $paymentMethod = strtolower(trim((string)($order['hinh_thuc_thanh_toan'] ?? '')));
        if ($paymentMethod === '') {
            $paymentMethod = strtolower(trim((string)($order['payment_method'] ?? '')));
        }
        if ($paymentMethod !== 'vnpay') {
            $this->jsonResponse(['RspCode' => '04', 'Message' => 'Invalid Payment Method']);
        }

        $expectedAmount = (int)($order['tong_tien'] ?? 0);
        if ($vnpAmount <= 0 || intdiv($vnpAmount, 100) !== $expectedAmount) {
            $this->jsonResponse(['RspCode' => '04', 'Message' => 'Invalid Amount']);
        }

        $currentPaymentStatus = strtolower(trim((string)($order['payment_status'] ?? ($order['status_thanh_toan'] ?? ''))));
        if ($currentPaymentStatus === 'paid' || $currentPaymentStatus === 'da thanh toan') {
            $this->jsonResponse(['RspCode' => '02', 'Message' => 'Order already confirmed']);
        }

        $message = $vnpayService->getResponseCodeMessage($responseCode);
        $isSuccess = $responseCode === '00' && ($transactionStatus === '' || $transactionStatus === '00');
        if ($isSuccess) {
            $this->hoaDonModel->updateVnpayPaymentStatus($orderId, 'paid', $transactionNo, $payDate, $message);
        } else {
            $status = ($responseCode === '24' || $transactionStatus === '24') ? 'cancelled' : 'failed';
            $this->hoaDonModel->updateVnpayPaymentStatus($orderId, $status, $transactionNo, $payDate, $message);
        }

        $this->jsonResponse(['RspCode' => '00', 'Message' => 'Confirm Success']);
    }

    public function vnpayRepay(): void {
        if (!is_logged_in()) {
            set_flash('error', 'Vui lòng đăng nhập để thực hiện thanh toán lại.');
            redirect(BASE_URL . '/index.php?r=dangnhap');
        }

        $orderId = max(0, (int)($_GET['order_id'] ?? 0));
        if ($orderId <= 0) {
            set_flash('error', 'Mã đơn hàng không hợp lệ.');
            redirect(BASE_URL . '/index.php?r=home');
        }

        $currentUser = current_user() ?? [];
        $email = trim((string)($currentUser['email'] ?? ''));
        $this->hoaDonModel->cancelExpiredVnpayOrders(15);
        $order = $this->hoaDonModel->getOrderById($orderId, $email !== '' ? $email : null);

        if (!$order) {
            set_flash('error', 'Không tìm thấy đơn hàng hoặc bạn không có quyền truy cập.');
            redirect(BASE_URL . '/index.php?r=home');
        }

        $paymentMethod = strtolower(trim((string)($order['hinh_thuc_thanh_toan'] ?? '')));
        if ($paymentMethod === '') {
            $paymentMethod = strtolower(trim((string)($order['payment_method'] ?? '')));
        }
        if ($paymentMethod !== 'vnpay') {
            set_flash('error', 'Đơn hàng này không sử dụng phương thức VNPAY.');
            redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$orderId));
        }

        $paymentStatus = strtolower(trim((string)($order['payment_status'] ?? ($order['status_thanh_toan'] ?? ''))));
        if (in_array($paymentStatus, ['paid', 'da thanh toan', 'đã thanh toán'], true)) {
            set_flash('info', 'Đơn hàng này đã được thanh toán trước đó.');
            redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$orderId));
        }

        $orderStatus = strtolower(trim((string)($order['trang_thai_normalized'] ?? ($order['trang_thai'] ?? ''))));
        if (in_array($orderStatus, ['cancelled', 'da huy', 'đã hủy'], true)) {
            set_flash('error', 'Đơn hàng này đã bị hủy, không thể thanh toán lại.');
            redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$orderId));
        }

        $amount = (int)($order['tong_tien'] ?? 0);
        if ($amount <= 0) {
            set_flash('error', 'Số tiền thanh toán không hợp lệ.');
            redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$orderId));
        }

        $vnpayService = new VnpayService();
        try {
            $ipAddr = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $paymentUrl = $vnpayService->createPaymentUrl((string)$orderId, $amount, 'Thanh toan don hang #' . $orderId, $ipAddr);
            redirect($paymentUrl);
        } catch (Throwable $ve) {
            error_log('VNPAY repay URL generation error: ' . $ve->getMessage());
            set_flash('error', 'Không thể khởi tạo cổng VNPAY: ' . $ve->getMessage());
            redirect(BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode((string)$orderId));
        }
    }



    public function camon() {
        $maHoaDon = trim((string)($_GET['ma_hoa_don'] ?? ''));
        $order = null;
        $transferData = null;
        $autoCheckEnabled = false;

        try {
            $this->hoaDonModel->cancelExpiredVnpayOrders(15);
        } catch (Throwable $e) {
            error_log('VNPAY expiry cleanup skipped on camon page: ' . $e->getMessage());
        }

        if ($maHoaDon !== '' && ctype_digit($maHoaDon)) {
            $currentUser = current_user() ?? [];
            $email = trim((string)($currentUser['email'] ?? ''));
            $order = method_exists($this->hoaDonModel, 'getOrderById')
                ? $this->hoaDonModel->{'getOrderById'}((int)$maHoaDon, $email !== '' ? $email : null)
                : null;

            if ($order && strtolower(trim((string)($order['hinh_thuc_thanh_toan'] ?? ''))) === 'bank_transfer_qr' && $this->isQrTransferEnabled()) {
                $content = 'SKIN HD' . (string)($order['ma_hoa_don'] ?? $maHoaDon);
                $qrConfig = $this->getQrTransferConfig();
                $supportedBanks = $this->getSupportedBankOptions((int)($order['tong_tien'] ?? 0), $content);
                $transferData = [
                    'bank_name' => $qrConfig['bank_name'] !== '' ? $qrConfig['bank_name'] : $qrConfig['bank_id'],
                    'account_no' => $qrConfig['account_no'],
                    'account_name' => $qrConfig['account_name'],
                    'content' => $content,
                    'amount' => (int)($order['tong_tien'] ?? 0),
                    'payment_status' => (string)($order['status_thanh_toan'] ?? 'Chua thanh toan'),
                    'qr_url' => $this->buildVietQrUrl((int)($order['tong_tien'] ?? 0), $content),
                    'supported_banks' => $supportedBanks,
                ];
                $autoCheckEnabled = $this->isSePayPollingEnabled()
                    && strtolower(trim((string)($order['status_thanh_toan'] ?? ''))) !== 'da thanh toan';
            }
        }

        $livePayLeft = null;
        if ($transferData !== null && $order
            && !in_array(strtolower(trim((string)($order['status_thanh_toan'] ?? ''))), ['paid', 'da thanh toan', 'đã thanh toán'], true)) {
            $livePayLeft = $this->mascotPayWindowSecondsLeft((int)($order['ma_hoa_don'] ?? 0));
        }

        $this->render('camon', [
            'maHoaDon' => $maHoaDon,
            'order' => $order,
            'paymentMethodLabel' => $order
                ? $this->getPaymentMethodLabel(trim((string)($order['hinh_thuc_thanh_toan'] ?? '')) !== ''
                    ? (string)$order['hinh_thuc_thanh_toan']
                    : (string)($order['payment_method'] ?? 'cod'))
                : $this->getPaymentMethodLabel('cod'),
            'transferData' => $transferData,
            'autoCheckEnabled' => $autoCheckEnabled,
            'livePayLeft' => $livePayLeft,
            'autoCheckUrl' => $order ? (BASE_URL . '/index.php?r=payment_autocheck&order_id=' . urlencode((string)($order['ma_hoa_don'] ?? ''))) : '',
        ]);
    }

    public function paymentAutoCheck(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Method not allowed',
            ], 405);
        }

        if (!is_logged_in()) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Unauthorized',
            ], 401);
        }

        if (!$this->isSePayPollingEnabled()) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'SePay API polling chưa được cấu hình.',
            ], 200);
        }

        $orderId = max(0, (int)($_GET['order_id'] ?? 0));
        if ($orderId <= 0) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Mã đơn hàng không hợp lệ.',
            ], 400);
        }

        $currentUser = current_user() ?? [];
        $email = trim((string)($currentUser['email'] ?? ''));
        $order = method_exists($this->hoaDonModel, 'getOrderById')
            ? $this->hoaDonModel->{'getOrderById'}($orderId, $email !== '' ? $email : null)
            : null;

        if (!$order) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Không tìm thấy đơn hàng.',
            ], 404);
        }

        $paymentMethod = strtolower(trim((string)($order['hinh_thuc_thanh_toan'] ?? '')));
        if ($paymentMethod === '') {
            $paymentMethod = strtolower(trim((string)($order['payment_method'] ?? 'cod')));
        }
        $paymentStatus = trim((string)($order['status_thanh_toan'] ?? 'Chua thanh toan'));
        if ($paymentMethod !== 'bank_transfer_qr') {
            $this->jsonResponse([
                'ok' => true,
                'paid' => strtolower($paymentStatus) === 'da thanh toan',
                'payment_status' => $paymentStatus,
                'message' => 'Đơn hàng này không dùng chuyển khoản QR.',
                'order_id' => $orderId,
            ]);
        }

        if (strtolower($paymentStatus) === 'da thanh toan') {
            $this->jsonResponse([
                'ok' => true,
                'paid' => true,
                'payment_status' => $paymentStatus,
                'message' => 'Đơn hàng đã được thanh toán.',
                'order_id' => $orderId,
            ]);
        }

        $transactionsResult = $this->fetchSePayTransactionsForOrder($order);
        if (empty($transactionsResult['ok'])) {
            $this->jsonResponse([
                'ok' => false,
                'paid' => false,
                'payment_status' => $paymentStatus,
                'message' => (string)($transactionsResult['message'] ?? 'Không thể kiểm tra giao dịch SePay.'),
                'order_id' => $orderId,
            ]);
        }

        $matched = null;
        foreach (($transactionsResult['transactions'] ?? []) as $transaction) {
            $matchedOrderId = $this->extractOrderIdFromTransferContent((string)($transaction['content'] ?? ''));
            if ($matchedOrderId !== $orderId) {
                continue;
            }

            $matched = $transaction;
            $result = method_exists($this->hoaDonModel, 'markPaidByTransfer')
                ? $this->hoaDonModel->{'markPaidByTransfer'}(
                    $orderId,
                    (int)($transaction['amount'] ?? 0),
                    (string)($transaction['reference'] ?? ''),
                    (string)($transaction['content'] ?? '')
                )
                : [
                    'ok' => false,
                    'message' => 'Transfer reconciliation is unavailable.',
                ];

            if (!empty($result['ok'])) {
                $updatedOrder = method_exists($this->hoaDonModel, 'getOrderById')
                    ? $this->hoaDonModel->{'getOrderById'}($orderId, $email !== '' ? $email : null)
                    : $order;
                $updatedStatus = trim((string)($updatedOrder['status_thanh_toan'] ?? 'Da thanh toan'));

                $this->jsonResponse([
                    'ok' => true,
                    'paid' => true,
                    'payment_status' => $updatedStatus,
                    'message' => 'Đã nhận giao dịch chuyển khoản và cập nhật đơn hàng.',
                    'order_id' => $orderId,
                    'matched_transaction' => $matched,
                ]);
            }
        }

        $this->jsonResponse([
            'ok' => true,
            'paid' => false,
            'payment_status' => $paymentStatus,
            'message' => 'Chưa nhận đơn hàng này trong giao dịch chuyển khoản.',
            'order_id' => $orderId,
            'matched_transaction' => $matched,
        ]);
    }

    public function adminSepayManualSync(): void {
        if (!function_exists('is_logged_in') || !is_logged_in()) {
            redirect(BASE_URL . '/index.php?r=dangnhap');
        }

        if (!function_exists('current_role') || current_role() !== 'admin') {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Forbidden',
            ], 403);
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Method not allowed',
            ], 405);
        }

        $orderId = max(0, (int)($_POST['order_id'] ?? $_GET['order_id'] ?? 0));
        if ($orderId <= 0) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Mã đơn hàng không hợp lệ.',
            ], 422);
        }

        if (!$this->isSePayPollingEnabled()) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'SePay API polling chưa được cấu hình.',
            ], 200);
        }

        $order = $this->hoaDonModel->getOrderById($orderId);
        if (!$order) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Không tìm thấy đơn hàng.',
            ], 404);
        }

        $transactionsResult = $this->fetchSePayTransactionsForOrder($order);
        if (empty($transactionsResult['ok'])) {
            $this->jsonResponse([
                'ok' => false,
                'message' => (string)($transactionsResult['message'] ?? 'Không thể kiểm tra giao dịch SePay.'),
                'order_id' => $orderId,
            ], 502);
        }

        foreach (($transactionsResult['transactions'] ?? []) as $transaction) {
            if ($this->extractOrderIdFromTransferContent((string)($transaction['content'] ?? '')) !== $orderId) {
                continue;
            }

            $result = $this->hoaDonModel->markPaidByTransfer(
                $orderId,
                (int)($transaction['amount'] ?? 0),
                (string)($transaction['reference'] ?? ''),
                (string)($transaction['content'] ?? '')
            );
            if (!empty($result['ok'])) {
                $this->jsonResponse([
                    'ok' => true,
                    'paid' => true,
                    'order_id' => $orderId,
                    'message' => 'Đã đối soát giao dịch và cập nhật đơn hàng.',
                    'matched_transaction' => $transaction,
                    'already_paid' => !empty($result['already_paid']),
                ]);
            }

            $this->jsonResponse([
                'ok' => false,
                'paid' => false,
                'order_id' => $orderId,
                'message' => (string)($result['message'] ?? 'Không thể cập nhật trạng thái thanh toán.'),
            ], 422);
        }

        $this->jsonResponse([
            'ok' => true,
            'paid' => false,
            'order_id' => $orderId,
            'message' => 'Chưa nhận giao dịch phù hợp cho đơn hàng.',
        ]);
    }

    public function paymentWebhook(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Method not allowed',
            ], 405);
        }

        if (!$this->isValidWebhookRequest()) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Unauthorized webhook request',
            ], 401);
        }

        $raw = file_get_contents('php://input');
        $payload = json_decode((string)$raw, true);
        if (!is_array($payload)) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Invalid JSON payload',
            ], 400);
        }

        $transactions = $this->normalizeWebhookTransactions($payload);
        if (empty($transactions)) {
            $this->jsonResponse([
                'ok' => true,
                'message' => 'No eligible incoming transaction found',
                'processed' => 0,
            ]);
        }

        $processed = [];
        $ignored = [];

        foreach ($transactions as $transaction) {
            $orderId = $this->extractOrderIdFromTransferContent((string)$transaction['content']);
            if ($orderId === null || $orderId <= 0) {
                $ignored[] = [
                    'reason' => 'missing_order_code',
                    'content' => $transaction['content'],
                ];
                continue;
            }

            $result = method_exists($this->hoaDonModel, 'markPaidByTransfer')
                ? $this->hoaDonModel->{'markPaidByTransfer'}(
                    $orderId,
                    (int)$transaction['amount'],
                    (string)($transaction['reference'] ?? ''),
                    (string)$transaction['content']
                )
                : [
                    'ok' => false,
                    'message' => 'Transfer reconciliation is unavailable.',
                ];

            if (!empty($result['ok'])) {
                $processed[] = [
                    'order_id' => $orderId,
                    'amount' => (int)$transaction['amount'],
                    'already_paid' => !empty($result['already_paid']),
                ];
            } else {
                $ignored[] = [
                    'order_id' => $orderId,
                    'reason' => (string)($result['message'] ?? 'update_failed'),
                ];
            }
        }

        $this->jsonResponse([
            'ok' => true,
            'processed' => count($processed),
            'items' => $processed,
            'ignored' => $ignored,
        ]);
    }

    public function xulygoiy(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $gioiTinh = trim((string)($_POST['gioi_tinh'] ?? ''));
        $namSinhRaw = trim((string)($_POST['nam_sinh'] ?? ''));

        // Bắt buộc có giới tính để hồ sơ gợi ý không bị thiếu dữ liệu cơ bản.
        if ($gioiTinh === '') {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Vui lòng chọn giới tính (Câu 1).'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Năm sinh phải là số để tính/kiểm tra hồ sơ hợp lệ.
        if ($namSinhRaw === '' || !ctype_digit($namSinhRaw)) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Vui lòng nhập năm sinh hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $year = (int)$namSinhRaw;
        $currentYear = (int)date('Y');
        // Chặn năm sinh quá vô lý, ví dụ nhỏ hơn 1900 hoặc lớn hơn năm hiện tại.
        if ($year < 1900 || $year > $currentYear) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Năm sinh không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            // Gom dữ liệu từ form thành hồ sơ recommendation.
            // Hồ sơ này sẽ được đưa sang hybrid AI trước, nếu lỗi thì dùng fallback MongoDB.
            $profileForRecommendation = [
                'gioi_tinh' => $gioiTinh,
                'nam_sinh' => $year,
                'skin_type' => trim((string)($_POST['skin_type'] ?? '')),
                'concerns' => array_values(is_array($_POST['concerns'] ?? null) ? $_POST['concerns'] : []),
                'avoid_ingredients' => array_values(array_filter(array_map('trim', preg_split('/[,;\n\r]+/u', (string)($_POST['avoid_ingredients'] ?? '')) ?: []))),
                'budget' => (int)preg_replace('/[^\d]/', '', (string)($_POST['budget'] ?? '0')),
                'sensitivity' => trim((string)($_POST['sensitivity'] ?? '')),
            ];

            $queryText = trim((string)($_POST['query_text'] ?? ''));

            // Nếu người dùng đã đăng nhập thì ưu tiên lấy thêm hồ sơ da đã lưu trong tài khoản.
            $loggedInEmail = '';
            if (function_exists('is_logged_in') && is_logged_in()) {
                $user = current_user() ?? [];
                $loggedInEmail = trim((string)($user['email'] ?? ''));
                if ($loggedInEmail !== '') {
                    $savedProfile = $this->buildRecommendationProfile($loggedInEmail);
                    if (is_array($savedProfile)) {
                        // Trộn hồ sơ đã lưu với dữ liệu form hiện tại; dữ liệu form mới sẽ được ưu tiên.
                        $profileForRecommendation = array_merge($savedProfile, $profileForRecommendation);
                        $profileForRecommendation['concerns'] = !empty($profileForRecommendation['concerns'])
                            ? array_values($profileForRecommendation['concerns'])
                            : array_values($savedProfile['concerns'] ?? []);
                        $profileForRecommendation['avoid_ingredients'] = !empty($profileForRecommendation['avoid_ingredients'])
                            ? array_values($profileForRecommendation['avoid_ingredients'])
                            : array_values($savedProfile['avoid_ingredients'] ?? []);
                    }
                }
            }

            // Luôn dùng giọng tư vấn tự nhiên (chatbot prompt), không cần chọn mode trên giao diện.
            $profileForRecommendation['interaction_mode'] = 'chatbot';
            // Lưu câu hỏi người dùng vào profile để fallback explanation có thể nhắc lại đúng nhu cầu.
            $profileForRecommendation['user_query'] = $queryText;

            // Gọi AI/RAG hybrid trước: service này tìm sản phẩm bằng MongoDB + keyword/semantic + LLM.
            $hybridResult = $this->fetchAiHybridRecommendations($profileForRecommendation, $queryText);
            $results = [];
            // Mặc định là fallback; nếu hybrid thành công thì đổi thành "hybrid" để frontend/debug biết nguồn dữ liệu.
            $searchMode = 'fallback';
            $adviceText = trim((string)($hybridResult['summary'] ?? ''));

            if (!empty($hybridResult['ok']) && !empty($hybridResult['items'])) {
                // Trường hợp AI/RAG trả sản phẩm hợp lệ: dùng luôn danh sách từ hybrid.
                $results = $hybridResult['items'];
                $searchMode = 'hybrid';
                foreach ($results as &$item) {
                    // Nếu hybrid có sản phẩm nhưng thiếu lời giải thích thì tự dựng câu giải thích từ dữ liệu DB.
                    $aiExplanation = trim((string)($item['llm_explanation'] ?? ''));
                    $explanationSource = trim((string)($item['explanation_source'] ?? ''));
                    if ($aiExplanation === '') {
                        $aiExplanation = $this->buildRecommendationFallbackExplanation($profileForRecommendation, $item);
                        $explanationSource = 'rag';
                    } elseif ($explanationSource === '') {
                        $explanationSource = 'llm';
                    }

                    $item['llm_explanation'] = $aiExplanation;
                    $item['explanation_source'] = $explanationSource;
                    // Chuẩn hóa ảnh về URL đầu tiên dùng được để frontend hiển thị.
                    $item['image_url'] = resolve_image_url(product_image_source($item));
                }
                unset($item);
                $aiResult = [
                    'ok' => true,
                    'message' => trim((string)($hybridResult['message'] ?? '')),
                ];
            } else {
                // Nếu AI/RAG lỗi hoặc không tìm được sản phẩm, dùng thuật toán fallback trong PHP đọc trực tiếp MongoDB.
                $results = $this->goiYModel->recommendFromPost($_POST, 12);
                foreach ($results as &$item) {
                    // Chuẩn hóa ảnh của sản phẩm fallback.
                    $item['image_url'] = resolve_image_url(product_image_source($item));
                }
                unset($item);

                // Sau khi fallback đã lọc được sản phẩm, thử gọi AI chỉ để viết lời giải thích tự nhiên hơn.
                $aiResult = $this->fetchAiRecommendationExplanations($profileForRecommendation, $results);
                foreach ($results as &$item) {
                    $productId = trim((string)($item['id'] ?? ''));
                    $aiExplanation = $productId !== '' ? trim((string)($aiResult['items'][$productId]['llm_explanation'] ?? '')) : '';
                    if ($aiExplanation === '') {
                        // Nếu AI không trả lời, dùng câu giải thích fallback từ dữ liệu sản phẩm để giao diện vẫn có nội dung.
                        $aiExplanation = $this->buildRecommendationFallbackExplanation($profileForRecommendation, $item);
                        $item['explanation_source'] = 'rag';
                    } else {
                        $item['explanation_source'] = trim((string)($aiResult['items'][$productId]['source'] ?? 'llm')) ?: 'llm';
                    }

                    $item['llm_explanation'] = $aiExplanation;
                }
                unset($item);

                if ($adviceText === '') {
                    // Summary mặc định cho phần đầu kết quả khi AI không trả summary riêng.
                    $adviceText = 'Đây là danh sách ưu tiên dựa trên hồ sơ da, ngân sách và mối quan tâm bạn vừa cung cấp.';
                }
            }
        } catch (Throwable $e) {
            // Bắt mọi lỗi để backend không trả fatal error ra frontend.
            error_log('xulygoiy error: ' . $e->getMessage());
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'message' => 'Hệ gợi ý đang gặp lỗi khi xử lý dữ liệu sản phẩm. Vui lòng thử lại sau.',
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }

        if (function_exists('is_logged_in') && is_logged_in()) {
            // Nếu người dùng đăng nhập, lưu lại một phần thông tin cơ bản để cá nhân hóa lần sau.
            $user = current_user() ?? [];
            $email = trim((string)($user['email'] ?? ''));
            if ($email !== '') {
                $taiKhoanModel = new TaiKhoan($this->pdo);
                $taiKhoanModel->saveThongTinKhachHang($email, [
                    'ho_ten' => trim((string)($user['ho_ten'] ?? '')),
                    'gioi_tinh' => $gioiTinh,
                    'nam_sinh' => $year,
                    'so_dien_thoai' => '',
                    'dia_chi' => '',
                ]);
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        // Trả JSON cho frontend goiy.php. JSON_INVALID_UTF8_SUBSTITUTE giúp tránh lỗi JSON rỗng khi có text encoding xấu.
        echo json_encode([
            'ok' => true,
            'count' => count($results),
            'data' => $results,
            'advice_text' => $adviceText,
            'cached' => !empty($hybridResult['cached']),
            'search_mode' => $searchMode,
            'query' => trim((string)($hybridResult['query'] ?? $queryText ?? '')),
            'ai' => [
                'enabled' => !empty($aiResult['ok']),
                'message' => (string)($aiResult['message'] ?? ''),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}






