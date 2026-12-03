<main class="container-fluid px-4 py-4">
  <div class="d-flex justify-content-between flex-wrap gap-3 mb-4">
    <div><h1 class="h4 fw-bold">Đổi trả và hoàn tiền</h1><p class="text-muted mb-0">Tiếp nhận, đối chiếu hàng và khoản hoàn; không tự chuyển tiền.</p></div>
    <a class="btn btn-outline-success align-self-start" href="index.php?r=<?= current_role()==='admin'?'admin_orders':'staff_orders' ?>">Quản lý đơn hàng</a>
  </div>
  <nav class="nav nav-tabs mb-3" aria-label="Hậu mãi">
    <a class="nav-link <?= !$refundOnly?'active':'' ?>" href="index.php?r=admin_aftercare" <?= !$refundOnly?'aria-current="page"':'' ?>>Yêu cầu đổi trả</a>
    <a class="nav-link <?= $refundOnly?'active':'' ?>" href="index.php?r=admin_aftercare&amp;tab=refunds" <?= $refundOnly?'aria-current="page"':'' ?>>Quản lý hoàn tiền</a>
  </nav>
  <form method="get" class="d-flex flex-wrap align-items-end gap-2 mb-3"><input type="hidden" name="r" value="admin_aftercare">
    <?php if ($refundOnly): ?><input type="hidden" name="tab" value="refunds"><?php endif; ?>
    <label for="aftercare-search">Mã đơn, mã phiếu hoặc mã giao dịch
      <input id="aftercare-search" class="form-control" name="q" type="search" maxlength="100" value="<?= h($q) ?>">
    </label>
    <?php $filterLabels=$refundOnly?$refundLabels:array_diff_key($labels,array_flip(['refund_processing','refund_failed'])); ?>
    <?php $filterLabels=array_replace($filterLabels,$queueFilterLabels ?? []); ?>
    <label for="aftercare-status" class="visually-hidden">Trạng thái yêu cầu</label>
    <select id="aftercare-status" name="status" class="form-select w-auto"><option value="">Tất cả trạng thái</option>
      <?php foreach ($filterLabels as $value=>$label): ?><option value="<?= h($value) ?>" <?= $status===$value?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?>
    </select><button class="btn btn-success">Tìm và lọc</button>
  </form>
  <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th scope="col">Đơn hàng</th><?php if ($refundOnly): ?><th class="d-none d-lg-table-cell" scope="col">Khách hàng</th><th class="d-none d-lg-table-cell" scope="col">Thanh toán gốc</th><th class="d-none d-lg-table-cell text-end" scope="col">Thực thu</th><th class="d-none d-lg-table-cell text-end" scope="col">Duyệt hoàn</th><th class="d-none d-lg-table-cell text-end" scope="col">Đã hoàn</th><th class="d-none d-lg-table-cell text-end" scope="col">Còn phải hoàn</th><th scope="col">Trạng thái</th><th class="d-none d-lg-table-cell" scope="col">Giao dịch gần nhất</th>
      <?php else: ?><th class="d-none d-lg-table-cell" scope="col">Yêu cầu</th><th scope="col">Trạng thái</th><th class="d-none d-lg-table-cell" scope="col">Tiền cần hoàn</th><?php endif; ?><th class="d-none d-lg-table-cell" scope="col">Cập nhật</th><th scope="col">Thao tác</th></tr></thead>
    <tbody><?php if (!$requests): ?><tr><td colspan="<?= $refundOnly?11:6 ?>" class="text-center text-muted py-5">Chưa có phiếu phù hợp với bộ lọc.</td></tr><?php endif; ?>
    <?php foreach ($requests as $request): $request=(array)$request; ?><tr>
      <?php if ($refundOnly):
        $order=$orders[(int)$request['order_id']] ?? [];
        $payment=$request['refund_payment'] ?? [];
        $approved=(int)($request['refund_amount'] ?? 0);
        $recorded=CommercePolicy::recordedAmount($request);
        $refundState=CommercePolicy::refundState($request);
      ?>
      <?php $customerName=$customers[(int)($request['customer_id'] ?? 0)] ?? 'Chưa có tên'; ?>
      <td>#<?= (int)$request['order_id'] ?><div class="d-lg-none small text-break"><?= h($customerName) ?></div></td>
      <td class="d-none d-lg-table-cell"><?= h($customerName) ?></td>
      <td class="d-none d-lg-table-cell"><?= h(CommercePolicy::paymentLabel((string)($payment['method'] ?? $order['hinh_thuc_thanh_toan'] ?? ''))) ?><div class="small text-break"><?= h((string)(($payment['reference'] ?? $order['transaction_id'] ?? '') ?: 'Chưa có mã')) ?></div></td>
      <td class="d-none d-lg-table-cell text-end text-nowrap"><?= vnd($payment['paid_amount'] ?? (CommercePolicy::paid($order)?($order['tong_tien'] ?? 0):0)) ?></td>
      <td class="d-none d-lg-table-cell text-end text-nowrap"><?= vnd($approved) ?></td><td class="d-none d-lg-table-cell text-end text-nowrap"><?= vnd($recorded) ?></td>
      <td class="d-none d-lg-table-cell text-end text-nowrap"><?= vnd(max(0,$approved-$recorded)) ?></td>
      <td><?= h($refundLabels[$refundState] ?? $refundState) ?><div class="d-lg-none small">Còn <?= vnd(max(0,$approved-$recorded)) ?></div></td>
      <td class="d-none d-lg-table-cell text-break"><?= h($request['transaction_reference'] ?? 'Chưa ghi nhận') ?></td>
      <?php else: ?>
      <?php $reasonLabel=$request['kind']==='cancellation'?'Hoàn tiền sau hủy':(CommercePolicy::reasons()[$request['reason']] ?? $request['reason']); ?>
      <td>#<?= (int)$request['order_id'] ?><div class="d-lg-none small text-break"><?= h($reasonLabel) ?></div></td><td class="d-none d-lg-table-cell"><?= h($reasonLabel) ?></td>
      <td><?= h($labels[$request['status']] ?? $request['status']) ?></td><td class="d-none d-lg-table-cell"><?= vnd($request['refund_amount'] ?? 0) ?></td>
      <?php endif; ?>
      <?php $updated=CommercePolicy::timestamp($request['updated_at'] ?? null); ?>
      <td class="d-none d-lg-table-cell text-nowrap"><?= $updated?h(date('d/m/Y H:i',$updated)):'Chưa có' ?></td>
      <td><a class="btn btn-sm btn-outline-success text-nowrap" href="index.php?<?= h(http_build_query(['r'=>'order_aftercare','order_id'=>(int)$request['order_id'],'request_id'=>$request['_id']])) ?>#aftercare-focus">Xem chi tiết</a></td>
    </tr><?php endforeach; ?></tbody>
  </table></div></div>
  <nav class="d-flex gap-3 align-items-center mt-3" aria-label="Phân trang yêu cầu">
    <?php $pageUrl=static fn(int $n)=>'index.php?'.http_build_query(['r'=>'admin_aftercare','tab'=>$refundOnly?'refunds':'','status'=>$status,'q'=>$q,'page'=>$n]); ?>
    <?php if ($page>1): ?><a href="<?= h($pageUrl($page-1)) ?>">Trang trước</a><?php endif; ?>
    <span><?= number_format($count) ?> yêu cầu · Trang <?= $page ?></span>
    <?php if ($page*30<$count): ?><a href="<?= h($pageUrl($page+1)) ?>">Trang sau</a><?php endif; ?>
  </nav>
</main>
