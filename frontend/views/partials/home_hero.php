<?php
// Extract user display name for mascot greeting (Priority: nickname -> display_name -> first_name -> preferred_name -> ten -> ho_ten -> 'bạn')
$sessionUser = is_array($_SESSION['user'] ?? null) ? $_SESSION['user'] : [];
$displayNameCandidate = trim((string)(
    $sessionUser['nickname'] ?? 
    $sessionUser['display_name'] ?? 
    $sessionUser['first_name'] ?? 
    $sessionUser['preferred_name'] ?? 
    $sessionUser['ten'] ?? 
    $sessionUser['ho_ten'] ?? 
    $userProfile['ho_ten'] ?? 
    $sessionUser['name'] ?? ''
));

$synaGreetingName = 'bạn';
if ($displayNameCandidate !== '') {
    $parts = preg_split('/\s+/', $displayNameCandidate);
    if (count($parts) >= 3) {
        $synaGreetingName = implode(' ', array_slice($parts, -2));
    } else {
        $synaGreetingName = $displayNameCandidate;
    }
}

// Build speech bubble sentence sequence
if ($isLoggedIn && $synaGreetingName !== 'bạn') {
    $synaSpeechSentences = [
        "Hi " . $synaGreetingName . ", mừng bạn ghé SYNA nha!",
        "Hôm nay da bạn thế nào rồi?",
        "Da đang khô, nổi mụn hay cần phục hồi?",
        "Khám phá làn da của bạn, SYNA tìm vài món phù hợp nhé!"
    ];
} else {
    $synaSpeechSentences = [
        "Hi bạn, mừng bạn ghé SYNA nha!",
        "Hôm nay da bạn thế nào rồi?",
        "Da đang khô, nổi mụn hay cần phục hồi?",
        "Khám phá làn da của bạn, SYNA tìm vài món phù hợp nhé!"
    ];
}
?>
  <!-- 1. HERO SECTION -->
  <section class="hero-skinsyntax mb-5" data-syna-hero data-syna-base-url="<?= h(BASE_URL) ?>" data-syna-speech="<?= h(json_encode($synaSpeechSentences, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-syna-survey-completed="<?= !empty($synaSurveyCompleted) ? '1' : '0' ?>" style="background: linear-gradient(120deg, #174C3A 0%, #215F47 58%, #174333 100%) !important; border-radius: 20px; color: #FFFFFF !important; padding: 40px 44px; position: relative; overflow: hidden; box-shadow: 0 12px 32px rgba(23, 76, 58, 0.18); min-height: 440px;">
    <div class="row align-items-center">
      <div class="col-lg-7 col-md-7">
        <div class="hero-skincare-badge mb-3" style="background: rgba(255,255,255,0.14) !important; border: 1px solid rgba(255,255,255,0.28) !important; color: #FFFFFF !important;">
          <span class="badge-dot" style="background: #84A98C !important;"></span>
          <span>Skincare cho phiên bản tốt hơn mỗi ngày</span>
        </div>
        
        <h1 class="hero-headline mb-3" style="color: #FFFFFF !important;">
          Skincare hiểu<br>làn da của bạn.
        </h1>
        
        <p class="hero-description mb-4" style="color: rgba(255,255,255,0.85) !important;">
          Khám phá mỹ phẩm phù hợp dựa trên hồ sơ da, vấn đề da và routine cá nhân của bạn.
        </p>

        <div class="d-flex flex-wrap align-items-center gap-3 mb-4 pb-2">
          <a href="<?= BASE_URL ?>/index.php?r=tatca" class="btn btn-hero-primary" style="background: #FFFFFF !important; color: #174C3A !important; font-weight: 700; font-size: 0.92rem; padding: 11px 24px; border-radius: 10px; border: none; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; box-shadow: 0 4px 12px rgba(0,0,0,0.12);">
            Khám phá sản phẩm
          </a>
          <a href="<?= BASE_URL ?>/index.php?r=khaosat" class="btn btn-hero-secondary" style="background: rgba(255,255,255,0.15) !important; color: #FFFFFF !important; font-weight: 700; font-size: 0.92rem; padding: 11px 24px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.35) !important; text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">
            Khám phá làn da của bạn
          </a>
          <a href="<?= BASE_URL ?>/index.php?r=khaosatnhanh" class="btn btn-hero-quick" style="background: #D8F3DC !important; color: #174C3A !important; font-weight: 800; font-size: 0.92rem; padding: 11px 20px; border-radius: 10px; border: 1px solid rgba(216,243,220,0.9) !important; text-decoration: none; display: inline-flex; align-items: center; justify-content: center;" aria-label="Khảo sát nhanh tình trạng da hôm nay">
            <span aria-hidden="true">⚡</span>&nbsp;Khảo sát nhanh
          </a>
        </div>

        <div class="hero-trust-items row row-cols-1 row-cols-sm-3 g-3 pt-3 border-top" style="border-top-color: rgba(255,255,255,0.2) !important;">
          <div class="col d-flex align-items-center gap-2.5">
            <div class="trust-icon-box" style="background: rgba(255,255,255,0.16) !important; color: #FFFFFF !important;">
              <i class="fas fa-shield-halved"></i>
            </div>
            <div>
              <div class="trust-title" style="color: #FFFFFF !important;">Sản phẩm chính hãng</div>
              <div class="trust-subtitle" style="color: rgba(255,255,255,0.72) !important;">An tâm mua sắm</div>
            </div>
          </div>

          <div class="col d-flex align-items-center gap-2.5">
            <div class="trust-icon-box" style="background: rgba(255,255,255,0.16) !important; color: #FFFFFF !important;">
              <i class="fas fa-truck-fast"></i>
            </div>
            <div>
              <div class="trust-title" style="color: #FFFFFF !important;">Giao hàng nhanh</div>
              <div class="trust-subtitle" style="color: rgba(255,255,255,0.72) !important;">Toàn quốc</div>
            </div>
          </div>

          <div class="col d-flex align-items-center gap-2.5">
            <div class="trust-icon-box" style="background: rgba(255,255,255,0.16) !important; color: #FFFFFF !important;">
              <i class="fas fa-headset"></i>
            </div>
            <div>
              <div class="trust-title" style="color: #FFFFFF !important;">Hỗ trợ tận tâm</div>
              <div class="trust-subtitle" style="color: rgba(255,255,255,0.72) !important;">Luôn đồng hành cùng bạn</div>
            </div>
          </div>
        </div>
      </div>

      <!-- SYNA INTERACTIVE MASCOT STAGE COMPONENT -->
      <div class="col-lg-5 col-md-5 mt-4 mt-md-0 text-center d-flex align-items-center justify-content-center">
        <div class="syna-mascot-stage" data-syna-mascot>
          <div class="syna-visual-bg"></div>

          <div class="syna-speech-bubble-wrap">
            <div class="syna-speech-bubble" role="status" aria-live="polite">
              <span class="syna-typewriter-text" id="synaTypewriterText"></span><span class="syna-typewriter-cursor"></span>
            </div>
            <div class="syna-stage-actions">
              <button type="button" class="syna-ask-button" data-syna-open-chat aria-label="Mở chatbot và hỏi SYNA">
                <i class="fas fa-comment-dots" aria-hidden="true"></i>
                <span>Hỏi SYNA</span>
              </button>
              <span class="syna-stage-hint">Tư vấn theo nhu cầu của bạn</span>
            </div>
          </div>

          <div class="syna-mascot-img-wrap">
            <button type="button" class="syna-mascot-button" id="synaMascotButton" data-syna-open-chat aria-label="Mở chatbot SYNA">
              <img src="<?= BASE_URL ?>/assets/images/syna_talking_2-storefront-v1.webp" alt="SYNA, trợ lý chăm sóc da của SkinSyntax" class="syna-mascot-img state-idle" id="synaMascotImg" width="300" height="360" decoding="async" fetchpriority="high">
            </button>
          </div>
        </div>
      </div>
    </div>
  </section>

  <script src="<?= BASE_URL ?>/assets/js/syna-mascot.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/syna-mascot.js') ?: '1' ?>" defer></script>
