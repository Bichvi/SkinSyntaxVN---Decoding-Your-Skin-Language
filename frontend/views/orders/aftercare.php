<?php
$dateLabel=static fn($value)=>CommercePolicy::timestamp($value)>0?date('d/m/Y H:i',CommercePolicy::timestamp($value)):'Chưa có thời gian';
$orderLabels=['pending'=>'Chờ xử lý','confirmed'=>'Đã xác nhận','shipping'=>'Đang giao','completed'=>'Hoàn thành','cancelled'=>'Đã hủy'];
$eventLabel=static fn($action)=>str_starts_with($action,'aftercare_')?($labels[substr($action,10)] ?? 'Cập nhật hậu mãi'):($orderLabels[$action] ?? $labels[$action] ?? ['late_payment'=>'Thanh toán đến sau khi hủy; chờ hoàn tiền'][$action] ?? 'Cập nhật đơn hàng');
$eligibleItems=[];
if (!$staff && $focus==='' && CommercePolicy::status((string)$order['trang_thai'])==='completed') {
    foreach ($items as $item) {
        $lineId=(string)($item['id'] ?? $item['ma_chi_tiet_hoa_don'] ?? '');
        $available=(int)$item['so_luong']-($lineUsage[$lineId]['used'] ?? 0);
        if ($lineId!=='' && $available>0 && empty($lineUsage[$lineId]['active'])) $eligibleItems[$lineId]=[$item,$available];
    }
}
?>
<?php if (!$staff): ?><style>
  #aftercare-focus, #aftercare-request-form { scroll-margin-top: 12rem; }
</style><?php endif; ?>
<main class="container py-4" style="max-width:1100px">
  <div class="d-flex flex-wrap justify-content-between gap-3 mb-4">
    <div><h1 class="h3 fw-bold">Lịch sử và hậu mãi đơn #<?= $id ?></h1><p class="text-muted mb-0"><?= h($orderLabels[CommercePolicy::status((string)$order['trang_thai'])] ?? $order['trang_thai']) ?> · <?= h($order['status_thanh_toan'] ?? 'Chưa thanh toán') ?></p></div>
    <div class="d-flex flex-wrap align-items-start gap-2">
      <a class="btn btn-outline-success" href="<?= h(BASE_URL . '/index.php?r=' . ($staff?'admin_aftercare':'hoso&tab=aftercare#tab-aftercare')) ?>">Quay lại danh sách</a>
      <?php if (!$staff): ?><a class="btn btn-outline-secondary" href="<?= h(BASE_URL . '/index.php?r=' . ($focus!==''?'order_aftercare&order_id='.$id:'hoso&tab=orders#tab-orders')) ?>"><?= $focus!==''?'Xem hậu mãi của đơn':'Lịch sử đơn hàng' ?></a><?php endif; ?>
    </div>
  </div>
  <?php $customerSuccess='';
  foreach (['success','error'] as $flashType): $flash=function_exists('get_flash')?get_flash($flashType):null;if ($flash):
    $message=is_array($flash)?(string)($flash['message'] ?? ''):(string)$flash;
    if (!$staff && $focus!=='' && $flashType==='success') {$customerSuccess=$message;continue;}
  ?>
    <div role="alert" class="alert alert-<?= $flashType==='success'?'success':'danger' ?>"><?= h($message) ?></div>
  <?php endif;endforeach; ?>
  <?php if (($policy['status'] ?? '')==='development_proposal'): ?><div class="alert alert-light border"><?= h($policy['new_policy_notice']) ?> <a href="<?= BASE_URL ?>/index.php?r=doi_tra_hoan_tien">Đọc chính sách</a></div><?php endif; ?>
  <?php if ($staff || $focus===''): ?>
  <section class="card border shadow-sm mb-4"><div class="card-body">
    <h2 class="h5">Tiến độ và lịch sử xử lý</h2>
    <?php if (!empty($order['shipping_carrier']) || !empty($order['ma_van_don'])): ?><p>Đơn vị vận chuyển: <?= h($order['shipping_carrier'] ?? 'Chưa ghi nhận') ?> · Mã vận đơn: <?= h($order['ma_van_don'] ?? 'Chưa ghi nhận') ?></p><?php endif; ?>
    <?php if (($order['delivery_status'] ?? '')==='failed'): ?><p class="text-danger fw-semibold">Giao hàng thất bại; nhân viên đang kiểm tra phương án giao lại hoặc nhận hàng hoàn.</p><?php endif; ?>
    <?php if (empty($order['order_history'])): ?><p class="text-muted">Đơn cũ chưa có lịch sử cập nhật chi tiết. Trạng thái hiện tại được hiển thị ở đầu trang.</p><?php endif; ?>
    <ol class="ps-3 mb-0"><?php foreach (($order['order_history'] ?? []) as $event): ?>
      <li class="mb-3"><strong><?= h($dateLabel($event['at'] ?? null)) ?></strong> · <?= h($event['actor_name'] ?? 'Hệ thống') ?>
        <div><?= h($eventLabel((string)$event['action'])) ?><?= !empty($event['delivery_status'])?' · '.h(['failed'=>'Giao thất bại','shipping'=>'Đang giao/giao lại','returned'=>'Đã nhận hàng hoàn','delivered'=>'Đã giao hàng'][$event['delivery_status']] ?? 'Đã cập nhật giao hàng'):'' ?></div>
        <?php if (!empty($event['note'])): ?><p class="mb-0 small text-muted" style="white-space:pre-wrap"><?= h($event['note']) ?></p><?php endif; ?>
      </li><?php endforeach; ?></ol>
  </div></section>
  <?php endif; ?>
  <section aria-labelledby="requests-title" class="mb-4"><h2 id="requests-title" class="h5 mb-3">Yêu cầu đổi trả và hoàn tiền</h2>
    <?php if (!$requests): ?><div class="card card-body text-muted">Chưa có yêu cầu hậu mãi cho đơn này.</div><?php endif; ?>
    <?php foreach ($requests as $request): ?>
      <?php
        $refundTicket=in_array($request['status'],['refund_pending','refunded'],true);
        $refundLabel=CommercePolicy::refundLabels()[CommercePolicy::refundState($request)] ?? '';
        $approved=(int)($request['refund_amount'] ?? 0);
        $recorded=CommercePolicy::recordedAmount($request);
        $remaining=max(0,$approved-$recorded);
        $payment=$request['refund_payment'] ?? [];
        $proofBase=BASE_URL.'/index.php?r=aftercare_evidence&request_id='.rawurlencode($request['_id']);
      ?>
      <article class="card mb-3 shadow-sm" <?= $focus===$request['_id']?'id="aftercare-focus"'.($staff?' style="scroll-margin-top: 5rem"':''):'' ?>><div class="card-body">
        <?php if ($customerSuccess!==''): ?><p role="status" class="alert alert-success"><?= h($customerSuccess) ?></p><?php endif; ?>
        <div class="d-flex justify-content-between flex-wrap gap-2"><h3 class="h6 fw-bold"><?= $request['kind']==='cancellation'?'Hoàn tiền sau hủy đơn':h($reasons[$request['reason']] ?? $request['reason']) ?></h3><strong class="text-success"><?= h($staff?($refundTicket?$refundLabel:($labels[$request['status']] ?? $request['status'])):CustomerAftercare::status($request)) ?></strong></div>
        <p class="small text-muted text-break mb-2">Ngày gửi <?= h($dateLabel($request['created_at'])) ?> · Mã yêu cầu <?= h($request['_id']) ?></p>
        <p class="text-break" style="white-space:pre-wrap"><?= h($request['description'] ?? '') ?></p>
        <?php if (!$staff && ($request['resolution'] ?? 'refund')==='refund'): ?><p class="mb-2"><strong>Phương án:</strong> Hoàn tiền</p><?php endif; ?>
        <?php foreach (($request['items'] ?? []) as $line): $sku=(string)$line['product_id']; ?>
          <div class="d-flex align-items-center gap-2 small mb-2">
            <?php if (!$staff && !empty($productImages[$sku])): ?><img src="<?= h($productImages[$sku]) ?>" alt="" width="44" height="44" loading="lazy" class="rounded border object-fit-contain"><?php endif; ?>
            <span><?= h($productNames[$sku] ?? ('Sản phẩm #'.$sku)) ?> · Số lượng <?= (int)$line['qty'] ?></span>
          </div>
        <?php endforeach; ?>
        <?php if (!$staff && $request['status']==='rejected'): ?>
          <?php foreach ($request['history'] ?? [] as $event): if (($event['action'] ?? '')!=='rejected' || empty($event['note'])) continue; ?>
            <p class="alert alert-light border text-break mb-2"><strong>Lý do từ chối:</strong> <?= h($event['note']) ?></p>
          <?php endforeach; ?>
        <?php endif; ?>
        <?php if (!empty($request['late_or_unknown_delivery_date'])): ?><div class="alert alert-warning small my-2">Khiếu nại ngoài thời hạn thông thường hoặc chưa có ngày nhận hàng: cần nhân viên xác minh riêng.</div><?php endif; ?>
        <?php if (!$staff && $request['status']==='awaiting_return'): ?><p class="small">Shop đang chờ nhận hàng trả. Xem hướng dẫn gửi hàng trong lịch sử yêu cầu hoặc liên hệ hỗ trợ.</p><?php endif; ?>
        <div class="d-flex flex-wrap gap-2 my-2"><?php foreach (($request['images'] ?? []) as $index=>$image): $imageUrl=BASE_URL.'/index.php?r=aftercare_evidence&request_id='.urlencode($request['_id']).'&image='.$index; ?>
          <a href="<?= h($imageUrl) ?>" target="_blank" rel="noopener"><img src="<?= h($imageUrl) ?>" alt="Ảnh minh chứng <?= $index+1 ?>" style="width:90px;height:90px;object-fit:cover;border-radius:8px"></a>
        <?php endforeach; ?></div>
        <?php if (!empty($request['has_video'])): ?><video class="d-block mb-3 rounded" style="width:min(100%, 420px)" controls playsinline preload="none" aria-label="Video mở hộp" src="<?= h($proofBase.'&media=video') ?>"></video><?php endif; ?>
        <?php if (!$staff && !$refundTicket && ($request['resolution'] ?? 'refund')==='refund'):
          $noRefund=in_array($request['status'],['closed','rejected'],true);
        ?>
          <p class="mb-2">Duyệt hoàn <strong><?= $noRefund?vnd(0):'Chưa duyệt' ?></strong> · Đã hoàn <strong><?= vnd($recorded) ?></strong> · Còn phải hoàn <strong><?= $noRefund?vnd(0):'Chưa xác định' ?></strong></p>
        <?php endif; ?>
        <?php if (($request['resolution'] ?? 'refund')==='exchange'): ?><p>Phương án: đổi cùng sản phẩm; giữ nguyên điểm mua hàng, Xu đánh giá và voucher của giao dịch.</p>
        <?php elseif ($refundTicket): ?>
          <p class="mb-2">Duyệt hoàn <strong><?= vnd($approved) ?></strong> · Đã hoàn <strong><?= vnd($recorded) ?></strong> · Còn phải hoàn <strong><?= vnd($remaining) ?></strong></p>
          <?php if ($recorded>0): ?><p role="status" class="alert alert-success py-2 text-break">Đã ghi nhận khoản chuyển gần nhất vào <?= h($dateLabel($request['refund_at'] ?? null)) ?><?php if (!empty($request['transaction_reference'])): ?> · Mã <?= h($request['transaction_reference']) ?><?php endif; ?>.</p><?php endif; ?>
          <?php if ($staff): ?>
            <p>Thanh toán gốc: <?= h(CommercePolicy::paymentLabel((string)($payment['method'] ?? $order['hinh_thuc_thanh_toan'] ?? ''))) ?> · <?= h((string)(($payment['reference'] ?? $order['transaction_id'] ?? '') ?: 'Chưa có mã')) ?> · Thực thu <?= vnd($payment['paid_amount'] ?? (CommercePolicy::paid($order)?$order['tong_tien']:0)) ?></p>
            <?php if (!empty($refundEntries[$request['_id']])): ?>
              <ul class="list-group list-group-flush mb-3" aria-label="Các lần hoàn tiền">
              <?php foreach ($refundEntries[$request['_id']] as $entry): ?>
                <li class="list-group-item px-0 text-break">
                  <?= vnd($entry['amount']) ?> · <?= h($entry['reference'] ?? 'Mã giao dịch lịch sử') ?>
                  · <?= h($dateLabel($entry['refund_at'] ?? $entry['created_at'] ?? null)) ?>
                  · <?= h($entry['actor_name'] ?? $request['evidence_confirmed_by'] ?? 'Chưa có người xác nhận') ?>
                  <?php if (isset($entry['proof']['mime'])): ?><a href="<?= h($proofBase.'&proof='.$entry['_id']) ?>" target="_blank" rel="noopener">Xem chứng từ</a><?php endif; ?>
                </li>
              <?php endforeach; ?></ul>
            <?php endif; ?>
          <?php endif; ?>
        <?php elseif ($request['status']==='received'): ?>
          <?php if ($staff): ?><p class="mb-2">Mức tối đa có thể duyệt hoàn <strong><?= vnd($approved) ?></strong>.</p>
          <?php else: ?><p class="mb-2">Shop đã nhận và kiểm tra hàng. Khoản hoàn đang chờ đối chiếu và phê duyệt.</p><?php endif; ?>
        <?php elseif (!in_array($request['status'],['closed','rejected'],true)): ?><p class="text-muted">Số tiền hoàn sẽ được đối chiếu sau khi kiểm tra hàng.</p><?php endif; ?>
        <?php if (!empty($request['replacement_reference'])): ?><p>Đã ghi nhận xuất hàng cùng sản phẩm thay thế · Phiếu <?= h($request['replacement_reference']) ?> · <?= h($dateLabel($request['replacement_dispatched_at'])) ?></p><?php endif; ?>
        <details class="mb-3"<?= !$staff && $focus!==''?' open':'' ?>><summary>Lịch sử yêu cầu</summary><ol class="small mt-2"><?php foreach (($request['history'] ?? []) as $event): ?><li class="mb-2"><?= h($dateLabel($event['at'])) ?> · <?= h($event['actor_name']) ?> · <?= h($labels[$event['action']] ?? $event['action']) ?><div class="text-break" style="white-space:pre-wrap"><?= h($event['note']) ?></div></li><?php endforeach; ?></ol></details>
        <?php if ($staff && !in_array($request['status'],['rejected','refunded','closed'],true)): ?>
          <form method="post" enctype="multipart/form-data" action="<?= BASE_URL ?>/index.php?r=aftercare_save" class="border-top pt-3" data-aftercare-form>
            <input type="hidden" name="commerce_csrf" value="<?= h($csrf) ?>"><input type="hidden" name="order_id" value="<?= $id ?>"><input type="hidden" name="request_id" value="<?= h($request['_id']) ?>">
            <label class="form-label w-100">Ghi chú / lý do xử lý (chủ đơn có thể xem)<textarea class="form-control" name="note" rows="2" maxlength="2000"></textarea></label>
            <?php if ($request['status']==='requested'): ?><button class="btn btn-success" name="operation" value="accept">Tiếp nhận</button> <button class="btn btn-outline-danger" name="operation" value="reject">Từ chối (cần lý do)</button><?php endif; ?>
            <?php if ($request['status']==='accepted'): ?>
              <?php if (!empty($request['late_or_unknown_delivery_date'])): ?><label class="d-block mb-2"><input type="checkbox" name="exception_ack" value="1"> Đã xem xét khiếu nại ngoài hạn hoặc thiếu ngày nhận hàng</label><?php endif; ?>
              <label class="form-label d-block">Phương án duyệt<select class="form-select" name="approved_resolution">
                <option value="refund" <?= ($request['resolution'] ?? 'refund')==='refund'?'selected':'' ?>>Hoàn tiền</option>
                <option value="exchange" <?= ($request['resolution'] ?? '')==='exchange'?'selected':'' ?>>Đổi hàng</option>
              </select></label>
              <label class="d-block mb-2"><input type="checkbox" name="resolution_consent" value="1"> Chủ đơn đã đồng ý nếu thay đổi phương án và thỏa thuận đã được ghi ở trên</label>
              <button class="btn btn-success" name="operation" value="approve">Duyệt nhận hàng trả</button> <button class="btn btn-outline-danger" name="operation" value="reject">Từ chối (cần lý do)</button>
            <?php endif; ?>
            <?php if (in_array($request['status'],['approved','awaiting_return'],true)): ?>
              <?php if ($request['status']==='approved'): ?><button class="btn btn-outline-success mb-3" name="operation" value="await_return" formnovalidate>Ghi nhận đang chờ hàng trả</button><?php endif; ?>
              <label class="form-label w-100">Kết quả kiểm tra<select class="form-select" name="restock" required><option value="">Chọn kết quả</option><option value="no">Không nhập lại kho bán</option><?php if (($request['seal'] ?? '')==='sealed' && !in_array($request['reason'],['defective','damaged','missing_item','wrong_item','not_described'],true)): ?><option value="yes">Đã xác minh đủ điều kiện bán lại</option><?php endif; ?></select></label><button class="btn btn-success" name="operation" value="receive">Xác nhận đã kiểm tra</button><?php endif; ?>
            <?php if (in_array($request['status'],['received','exchange_manual'],true)): ?>
              <?php if (($request['resolution'] ?? '')==='exchange'): ?><p class="small text-muted">Đổi cùng sản phẩm và số lượng đã nhận trả; hệ thống trừ kho hàng thay thế một lần. Chưa đủ tồn kho thì không xác nhận xuất.</p><label class="form-label w-100">Mã phiếu xuất thay thế đã đối chiếu<input class="form-control" name="replacement_reference" maxlength="150" required></label><label class="d-block mb-2"><input type="checkbox" name="replacement_dispatched" value="1" required> Đã xuất hàng thay thế và kiểm tra phiếu xuất</label><button class="btn btn-success" name="operation" value="exchange">Ghi nhận xuất hàng thay thế</button>
                <div class="border-top mt-3 pt-3">
                  <?php if ($request['status']==='received'): ?><button class="btn btn-outline-secondary mb-2" name="operation" value="manual_exchange" formnovalidate>Chuyển xử lý đổi thủ công</button><?php endif; ?>
                  <label class="d-block mb-2"><input type="checkbox" name="customer_refund_consent" value="1"> Chủ đơn đã đồng ý hoàn tiền, thỏa thuận được ghi trong ghi chú</label><button class="btn btn-outline-secondary" name="operation" value="switch_refund" formnovalidate>Chuyển sang hoàn tiền theo thỏa thuận</button></div>
              <?php elseif ($approved>0): ?><label class="form-label d-block">Số tiền duyệt hoàn (đồng)<input name="approved_amount" class="form-control" type="number" min="1" max="<?= $approved ?>" value="<?= $approved ?>" required></label><button class="btn btn-success" name="operation" value="refund">Duyệt khoản hoàn tiền</button>
              <?php else: ?><p class="small text-muted">Đã đối chiếu: không có tiền thực trả cần hoàn. Điểm được xử lý theo hàng trả.</p><button class="btn btn-success" name="operation" value="close_no_refund">Đóng yêu cầu không phát sinh tiền hoàn</button><?php endif; ?>
            <?php endif; ?>
            <?php if ($request['status']==='refund_pending'): ?>
              <div class="alert alert-warning small">Chỉ ghi nhận sau khi chuyển tiền thực tế và đối chiếu chứng từ. Nút này không chuyển tiền.</div>
              <div class="d-flex flex-wrap gap-2 mb-3">
                <?php if (CommercePolicy::refundState($request)!=='processing'): ?><button class="btn btn-outline-success" name="operation" value="start_refund" formnovalidate>Bắt đầu xử lý</button><?php endif; ?>
                <?php if (CommercePolicy::refundState($request)!=='failed'): ?><button class="btn btn-outline-danger" name="operation" value="fail_refund" formnovalidate>Ghi nhận thất bại (cần lý do)</button><?php endif; ?>
              </div>
              <div class="row g-3 mb-3"><label class="col-md-6">Phương thức hoàn<select name="refund_method" class="form-select" required><option value="bank_transfer">Chuyển khoản ngân hàng thủ công</option><?php if (($order['hinh_thuc_thanh_toan'] ?? '')==='vnpay'): ?><option value="original">VNPAY (ghi nhận thủ công)</option><?php endif; ?></select></label>
              <label class="col-md-6">Số tiền thực chuyển (đồng)<input name="transferred_amount" type="number" min="1" max="<?= $remaining ?>" class="form-control" required></label>
              <label class="col-md-6">Mã giao dịch/chứng từ<input name="transaction_reference" class="form-control" minlength="6" maxlength="100" required></label>
              <label class="col-md-6">Thời gian hoàn tiền<input name="refund_at" type="datetime-local" class="form-control" required></label>
              <label class="col-md-6">Ngân hàng, số tài khoản, tên chủ tài khoản đã xác nhận<input name="refund_account" class="form-control" maxlength="300" autocomplete="off"></label>
              <label class="col-md-6">Ảnh chứng từ (JPG, PNG, WebP, tối đa 2 MB)<input type="file" name="refund_proof" class="form-control" accept="image/jpeg,image/png,image/webp" required></label></div>
              <label class="d-block mb-3"><input type="checkbox" name="evidence_confirmed" value="1" required> Tôi đã đối chiếu giao dịch thực tế và xác nhận chủ đơn nhận hoàn</label>
              <button class="btn btn-success" name="operation" value="complete_refund">Xác nhận khoản đã chuyển</button>
            <?php endif; ?>
          </form>
        <?php endif; ?>
      </div></article>
    <?php endforeach; ?>
  </section>
  <?php if ($eligibleItems): ?>
    <section id="aftercare-request-form" class="card shadow-sm"><div class="card-body"><h2 class="h5">Gửi yêu cầu đổi trả</h2>
      <p class="small">Đổi ý áp dụng trong <?= (int)$policy['return_days'] ?> ngày kể từ khi nhận hàng, với sản phẩm nguyên seal. Khiếu nại về sản phẩm được tiếp nhận để xác minh riêng. <a href="<?= h(BASE_URL . '/index.php?r=doi_tra_hoan_tien') ?>">Đọc chính sách đổi trả và hoàn tiền</a>.</p>
      <?php if (!CommercePolicy::paid($order)): ?><p class="small text-muted">Đơn chưa ghi nhận tiền đã thu. Shop sẽ đối chiếu thanh toán khi xem xét khoản hoàn.</p><?php endif; ?>
      <p class="text-muted small">Ảnh hoặc video giúp xác minh khiếu nại. Bạn có thể gửi yêu cầu khi chưa có tệp minh chứng.</p>
      <form method="post" enctype="multipart/form-data" action="<?= BASE_URL ?>/index.php?r=aftercare_save" data-aftercare-form data-review-request>
        <input type="hidden" name="commerce_csrf" value="<?= h($csrf) ?>"><input type="hidden" name="order_id" value="<?= $id ?>"><input type="hidden" name="operation" value="submit"><input type="hidden" name="request_key" value="<?= h($requestKey) ?>">
        <div data-edit-request>
        <?php foreach ($eligibleItems as $lineId=>[$item,$available]): $name=$productNames[(string)$item['ma_san_pham']]; ?>
          <label class="d-flex justify-content-between align-items-center gap-2 border rounded p-2 mb-2">
            <span><?= h($name) ?><small class="d-block text-muted">Có thể gửi tối đa <?= $available ?> sản phẩm</small></span>
            <input aria-label="Số lượng đổi trả cho <?= h($name) ?>" data-product="<?= h($name) ?>" class="form-control" style="max-width:90px" type="number" min="1" max="<?= $available ?>" name="quantities[<?= h($lineId) ?>]" value="<?= count($eligibleItems)===1?'1':'' ?>">
          </label>
        <?php endforeach; ?>
        <div class="row g-3 mt-1"><label class="col-md-6">Lý do<select name="reason" class="form-select" required><option value="">Chọn lý do</option><?php foreach ($reasons as $value=>$label): ?><option value="<?= h($value) ?>"><?= h($label) ?></option><?php endforeach; ?></select></label>
        <label class="col-md-6">Mong muốn xử lý<select name="resolution" class="form-select"><option value="refund">Hoàn tiền</option><option value="exchange">Đổi hàng</option></select></label>
        <label class="col-md-6">Tình trạng seal<select name="seal" class="form-select" required><option value="">Chọn tình trạng</option><option value="sealed">Còn nguyên seal</option><option value="opened">Đã mở seal</option><option value="unknown">Không rõ / sản phẩm không có seal</option></select></label>
        <label class="col-md-6">Ảnh minh chứng (tối đa 3 ảnh, 2 MB/ảnh)<input name="evidence[]" type="file" class="form-control" accept="image/jpeg,image/png,image/webp" multiple></label>
        <label class="col-md-6">Video mở hộp (không bắt buộc, MP4 hoặc WebM, tối đa 8 MB)<input name="video" type="file" class="form-control" accept="video/mp4,video/webm"></label>
        <label class="col-12">Mô tả (10–2.000 ký tự)<textarea name="description" class="form-control" rows="4" minlength="10" maxlength="2000" required></textarea></label></div>
        <div class="alert alert-danger mt-3 mb-0" role="alert" data-review-error hidden></div>
        <button class="btn btn-success mt-3" type="submit">Xem lại yêu cầu</button>
        </div>
        <section data-request-preview hidden aria-labelledby="request-preview-title">
          <h3 id="request-preview-title" class="h6" tabindex="-1" style="scroll-margin-top: 12rem">Kiểm tra thông tin trước khi gửi</h3>
          <dl data-preview-fields class="text-break"></dl>
          <button type="button" class="btn btn-outline-secondary" data-edit-back>Quay lại chỉnh sửa</button>
          <button type="submit" class="btn btn-success">Gửi yêu cầu đổi trả</button>
        </section>
        <noscript><p class="small mt-3">Kiểm tra lại thông tin ở trên trước khi gửi.</p><button class="btn btn-success" type="submit">Gửi yêu cầu đổi trả</button></noscript>
      </form>
    </div></section>
  <?php elseif (!$staff && $focus==='' && CommercePolicy::status((string)$order['trang_thai'])==='completed'): ?>
    <p class="alert alert-light border" id="aftercare-request-form">Các sản phẩm trong đơn đã có yêu cầu đang xử lý hoặc đã hết số lượng có thể đổi trả.</p>
  <?php elseif (!$staff && $focus==='' && CommercePolicy::status((string)$order['trang_thai'])!=='cancelled'): ?>
    <p class="alert alert-light border">Bạn có thể gửi yêu cầu đổi trả sau khi đơn đã được giao và hoàn tất.</p>
  <?php endif; ?>
</main>
<script>
document.querySelectorAll('[data-aftercare-form]').forEach(form=>form.addEventListener('submit',event=>{
  if (form.hasAttribute('data-review-request') && form.dataset.reviewed!=='1') {
    event.preventDefault();
    const products=[...form.querySelectorAll('[data-product]')].filter(input=>Number(input.value)>0);
    const images=[...form.elements.namedItem('evidence[]').files];
    const video=form.elements.video.files[0];
    const error=form.querySelector('[data-review-error]');
    const message=!products.length?'Chọn ít nhất một sản phẩm và nhập số lượng.':
      images.length>3 || images.some(file=>file.size>2*1024*1024)?'Chọn tối đa 3 ảnh, mỗi ảnh không quá 2 MB.':
      video && video.size>8*1024*1024?'Video không được vượt quá 8 MB.':'';
    error.hidden=!message;
    error.textContent=message;
    if (message) return;
    const fields=form.querySelector('[data-preview-fields]');
    const selected=name=>form.elements[name].selectedOptions[0].textContent;
    const entries=[
      ['Sản phẩm',products.map(input=>input.dataset.product+' × '+input.value).join('\n')],
      ['Lý do',selected('reason')],['Phương án',selected('resolution')],['Tình trạng seal',selected('seal')],
      ['Mô tả',form.elements.description.value],['Minh chứng',[...images,...(video?[video]:[])].map(file=>file.name).join(', ') || 'Không có tệp đính kèm']
    ];
    fields.replaceChildren();
    for (const [label,value] of entries) {
      const term=document.createElement('dt'), detail=document.createElement('dd');
      term.textContent=label;
      detail.textContent=value;
      detail.style.whiteSpace='pre-wrap';
      fields.append(term,detail);
    }
    form.dataset.reviewed='1';
    form.querySelector('[data-edit-request]').hidden=true;
    form.querySelector('[data-request-preview]').hidden=false;
    const heading=form.querySelector('#request-preview-title');
    heading.focus({preventScroll:true});
    heading.scrollIntoView({block:'start',behavior:'instant'});
    return;
  }
  if(form.dataset.submitting==='1'){event.preventDefault();return;}
  form.dataset.submitting='1';form.setAttribute('aria-busy','true');
  const button=event.submitter;if(button){button.classList.add('disabled');button.textContent='Đang xử lý…';}
}));
document.querySelector('[data-edit-back]')?.addEventListener('click',event=>{
  const form=event.target.closest('form');
  form.dataset.reviewed='0';
  form.querySelector('[data-request-preview]').hidden=true;
  const editor=form.querySelector('[data-edit-request]');
  editor.hidden=false;
  editor.querySelector('[data-product], select').focus();
});
</script>
