</div>

<?php
$successfulLoginMethod = null;
$successfulLoginMethodCandidate = is_logged_in() ? ($_SESSION['successful_login_method'] ?? null) : null;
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
<script src="<?= BASE_URL ?>/assets/js/last-used-login.js?v=<?= @filemtime(dirname(__DIR__, 3) . '/public/assets/js/last-used-login.js') ?: '1' ?>" defer></script>
<script src="<?= BASE_URL ?>/assets/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/live-filter.js?v=<?= @filemtime(dirname(__DIR__, 3) . '/public/assets/js/live-filter.js') ?: '1' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // AsmrProg Theme Switcher (Light / Dark Mode Pill)
    var themeToggleBtn = document.getElementById('themeToggleBtn');
    var sunOpt = document.getElementById('themeSunOpt');
    var moonOpt = document.getElementById('themeMoonOpt');

    var applyTheme = function(theme) {
        if (theme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
            if (sunOpt) sunOpt.classList.remove('active');
            if (moonOpt) moonOpt.classList.add('active');
        } else {
            document.documentElement.removeAttribute('data-theme');
            if (sunOpt) sunOpt.classList.add('active');
            if (moonOpt) moonOpt.classList.remove('active');
        }
        localStorage.setItem('skinsyntax_admin_theme', theme);
    };

    var currentTheme = localStorage.getItem('skinsyntax_admin_theme') || 'light';
    applyTheme(currentTheme);

    if (themeToggleBtn) {
        themeToggleBtn.addEventListener('click', function() {
            var activeTheme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            applyTheme(activeTheme);
        });
    }

    // Sidebar Collapsible State Toggle
    var sidebarToggleBtn = document.getElementById('sidebarToggleBtn');
    var backdrop = document.getElementById('sidebarBackdrop');

    var setSidebarButtonState = function(isExpanded) {
        if (!sidebarToggleBtn) return;
        sidebarToggleBtn.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');
        sidebarToggleBtn.setAttribute('aria-label', isExpanded ? 'Thu gọn thanh bên' : 'Mở rộng thanh bên');
        sidebarToggleBtn.setAttribute('title', isExpanded ? 'Thu gọn thanh bên' : 'Mở rộng thanh bên');
    };

    setSidebarButtonState(!document.documentElement.classList.contains('sidebar-is-collapsed'));

    var toggleSidebar = function() {
        if (window.innerWidth < 992) {
            var isMobileOpen = document.body.classList.toggle('mobile-sidebar-open');
            setSidebarButtonState(isMobileOpen);
        } else {
            var isCollapsed = document.documentElement.classList.toggle('sidebar-is-collapsed');
            localStorage.setItem('skinsyntax_admin_collapsed', isCollapsed ? 'true' : 'false');
            setSidebarButtonState(!isCollapsed);
        }
    };

    if (sidebarToggleBtn) {
        sidebarToggleBtn.addEventListener('click', toggleSidebar);
    }

    if (backdrop) {
        backdrop.addEventListener('click', function() {
            document.body.classList.remove('mobile-sidebar-open');
            setSidebarButtonState(false);
        });
    }

    // Existing Live Filter Focus State Handler
    var focusStateKey = 'adminLiveFilterFocusState';
    var saveFocusState = function (payload) {
        try {
            sessionStorage.setItem(focusStateKey, JSON.stringify(payload));
        } catch (e) {}
    };

    var readFocusState = function () {
        try {
            var raw = sessionStorage.getItem(focusStateKey);
            if (!raw) return null;
            sessionStorage.removeItem(focusStateKey);
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    };

    var focusState = readFocusState();
    if (focusState && focusState.fieldName && focusState.path === window.location.pathname) {
        var escapedName = (window.CSS && typeof window.CSS.escape === 'function') ? window.CSS.escape(focusState.fieldName) : focusState.fieldName.replace(/"/g, '\\"');
        var targetField = document.querySelector('form[data-live-filter="true"][method="get" i] [name="' + escapedName + '"]');
        if (targetField && typeof targetField.focus === 'function') {
            targetField.focus({ preventScroll: true });
            if (typeof targetField.setSelectionRange === 'function') {
                var cursor = Number.isInteger(focusState.cursor) ? focusState.cursor : String(targetField.value || '').length;
                targetField.setSelectionRange(cursor, cursor);
            }
        }
    }

    var forms = document.querySelectorAll('form[data-live-filter="true"][method="get" i]');
    forms.forEach(function (form) {
        // Form đã khai báo data-live-target do live-filter.js xử lý (AJAX, không tải lại trang).
        if (form.hasAttribute('data-live-target')) return;
        var debounceTimer = null;
        var scheduleSubmit = function (delay, target) {
            window.clearTimeout(debounceTimer);
            debounceTimer = window.setTimeout(function () {
                if (!form.checkValidity()) return;
                if (target && target.name) {
                    var cursorPos = (typeof target.selectionStart === 'number') ? target.selectionStart : String(target.value || '').length;
                    saveFocusState({
                        path: window.location.pathname,
                        fieldName: target.name,
                        cursor: cursorPos,
                    });
                }
                form.requestSubmit();
            }, delay);
        };

        form.addEventListener('input', function (event) {
            var target = event.target;
            if (!target || typeof target.matches !== 'function') return;
            if (target.matches('input[type="text"], input[type="search"], input[type="number"], textarea')) {
                scheduleSubmit(350, target);
            }
        });

        form.addEventListener('change', function (event) {
            var target = event.target;
            if (!target || typeof target.matches !== 'function') return;
            if (target.matches('select, input[type="checkbox"], input[type="radio"], input[type="date"], input[type="datetime-local"], input[type="month"], input[type="week"]')) {
                scheduleSubmit(100, target);
            }
        });
    });

    // Admin Notification Mark As Read AJAX Handler
    var notificationBtn = document.getElementById('adminNotificationButton');
    var notificationBadge = document.getElementById('adminNotificationBadge');
    var markAllReadBtn = document.getElementById('markAllReadBtn');

    var markNotificationsAsSeen = function() {
        if (notificationBadge) {
            notificationBadge.style.display = 'none';
        }
        fetch('index.php?r=admin_notifications_seen', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded'
            }
        }).then(function(res) {
            return res.json();
        }).then(function(data) {
            if (notificationBadge) {
                notificationBadge.remove();
            }
        }).catch(function(err) {
            console.log('Mark notification seen error:', err);
        });
    };

    if (notificationBtn) {
        notificationBtn.addEventListener('show.bs.dropdown', markNotificationsAsSeen);
        notificationBtn.addEventListener('click', markNotificationsAsSeen);
    }

    if (markAllReadBtn) {
        markAllReadBtn.addEventListener('click', function(e) {
            e.preventDefault();
            markNotificationsAsSeen();
        });
    }
});
</script>
<script src="<?= BASE_URL ?>/assets/js/admin-preview-contract.js?v=1" defer></script>
<script src="<?= BASE_URL ?>/assets/js/admin-preview.js?v=5" data-admin-preview-client data-base="<?= htmlspecialchars(BASE_URL . '/', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
