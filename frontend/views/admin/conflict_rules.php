<?php
// Quản lý luật xung đột thành phần. Biến từ AdminConflictRuleController::index(): $rulesData (mảng hoặc null), $csrfToken.
$rulesData = is_array($rulesData ?? null) ? $rulesData : null;
$crJson = $rulesData !== null ? json_encode($rulesData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : '';
$crApi = BASE_URL . '/index.php?r=admin_conflict_rules_api';
$crJs = dirname(__DIR__, 2) . '/public/assets/js/admin-conflict-rules.js';
?>
<div class="container-fluid py-3" id="conflictRulesApp" data-api="<?= h($crApi) ?>" data-csrf="<?= h($csrfToken ?? '') ?>" data-rules="<?= h($crJson) ?>">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1"><i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>Xung đột thành phần</h1>
            <p class="text-muted small mb-0">Luật cảnh báo khi giỏ hàng có hai sản phẩm chứa các hoạt chất không nên dùng chung. Luật "Gốc" chỉ xem, luật tùy chỉnh có thể thêm, sửa, tắt hoặc xóa.</p>
        </div>
        <button type="button" class="btn btn-primary" id="crAddBtn" <?= $rulesData === null ? 'disabled' : '' ?>><i class="bi bi-plus-lg me-1"></i>Thêm luật</button>
    </div>

    <?php if ($rulesData === null): ?>
        <div class="alert alert-danger">Không tải được danh sách luật từ dịch vụ AI. Vui lòng kiểm tra dịch vụ rồi tải lại trang.</div>
    <?php endif; ?>

    <div id="crAlert" class="alert d-none" role="alert"></div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" id="crTable">
                <thead class="table-light">
                    <tr><th>Mã luật</th><th>Nhóm A</th><th>Nhóm B</th><th>Mức độ</th><th>Thời điểm</th><th>Bằng chứng</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="crModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form class="modal-content" id="crForm" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h5" id="crModalTitle">Thêm luật</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6" id="crNameWrap">
                        <label class="form-label" for="crName">Tên luật</label>
                        <input type="text" class="form-control" id="crName" maxlength="60" placeholder="Ví dụ: Retinol với AHA">
                        <div class="form-text">Mã luật tự sinh: <code id="crIdPreview">custom_</code></div>
                        <div class="invalid-feedback" data-err="rule_id"></div>
                    </div>
                    <div class="col-md-6 d-none" id="crIdWrap">
                        <label class="form-label" for="crIdRead">Mã luật</label>
                        <input type="text" class="form-control" id="crIdRead" readonly>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="crEnabled" checked>
                            <label class="form-check-label" for="crEnabled">Bật luật</label>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Nhóm A (hoạt chất hoặc nhóm)</label>
                        <input type="search" class="form-control form-control-sm mb-1" id="crSearchA" placeholder="Tìm hoạt chất hoặc nhóm...">
                        <div class="border rounded p-2 cr-picker" id="crPickA" style="max-height:220px;overflow:auto"></div>
                        <div class="text-danger small d-none" data-err="a"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Nhóm B (hoạt chất hoặc nhóm)</label>
                        <input type="search" class="form-control form-control-sm mb-1" id="crSearchB" placeholder="Tìm hoạt chất hoặc nhóm...">
                        <div class="border rounded p-2 cr-picker" id="crPickB" style="max-height:220px;overflow:auto"></div>
                        <div class="text-danger small d-none" data-err="b"></div>
                    </div>
                    <div class="col-12"><div class="text-danger small d-none" data-err="pairs"></div></div>

                    <div class="col-md-4">
                        <label class="form-label" for="crSeverity">Mức độ</label>
                        <select class="form-select" id="crSeverity">
                            <option value="high">Cao</option><option value="medium" selected>Trung bình</option><option value="low">Thấp</option>
                        </select>
                        <div class="text-danger small d-none" data-err="severity"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="crTiming">Thời điểm</label>
                        <select class="form-select" id="crTiming">
                            <option value="same_routine">Cùng ngày</option><option value="same_session" selected>Cùng buổi</option><option value="ok_alternate_days">Ngày xen kẽ chấp nhận được</option>
                        </select>
                        <div class="text-danger small d-none" data-err="timing"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="crEvidence">Mức bằng chứng</label>
                        <select class="form-select" id="crEvidence">
                            <option value="strong">Mạnh</option><option value="moderate" selected>Vừa</option><option value="limited">Hạn chế</option>
                        </select>
                        <div class="text-danger small d-none" data-err="evidence"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="crAdvice">Lời khuyên hiển thị cho khách</label>
                        <textarea class="form-control" id="crAdvice" rows="3" maxlength="1000"></textarea>
                        <div class="text-danger small d-none" data-err="advice_vi"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="crSource">Nguồn tham khảo</label>
                        <input type="text" class="form-control" id="crSource" maxlength="300">
                        <div class="text-danger small d-none" data-err="source"></div>
                    </div>
                </div>
                <div class="alert alert-danger d-none mt-3 mb-0" id="crFormError"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary" id="crSave">Lưu luật</button>
            </div>
        </form>
    </div>
</div>
<script src="<?= BASE_URL ?>/assets/js/admin-conflict-rules.js?v=<?= @filemtime($crJs) ?: '1' ?>" defer></script>
