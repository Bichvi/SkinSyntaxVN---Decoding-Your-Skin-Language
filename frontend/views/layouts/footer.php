<?php
$successfulLoginMethod = null;
$successfulLoginMethodCandidate = is_logged_in() ? ($homeSuccessfulLoginMethod ?? $_SESSION['successful_login_method'] ?? null) : null;
if (is_string($successfulLoginMethodCandidate)
    && in_array($successfulLoginMethodCandidate, ['google', 'facebook', 'email'], true)) {
  $successfulLoginMethod = $successfulLoginMethodCandidate;
  unset($_SESSION['successful_login_method']);
}
?>
<script>
  window.SkinSyntaxLastUsedLogin = {
    successfulMethod: <?= json_encode($successfulLoginMethod, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>
  };
</script>
<script src="<?= BASE_URL ?>/assets/js/last-used-login.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/last-used-login.js') ?: '1' ?>" defer></script>
<script src="<?= BASE_URL ?>/assets/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/live-search.js"></script>
<script src="<?= BASE_URL ?>/assets/js/smart-search.js"></script>
<script src="<?= h($loadingAssets ?? BASE_URL . '/assets') ?>/js/live-filter.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/live-filter.js') ?: '1' ?>"></script>
<script>
  window.SkinSyntaxFavoriteConfig = {
    loggedIn: <?= is_logged_in() ? 'true' : 'false' ?>,
    endpoint: <?= json_encode(BASE_URL . '/index.php?r=favorite_toggle', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>,
    loginUrl: <?= json_encode(BASE_URL . '/index.php?r=dangnhap', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>
  };
</script>
<script src="<?= BASE_URL ?>/assets/js/favorites.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/favorites.js') ?: '2' ?>"></script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/chat-purchase.css?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/css/chat-purchase.css') ?: '1' ?>">
</main>

<footer class="site-footer">
  <div class="container">
    <section class="site-footer__cta">
      <div>
        <h2 class="site-footer__title">Mua mỹ phẩm có định hướng hơn: tìm nhanh, hiểu da rõ và giữ mọi dữ liệu chăm da trong cùng một tài khoản.</h2>
      </div>
      <div class="site-footer__cta-actions">
        <a class="btn btn-brand" href="<?= BASE_URL ?>/index.php?r=goiy">Nhận gợi ý routine</a>
        <a class="btn btn-outline-brand" href="<?= BASE_URL ?>/index.php?r=tatca">Khám phá sản phẩm</a>
      </div>
    </section>

    <section class="site-footer__topline">
      <?php $footerPhone = class_exists('SupportKnowledge') ? (SupportKnowledge::contact()['phone'] ?? '') : ''; if ($footerPhone !== ''): ?><div class="site-footer__service-pill"><i class="fas fa-phone-volume"></i> Hotline hỗ trợ: <?= h($footerPhone) ?></div><?php endif; ?>
      <div class="site-footer__service-pill"><i class="fas fa-truck-fast"></i> Giao hàng nhanh, theo dõi đơn rõ ràng</div>
      <div class="site-footer__service-pill"><i class="fas fa-shield-heart"></i> Sản phẩm rõ nguồn gốc, hỗ trợ tận tâm</div>
      <div class="site-footer__socials">
        <a href="https://www.facebook.com/conmeosuagaugauuu/" aria-label="Facebook" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-facebook-f"></i></a>
        <a href="https://www.youtube.com/@conmeosuagaugauuu" aria-label="YouTube" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-youtube"></i></a>
        <a href="https://www.instagram.com/bdefhijkp/" aria-label="Instagram" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-instagram"></i></a>
      </div>
    </section>

    <section class="site-footer__body">
      <div class="site-footer__brand">
        <a class="brand-lockup brand-lockup--footer" href="<?= BASE_URL ?>/index.php">
          <span class="brand-lockup__mark">S</span>
          <span class="brand-lockup__copy">
            <strong>SkinSyntax</strong>
            <small>Decoding Your Skin Language</small>
          </span>
        </a>
        <p class="site-footer__desc">
          Nền tảng khám phá mỹ phẩm tập trung vào trải nghiệm tìm kiếm, hồ sơ da, loyalty và gợi ý routine cá nhân hóa cho người dùng Việt.
        </p>
        <div class="site-footer__trust">
          <span><i class="fas fa-badge-check"></i> Lọc theo hồ sơ da</span>
          <span><i class="fas fa-stars"></i> Gợi ý theo khảo sát</span>
          <span><i class="fas fa-layer-group"></i> Quy trình mua sắm rõ ràng</span>
        </div>
      </div>

      <div class="site-footer__links">
        <div>
          <h6>Khám phá</h6>
          <a href="<?= BASE_URL ?>/index.php?r=home">Trang chủ</a>
          <a href="<?= BASE_URL ?>/index.php?r=tatca">Tất cả sản phẩm</a>
          <a href="<?= BASE_URL ?>/index.php?r=goiy">Gợi ý routine</a>
          <a href="<?= BASE_URL ?>/index.php?r=giohang">Giỏ hàng</a>
        </div>
        <div>
          <h6>Tài khoản</h6>
          <a href="<?= BASE_URL ?>/index.php?r=hoso">Hồ sơ cá nhân</a>
          <a href="<?= BASE_URL ?>/index.php?r=favorite_list">Sản phẩm yêu thích</a>
          <a href="<?= BASE_URL ?>/index.php?r=dangnhap">Đăng nhập</a>
          <a href="#" data-bs-toggle="modal" data-bs-target="#authModal" data-auth-tab="register">Đăng ký</a>
          <a href="<?= BASE_URL ?>/index.php?r=thanhtoan">Thanh toán</a>
        </div>
        <div>
          <h6>Hỗ trợ &amp; chính sách</h6>
          <a href="<?= BASE_URL ?>/index.php?r=tro_giup">Trung tâm trợ giúp</a>
          <a href="<?= BASE_URL ?>/index.php?r=he_thong_cua_hang">Hệ thống cửa hàng</a>
          <a href="<?= BASE_URL ?>/index.php?r=chinh_sach_van_chuyen">Giao hàng</a>
          <a href="<?= BASE_URL ?>/index.php?r=doi_tra_hoan_tien">Đổi trả &amp; hoàn tiền</a>
          <a href="<?= BASE_URL ?>/index.php?r=bao_hanh">Bảo hành sản phẩm</a>
          <a href="<?= BASE_URL ?>/index.php?r=chinh_sach_bao_mat">Chính sách bảo mật</a>
          <a href="<?= BASE_URL ?>/index.php?r=dieu_kien_giao_dich">Điều khoản sử dụng</a>
        </div>
      </div>
    </section>

    <section class="site-footer__bottom">
      <span>SkinSyntax © 2026</span>
      <span>Nền tảng mỹ phẩm &amp; chăm sóc da dễ hiểu</span>
      <span>Decoding Your Skin Language</span>
    </section>
  </div>
</footer>
<button type="button" class="back-to-top" data-back-to-top aria-label="Lên đầu trang" title="Lên đầu trang">
  <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
</button>
<?php
global $pdo;
if ($pdo !== null) {
  $chatTemplateStarted=microtime(true);
  if(!class_exists('StorefrontTiming',false) || !StorefrontTiming::controlled('view.chatbot'))require __DIR__ . '/../components/ai_chat_widget.php';
  if(class_exists('StorefrontTiming',false))StorefrontTiming::finish('view.chatbot',$chatTemplateStarted);
  $chatTemplateStarted=microtime(true);
  if(!class_exists('StorefrontTiming',false) || !StorefrontTiming::controlled('view.support_chat'))require __DIR__ . '/../components/support_chat_widget.php';
  if(class_exists('StorefrontTiming',false))StorefrontTiming::finish('view.support_chat',$chatTemplateStarted);
}
?>
<script src="<?= BASE_URL ?>/assets/js/chat-purchase.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/chat-purchase.js') ?: '1' ?>"></script>
<script defer src="<?= BASE_URL ?>/assets/js/chat-viewport.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/chat-viewport.js') ?: '1' ?>"></script>
<script>
  (function () {
    function initFooterInteractions() {
    const backToTop = document.querySelector('[data-back-to-top]');
    if (backToTop) {
      let ticking = false;
      const updateBackToTop = function () {
        backToTop.classList.toggle('is-visible', window.scrollY > 520);
        ticking = false;
      };
      window.addEventListener('scroll', function () {
        if (!ticking) {
          window.requestAnimationFrame(updateBackToTop);
          ticking = true;
        }
      }, { passive: true });
      updateBackToTop();
      backToTop.addEventListener('click', function () {
        window.scrollTo({
          top: 0,
          behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'
        });
      });
      updateBackToTop();
    }
    // Chỉ cho phép một menu tiện ích trên header mở tại một thời điểm.
    const utilityDropdowns = Array.from(document.querySelectorAll('.utility-dropdown'));
    utilityDropdowns.forEach(function (dropdown) {
      dropdown.addEventListener('toggle', function () {
        if (!dropdown.open) return;
        utilityDropdowns.forEach(function (other) {
          if (other !== dropdown) other.open = false;
        });
      });
      dropdown.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !dropdown.open) return;
        dropdown.open = false;
        dropdown.querySelector('summary').focus();
      });
    });
    document.addEventListener('click', function (event) {
      if (event.target.closest('.utility-dropdown')) return;
      utilityDropdowns.forEach(function (dropdown) { dropdown.open = false; });
    });

    const showCartToast = function (message, ok) {
      let toast = document.querySelector('[data-cart-toast]');
      if (!toast) {
        toast = document.createElement('div');
        toast.setAttribute('data-cart-toast', 'true');
        toast.setAttribute('role', 'status');
        toast.style.pointerEvents = 'none';
        const isMobileScreen = window.innerWidth < 576;
        toast.style.position = 'fixed';
        if (isMobileScreen) {
          toast.style.left = '16px';
          toast.style.right = '16px';
          toast.style.bottom = '130px';
          toast.style.maxWidth = 'calc(100% - 32px)';
        } else {
          toast.style.right = '24px';
          toast.style.bottom = '24px';
          toast.style.maxWidth = '320px';
        }
        toast.style.zIndex = '2200';
        toast.style.padding = '12px 16px';
        toast.style.borderRadius = '12px';
        toast.style.boxShadow = '0 16px 38px rgba(15, 23, 42, 0.18)';
        toast.style.fontWeight = '700';
        toast.style.transition = 'opacity .2s ease, transform .2s ease';
        document.body.appendChild(toast);
      }
      toast.textContent = message || '';
      toast.style.background = ok ? '#0f8d63' : '#b42318';
      toast.style.color = '#fff';
      toast.style.opacity = '1';
      toast.style.transform = 'translateY(0)';
      window.clearTimeout(toast._timer);
      toast._timer = window.setTimeout(function () {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(8px)';
      }, 2600);
    };

    function bounceCartHeader() {
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      const cartIcon = document.getElementById('headerCartLink');
      if (cartIcon) {
        cartIcon.classList.remove('cart-bounce-anim');
        void cartIcon.offsetWidth;
        cartIcon.classList.add('cart-bounce-anim');
      }
    }

    function animateFlyToCart(form, button) {
      const cartIcon = document.getElementById('headerCartLink');
      if (!cartIcon || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

      const card = form.closest('.product-card, .goiy-product-card, .rcm-product-card, .flash-product, article') || form.parentElement;
      let sourceImg = card ? card.querySelector('img') : null;

      const targetRect = cartIcon.getBoundingClientRect();
      let startX = 0, startY = 0, imgUrl = '';

      if (sourceImg) {
        const imgRect = sourceImg.getBoundingClientRect();
        startX = imgRect.left + imgRect.width / 2;
        startY = imgRect.top + imgRect.height / 2;
        imgUrl = sourceImg.src;
      } else if (button) {
        const btnRect = button.getBoundingClientRect();
        startX = btnRect.left + btnRect.width / 2;
        startY = btnRect.top + btnRect.height / 2;
      } else {
        return;
      }

      const flyEl = document.createElement(imgUrl ? 'img' : 'div');
      if (imgUrl) {
        flyEl.src = imgUrl;
      } else {
        flyEl.innerHTML = '<i class="fa-solid fa-cart-shopping text-white"></i>';
        flyEl.style.background = 'linear-gradient(135deg, #215427 0%, #162F18 100%)';
        flyEl.style.display = 'flex';
        flyEl.style.alignItems = 'center';
        flyEl.style.justifyContent = 'center';
      }

      flyEl.className = 'flying-cart-item';
      flyEl.style.cssText = `
        position: fixed;
        top: ${startY - 25}px;
        left: ${startX - 25}px;
        width: 50px;
        height: 50px;
        object-fit: cover;
        border-radius: 50%;
        border: 2px solid #215427;
        box-shadow: 0 8px 24px rgba(33, 84, 39, 0.4);
        z-index: 99999;
        pointer-events: none;
        transition: all 0.75s cubic-bezier(0.18, 0.89, 0.32, 1.28);
        transform: scale(1);
        opacity: 1;
      `;

      document.body.appendChild(flyEl);

      requestAnimationFrame(function() {
        flyEl.style.top = `${targetRect.top + targetRect.height / 2 - 12}px`;
        flyEl.style.left = `${targetRect.left + targetRect.width / 2 - 12}px`;
        flyEl.style.width = '24px';
        flyEl.style.height = '24px';
        flyEl.style.transform = 'scale(0.2) rotate(360deg)';
        flyEl.style.opacity = '0.3';
      });

      setTimeout(function() {
        if (flyEl && flyEl.parentNode) {
          flyEl.parentNode.removeChild(flyEl);
        }
        bounceCartHeader();
      }, 760);
    }

    let detailCartPending = false;
    document.addEventListener('submit', function (event) {
      const form = event.target;
      if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;
      
      let rawAction = form.getAttribute('action') || form.action || 'index.php?r=them_gio_hang_ajax';
      if (rawAction.startsWith('/index.php') && window.location.pathname.includes('/index.php')) {
        const pathPrefix = window.location.pathname.substring(0, window.location.pathname.indexOf('/index.php'));
        rawAction = pathPrefix + rawAction;
      }
      const targetUrl = new URL(rawAction, window.location.href).href;

      const hasAddCartAction = form.querySelector('input[name="action"][value="add_to_cart"]') || targetUrl.includes('them_gio_hang');
      const hasProductId = form.querySelector('input[name="product_id"]') || form.querySelector('input[name="ma_san_pham"]');
      if (!hasAddCartAction || !hasProductId) return;

      event.preventDefault();
      const button = (event.submitter && event.submitter.matches('button, input[type="submit"]')) ? event.submitter : form.querySelector('button[type="submit"]');
      if (button && button.disabled) return;
      const detailAction = form.dataset.detailCart;
      if (detailAction && detailCartPending) return;

      const data = new FormData(form);
      if (event.submitter && event.submitter.name && !data.has(event.submitter.name)) {
        data.append(event.submitter.name, event.submitter.value);
      }

      const buyNowInput = form.querySelector('input[name="buy_now"]');
      const isBuyNow = data.get('buy_now') === '1' || (buyNowInput && buyNowInput.value === '1');

      if (!isBuyNow) {
        animateFlyToCart(form, button);
      }

      if (button) button.disabled = true;
      if (detailAction) {
        detailCartPending = true;
        document.dispatchEvent(new CustomEvent('skinsyntax:detail-cart-pending', {detail: detailAction}));
      }

      let redirecting = false;
      fetch(targetUrl, {
        method: 'POST',
        body: data,
        headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
      })
        .then(function (response) {
          return response.text().then(function (text) {
            try {
              const json = JSON.parse(text);
              if (!response.ok) {
                console.error('Add cart HTTP error', response.status, json);
              }
              return json;
            } catch (error) {
              console.error('Add cart invalid JSON response', {
                status: response.status,
                responseText: text,
                error: error
              });
              return {ok: false, message: 'Lỗi phản hồi từ server (' + (response.status || 'JSON') + '): ' + text.trim().substring(0, 120)};
            }
          });
        })
        .then(function (json) {
          if (json.ok) {
            window.updateSkinSyntaxCartCount(json.cart_count);
            if (typeof window.notifySynaCartAdded === 'function') {
              window.notifySynaCartAdded({ cartCount: json.cart_count });
            }
            const synaHero = document.querySelector('[data-syna-hero]');
            if (synaHero) synaHero.setAttribute('data-syna-cart-added', String(Date.now()));
            document.dispatchEvent(new CustomEvent('skinsyntax:cart-added', {
              detail: { cartCount: json.cart_count }
            }));
          }
          if (json.ok && (json.redirect_url || isBuyNow)) {
            redirecting = true;
            if (detailAction) {
              window.addEventListener('pageshow', (event) => {
                if (event.persisted) resetDetailCart();
              }, {once: true});
            }
            window.location.href = json.redirect_url || ('<?= BASE_URL ?>/index.php?r=giohang');
            return;
          }
          showCartToast(json.message || (json.ok ? 'Đã thêm sản phẩm vào giỏ hàng' : 'Không thể thêm sản phẩm'), !!json.ok);
          if (json.ok && typeof json.cart_count !== 'undefined') {
            bounceCartHeader();
          }
        })
        .catch(function (error) {
          console.error('Add cart request failed', error);
          showCartToast('Không thể gửi yêu cầu: ' + (error.message || error), false);
        })
        .finally(function () {
          if (button && (!redirecting || !detailAction)) button.disabled = false;
          if (detailAction && !redirecting) resetDetailCart();
        });

      function resetDetailCart() {
        if (button) button.disabled = false;
        detailCartPending = false;
        document.dispatchEvent(new CustomEvent('skinsyntax:detail-cart-pending', {detail: ''}));
      }
    });

    if (!document.querySelector('[data-support-chat-widget]')) {
      document.querySelectorAll('[data-support-chat-toggle]').forEach(function (button) {
        button.addEventListener('click', function (event) {
          event.preventDefault();
          window.location.href = '<?= BASE_URL ?>/index.php?r=lichsuchat';
        });
      });
    }
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initFooterInteractions, { once: true });
    } else {
      initFooterInteractions();
    }
  })();
</script>

<?php
$salePopupEnabled = function_exists('get_top_10_sale_products');
?>

<!-- Context-aware discounted product suggestion -->
<style>
@keyframes cartBounceAnim {
  0% { transform: scale(1); }
  40% { transform: scale(1.35) rotate(-10deg); color: #215427; }
  70% { transform: scale(0.95) rotate(5deg); }
  100% { transform: scale(1); }
}

.cart-bounce-anim {
  animation: cartBounceAnim 0.65s cubic-bezier(0.175, 0.885, 0.32, 1.275) !important;
}

@keyframes pulseGlowBtn {
  0% {
    box-shadow: 0 0 0 0 rgba(33, 84, 39, 0.45), 0 4px 14px rgba(33, 84, 39, 0.25);
  }
  70% {
    box-shadow: 0 0 0 10px rgba(33, 84, 39, 0), 0 6px 20px rgba(33, 84, 39, 0.4);
  }
  100% {
    box-shadow: 0 0 0 0 rgba(33, 84, 39, 0), 0 4px 14px rgba(33, 84, 39, 0.25);
  }
}

@keyframes shimmerSweep {
  0% { transform: translateX(-150%) rotate(25deg); }
  100% { transform: translateX(250%) rotate(25deg); }
}

.btn-buy-now-pulse,
.btn-product-buy {
  position: relative !important;
  overflow: hidden !important;
  animation: pulseGlowBtn 2.6s infinite ease-in-out !important;
  transition: transform 0.22s ease, filter 0.22s ease !important;
}

.btn-buy-now-pulse:hover,
.btn-product-buy:hover {
  transform: scale(1.05) translateY(-1px) !important;
  filter: brightness(1.1) !important;
}

.btn-buy-now-pulse::after,
.btn-product-buy::after {
  content: '';
  position: absolute;
  top: -50%;
  left: -50%;
  width: 200%;
  height: 200%;
  background: linear-gradient(
    60deg,
    rgba(255, 255, 255, 0) 20%,
    rgba(255, 255, 255, 0.4) 50%,
    rgba(255, 255, 255, 0) 80%
  );
  transform: rotate(25deg);
  animation: shimmerSweep 3.2s infinite linear;
  pointer-events: none;
}
</style>

<?php if ($salePopupEnabled): ?>
<div id="topSalesToast" class="top-sales-toast shadow-lg rounded-4 p-3 d-flex align-items-center gap-3" inert style="position: fixed; bottom: 24px; left: 24px; z-index: 1040; background: rgba(255, 255, 255, 0.98); backdrop-filter: blur(14px); border: 1.5px solid #C5DAC8; box-shadow: 0 16px 36px rgba(33, 84, 39, 0.2); width: 380px; max-width: calc(100vw - 48px); transform: translateY(160px); opacity: 0; transition: opacity 0.25s ease, transform 0.35s ease; pointer-events: auto;">
  <a id="topSalesToastLink" href="#" class="d-block flex-shrink-0 position-relative" style="width: 64px; height: 64px; border-radius: 12px; overflow: hidden; background: #F8FAF8; border: 1px solid #E2EADF;">
    <img id="topSalesToastImg" src="<?= h(default_placeholder_image()) ?>" alt="Sản phẩm ưu đãi" data-image-placeholder="<?= h(default_placeholder_image()) ?>" onerror="this.onerror=null; this.src=this.dataset.imagePlaceholder;" style="width: 100%; height: 100%; object-fit: cover;">
    <span id="topSalesToastBadge" class="position-absolute" style="top: 2px; left: 2px; background: linear-gradient(135deg, #E11D48 0%, #F43F5E 100%); color: #FFF; font-weight: 800; font-size: 0.65rem; padding: 2px 6px; border-radius: 999px;">-0%</span>
  </a>
  <div class="flex-grow-1 overflow-hidden" style="line-height: 1.3;">
    <div class="d-flex align-items-center justify-content-between mb-1">
      <span class="badge rounded-pill" style="background: #EAF0EB; color: #215427; font-size: 0.68rem; font-weight: 800;" id="topSalesToastLabel"><i class="fa-solid fa-wand-magic-sparkles me-1" aria-hidden="true"></i>GỢI Ý CHO BẠN</span>
      <span class="text-muted extra-small text-truncate" style="font-size: 0.7rem; max-width: 132px;" id="topSalesToastRank">Ưu đãi đang có</span>
    </div>
    <h6 class="fw-bold text-dark text-truncate mb-1" id="topSalesToastName" style="font-size: 0.85rem;">Tên sản phẩm</h6>
    <div class="d-flex align-items-baseline gap-2">
      <strong class="fw-bold" style="color: #215427; font-size: 0.95rem;" id="topSalesToastPrice">0đ</strong>
      <span class="text-muted text-decoration-line-through extra-small" style="font-size: 0.75rem;" id="topSalesToastMarket">0đ</span>
    </div>
  </div>
  <div class="d-flex flex-column gap-1 ms-1 flex-shrink-0">
    <div class="d-flex align-items-center gap-1 justify-content-end mb-auto">
      <button type="button" class="btn btn-sm btn-link text-muted p-0 text-decoration-none extra-small" onclick="muteSalesToast10Min()" style="font-size: 0.68rem; white-space: nowrap;" title="Tắt thông báo popup trong 10 phút">
        <i class="fa-solid fa-bell-slash me-1"></i>Tắt 10p
      </button>
      <button type="button" class="btn-close" data-sale-toast-dismiss style="font-size: 0.65rem;" aria-label="Đóng ưu đãi"></button>
    </div>
    <form id="topSalesToastForm" method="post" action="<?= BASE_URL ?>/index.php?r=them_gio_hang_ajax" class="m-0">
      <input type="hidden" name="action" value="add_to_cart">
      <input type="hidden" name="buy_now" value="1">
      <input type="hidden" name="product_id" id="topSalesToastInputId" value="">
      <input type="hidden" name="quantity" value="1">
      <button type="submit" class="btn btn-sm text-white fw-bold btn-buy-now-pulse" style="background: linear-gradient(135deg, #215427 0%, #162F18 100%); border-radius: 999px; font-size: 0.72rem; padding: 5px 10px; border: none; white-space: nowrap;"> Mua Ngay</button>
    </form>
    <a id="topSalesToastAll" class="top-sales-toast__all" href="<?= BASE_URL ?>/index.php?r=product_collection&amp;type=discount">Xem tất cả</a>
  </div>
</div>

<script>
function setSalesToastVisible(toast, visible) {
  toast.style.transform = visible ? 'translateY(0)' : 'translateY(160px)';
  toast.style.opacity = visible ? '1' : '0';
  toast.inert = !visible;
}

window.isSalesToastMuted = function() {
  const mutedUntil = localStorage.getItem('hideSalesToastUntil');
  if (!mutedUntil) return false;
  if (Date.now() > parseInt(mutedUntil, 10)) {
    localStorage.removeItem('hideSalesToastUntil');
    return false;
  }
  return true;
};

window.muteSalesToast10Min = function() {
  const tenMinutesMs = 10 * 60 * 1000;
  localStorage.setItem('hideSalesToastUntil', String(Date.now() + tenMinutesMs));
  const toast = document.getElementById('topSalesToast');
  if (toast) {
    setSalesToastVisible(toast, false);
  }
  window.dispatchEvent(new Event('salesToastMuteChanged'));
};

window.unmuteSalesToast = function() {
  localStorage.removeItem('hideSalesToastUntil');
  window.dispatchEvent(new Event('salesToastMuteChanged'));
};

document.addEventListener('DOMContentLoaded', async function () {
  let topSalesData;
  try {
    if (document.readyState !== 'complete') await new Promise(resolve => window.addEventListener('load', resolve, {once:true}));
    await new Promise(resolve => 'requestIdleCallback' in window ? requestIdleCallback(resolve, {timeout:3000}) : setTimeout(resolve, 0));
    if (document.hidden) return;
    const response = await fetch(<?= json_encode(BASE_URL . '/index.php?r=home&sale_toast=1', JSON_UNESCAPED_SLASHES) ?>,
      {credentials:'same-origin',cache:'no-store',priority:'low',signal:AbortSignal.timeout(5000)});
    if (!response.ok) return;
    topSalesData = await response.json();
  } catch { return; }
  const toast = document.getElementById('topSalesToast');
  const imgEl = document.getElementById('topSalesToastImg');
  const badgeEl = document.getElementById('topSalesToastBadge');
  const nameEl = document.getElementById('topSalesToastName');
  const priceEl = document.getElementById('topSalesToastPrice');
  const marketEl = document.getElementById('topSalesToastMarket');
  const rankEl = document.getElementById('topSalesToastRank');
  const labelEl = document.getElementById('topSalesToastLabel');
  const linkEl = document.getElementById('topSalesToastLink');
  const inputId = document.getElementById('topSalesToastInputId');
  const allLink = document.getElementById('topSalesToastAll');

  if (!toast || !topSalesData || !topSalesData.length) return;
  setSalesToastVisible(toast, false);
  toast.querySelector('[data-sale-toast-dismiss]').addEventListener('click', () => setSalesToastVisible(toast, false));

  let index = 0;
  function formatVnd(amount) {
    return new Intl.NumberFormat('vi-VN').format(amount) + 'đ';
  }

  function populateToastData(item, rankIndex) {
    if (!item) return;
    if (imgEl) { imgEl.src = item.image || ''; imgEl.alt = item.name || ''; }
    if (badgeEl) badgeEl.textContent = '-' + (item.discount || 0) + '%';
    if (nameEl) nameEl.textContent = item.name || '';
    if (priceEl) priceEl.textContent = formatVnd(item.price || 0);
    if (marketEl) marketEl.textContent = item.market_price > item.price ? formatVnd(item.market_price) : '';
    const personalized = item.personalized === true;
    if (allLink) {
      allLink.href = personalized ? '<?= BASE_URL ?>/index.php?r=goiy' : '<?= BASE_URL ?>/index.php?r=product_collection&type=discount';
    }
    if (labelEl) {
      labelEl.lastChild.textContent = personalized ? 'GỢI Ý CHO BẠN' : 'ƯU ĐÃI ĐANG CÓ';
    }
    if (rankEl) rankEl.textContent = item.reason || ('Ưu đãi ' + (rankIndex + 1));
    if (linkEl) linkEl.href = item.detail_url || '#';
    if (inputId) inputId.value = item.id || '';
  }

  // Populate first product immediately so inputId has a valid product ID from start
  populateToastData(topSalesData[0], 0);

  function showNextSaleProduct() {
    if (window.isSalesToastMuted && window.isSalesToastMuted()) return;
    if (toast.contains(document.activeElement)) return;
    const item = topSalesData[index % topSalesData.length];
    if (!item) return;

    populateToastData(item, index % topSalesData.length);

    setSalesToastVisible(toast, true);

    setTimeout(() => {
      if (!toast.contains(document.activeElement)) setSalesToastVisible(toast, false);
    }, 6000);

    index++;
  }

  setTimeout(showNextSaleProduct, 2500);
  setInterval(showNextSaleProduct, 14000);
});
</script>
<?php endif; ?>
<?php
$storefrontCacheScope = is_callable(['StorefrontLoadingShell','sessionCacheScope'])
    ? StorefrontLoadingShell::sessionCacheScope() : '';
?>
<script src="<?= h(($loadingAssets ?? BASE_URL . '/assets') . '/js/auth-login.js?v=1') ?>" defer></script>
<script src="<?= h(($loadingAssets ?? BASE_URL . '/assets') . '/js/storefront-swr-contract.js?v=3') ?>" defer></script>
<script src="<?= h(($loadingAssets ?? BASE_URL . '/assets') . '/js/home-preview.js?v=4') ?>" data-storefront-client
        data-base="<?= h(BASE_URL . '/index.php') ?>" data-private-scope="<?= h($storefrontCacheScope) ?>" data-prefetch="on" defer></script>
<script src="<?= h(($loadingAssets ?? BASE_URL . '/assets') . '/js/product-prefetch.js?v=4') ?>" defer></script>
<script src="<?= h(($loadingAssets ?? BASE_URL . '/assets') . '/js/site-preview-contract.js?v=1') ?>" defer></script>
<script src="<?= h(($loadingAssets ?? BASE_URL . '/assets') . '/js/admin-preview.js?v=7') ?>" data-site-preview-client data-base="<?= h(BASE_URL . '/') ?>" defer></script>
<script defer src="<?= BASE_URL ?>/assets/js/page-refresh.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/page-refresh.js') ?: '1' ?>"></script>
<script>
  if ('serviceWorker' in navigator && (window.isSecureContext || location.hostname === 'localhost')) {
    // The footer is already parsed. Do not wait for every external image/chat
    // resource to finish before enabling the first hover/navigation cache.
    navigator.serviceWorker.register('<?= h(BASE_URL . '/index.php?r=pwa_sw') ?>', { scope: '<?= h(BASE_URL . '/') ?>' })
      .catch(function (error) { console.debug('SkinSyntax PWA unavailable:', error); });
  }
</script>
</body>
</html>
