<?php
declare(strict_types=1);

require_once __DIR__ . '/CommercePolicy.php';
require_once __DIR__ . '/../models/CustomerAftercare.php';

use MongoDB\BSON\UTCDateTime;

/** Additive after-sales workflow. Money is recorded only, never transferred by this service. */
final class CommerceAftercare
{
    private $db;
    private array $stockEvents=[];
    private array $mascotRelease=[];

    public function __construct($db)
    {
        $this->db = method_exists($db, 'raw') ? $db->raw() : $db;
    }

    public function database() { return $this->db; }

    public function locked(int $orderId, callable $callback): mixed
    {
        if ($orderId <= 0) throw new DomainException('Mã đơn hàng không hợp lệ.');
        $session = $this->db->getManager()->startSession();
        try {
            $result=null;
            \MongoDB\with_transaction($session, function () use ($session, $orderId, $callback, &$result) {
                $this->stockEvents=[];
                $options = ['session'=>$session];
                $order = $this->db->hoa_don->findOneAndUpdate(['ma_hoa_don'=>$orderId],
                    ['$inc'=>['commerce_revision'=>1]], $options + ['returnDocument'=>\MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
                if (!$order) throw new DomainException('Không tìm thấy đơn hàng.');
                $result=$callback((array)$order, $options);
            }, ['writeConcern'=>new \MongoDB\Driver\WriteConcern('majority')]);
            foreach ($this->stockEvents as [$productId,$before,$after]) {
                if (($before>0)===($after>0)) continue;
                try {
                    require_once __DIR__.'/CatalogEvents.php';
                    CatalogEvents::publish(CatalogEvents::TYPE_STOCK,$productId,['reason'=>$after>0?'aftercare_restock':'sold_out','source'=>'order_aftercare']);
                } catch (Throwable $e) {error_log('Aftercare stock event: '.get_class($e));}
            }
            return $result;
        } finally {
            $session->endSession();
        }
    }

    public function owner(array $order, string $email, array $opts = []): bool
    {
        $customer = $this->db->khach_hang->findOne(['ma_kh'=>(int)($order['ma_kh'] ?? 0)], $opts);
        return $email !== '' && $customer && strcasecmp(trim((string)$customer['email']), trim($email)) === 0;
    }

    public static function actor(array $user, string $role): array
    {
        return ['role'=>$role, 'id'=>(string)($user['ma_nv'] ?? $user['ma_kh'] ?? $user['email'] ?? ''),
            'name'=>(string)($user['ho_ten'] ?? $user['ten_nv'] ?? 'Nhân viên'), 'email'=>(string)($user['email'] ?? '')];
    }

    private function requireStaff(array $actor): void
    {
        if (!in_array($actor['role'] ?? '', ['admin','nhanvien'], true) || empty($actor['id'])) {
            throw new DomainException('Bạn không có quyền xử lý yêu cầu này.');
        }
    }

    private function event(string $action, array $actor, string $note = ''): array
    {
        return ['action'=>$action,'actor_id'=>(string)($actor['id'] ?? ''),'actor_role'=>(string)($actor['role'] ?? 'system'),
            'actor_name'=>(string)($actor['name'] ?? 'Hệ thống'),'note'=>$note,'at'=>new UTCDateTime()];
    }

    /** Same canonical order states and existing controller entry points remain in use. */
    public function transition(int $id, string $target, string $reason, array $actor, array $delivery = []): bool
    {
        $target = CommercePolicy::status($target);
        $this->mascotRelease=[];
        $result = $this->locked($id, function ($order, $opts) use ($id,$target,$reason,$actor,$delivery) {
            $customer = ($actor['role'] ?? '') === 'khach_hang';
            if ($customer) {
                if ($target !== 'cancelled' || !$this->owner($order,(string)($actor['email'] ?? ''),$opts)) {
                    throw new DomainException('Không thể hủy đơn hàng này.');
                }
            } elseif (($actor['role'] ?? '')==='system' && ($actor['id'] ?? '')==='payment_expiry') {
                if (CommercePolicy::status((string)$order['trang_thai'])!=='pending' || CommercePolicy::paid($order)) return false;
            } else $this->requireStaff($actor);
            $current = CommercePolicy::status((string)($order['trang_thai'] ?? ''));
            if ($current === $target && (!$delivery || in_array($current,['completed','cancelled'],true))) return true;
            $allowed = ['pending'=>['confirmed','cancelled'],'confirmed'=>['shipping','cancelled'],
                'shipping'=>['completed'],'completed'=>[],'cancelled'=>[]];
            if (!$customer && $current==='shipping' && $target==='cancelled' && ($order['delivery_status'] ?? '')==='failed'
                && ($delivery['state'] ?? '')==='returned' && !empty($delivery['returned_confirmed'])) $allowed['shipping'][]='cancelled';
            if ($current !== $target && !in_array($target,$allowed[$current] ?? [],true)) {
                throw new DomainException('Không thể chuyển trạng thái đơn hàng theo thứ tự này.');
            }
            if ($customer && !in_array($current,['pending','confirmed'],true)) {
                throw new DomainException('Đơn hàng đã ở trạng thái không thể hủy.');
            }
            if ($target === 'cancelled' && trim($reason) === '') throw new DomainException('Vui lòng chọn lý do hủy đơn hàng.');
            if (mb_strlen($reason)>2000) throw new DomainException('Lý do hủy đơn tối đa 2.000 ký tự.');
            $method = strtolower((string)($order['hinh_thuc_thanh_toan'] ?? 'cod'));
            if ($method !== 'cod' && in_array($target,['confirmed','shipping','completed'],true) && !CommercePolicy::paid($order)) {
                throw new DomainException('Đơn thanh toán online chưa được đối soát. Chỉ có thể xử lý sau khi hệ thống ghi nhận đã thanh toán.');
            }
            if ($target === 'completed' && ($order['delivery_status'] ?? '') === 'failed') {
                throw new DomainException('Đơn giao thất bại cần được ghi nhận giao lại trước khi hoàn tất.');
            }
            $labels=['pending'=>'Chờ xử lý','confirmed'=>'Đã xác nhận','shipping'=>'Đang giao','completed'=>'Hoàn thành','cancelled'=>'Đã hủy'];
            $set=['trang_thai'=>$labels[$target] ?? throw new DomainException('Trạng thái không hợp lệ.'),
                'trang_thai_normalized'=>$target,'updated_at'=>new UTCDateTime()];
            if ($delivery) {
                $note=trim((string)($delivery['note'] ?? ''));
                if (mb_strlen($note)>1000 || mb_strlen((string)($delivery['carrier'] ?? ''))>100 || mb_strlen((string)($delivery['tracking'] ?? ''))>100) throw new DomainException('Thông tin giao hàng quá dài.');
                $state=(string)($delivery['state'] ?? '');
                if ($state==='returned' && $current==='shipping' && $target==='cancelled' && !empty($delivery['returned_confirmed'])) {
                    if (!in_array($delivery['returned_resell'] ?? '',['yes','no'],true)) throw new DomainException('Chọn kết quả kiểm tra hàng giao thất bại được trả về.');
                    $set['delivery_status']='returned';$set['delivery_return_resell']=$delivery['returned_resell']==='yes';
                }
                elseif ($state !== '' && (!in_array($state,['shipping','failed'],true) || $target!=='shipping')) throw new DomainException('Chỉ ghi nhận giao lại hoặc giao thất bại khi đơn đang giao.');
                if ($state==='failed' && $note==='') throw new DomainException('Nhập ghi chú lý do giao hàng thất bại.');
                foreach (['carrier'=>'shipping_carrier','tracking'=>'ma_van_don'] as $key=>$field) {
                    if (trim((string)($delivery[$key] ?? ''))!=='') $set[$field]=trim((string)$delivery[$key]);
                }
                if ($state!=='') $set['delivery_status']=$state;
            }
            if ($target==='shipping' && $current!=='shipping') $set['delivery_status']='shipping';
            if ($target==='completed') {
                $set['delivery_status']='delivered';$set['ngay_hoan_thanh']=$order['ngay_hoan_thanh'] ?? new UTCDateTime();
                $set['thoi_gian_hoan_thanh']=$order['thoi_gian_hoan_thanh'] ?? $set['ngay_hoan_thanh'];
                if ($method==='cod') {$set['status_thanh_toan']='Đã thanh toán';$set['payment_status']='paid';}
            }
            if ($target==='cancelled') {
                $set['ly_do_huy']=trim($reason);$set['cancelled_at']=new UTCDateTime();
                if (($actor['id'] ?? '')==='payment_expiry') {$set['payment_status']='cancelled';$set['status_thanh_toan']='Quá hạn thanh toán';}
                if (!empty($order['da_tru_ton_kho']) && empty($order['da_hoan_ton_kho']) && empty($order['da_hoan_kho'])) {
                    if ($current!=='shipping' || !empty($set['delivery_return_resell'])) {
                        foreach ($this->items($id,$opts) as $item) $this->restock($item,(int)$item['so_luong'],$opts);
                    }
                    $set['da_hoan_ton_kho']=true;$set['da_hoan_kho']=true;
                }
                $set['da_hoan_diem']=true;
                $this->restoreVoucher($order,$opts);$set['commerce_voucher_restored']=true;
                $this->mascotRelease[$id]=true;
                if (CommercePolicy::paid($order) && (int)($order['tong_tien'] ?? 0)>0) {
                    $key='cancel:'.$id;
                    $this->db->order_aftercare->updateOne(['_id'=>$key],['$setOnInsert'=>[
                        'order_id'=>$id,'customer_id'=>(int)$order['ma_kh'],'kind'=>'cancellation','status'=>'refund_pending',
                        'reason'=>trim($reason),'description'=>'Hoàn tiền đơn đã thanh toán bị hủy.', 'items'=>[],
                        'refund_amount'=>(int)$order['tong_tien'],'history'=>[$this->event('refund_pending',$actor,$reason)],
                        'created_at'=>new UTCDateTime(),'updated_at'=>new UTCDateTime(),
                    ]],$opts+['upsert'=>true]);
                    $set['refund_status']='pending';
                }
            }
            $event=$this->event($target,$actor,trim($reason ?: (string)($delivery['note'] ?? '')));
            $event['from']=$current;$event['to']=$target;
            if ($delivery) $event['delivery_status']=$set['delivery_status'] ?? $order['delivery_status'] ?? '';
            $this->db->hoa_don->updateOne(['ma_hoa_don'=>$id],['$set'=>$set,'$push'=>['order_history'=>$event]],$opts);
            if (($set['payment_status'] ?? '')==='paid') $this->db->chi_tiet_hoa_don->updateMany(['ma_hoa_don'=>$id],['$set'=>['status_thanh_toan'=>'Đã thanh toán']],$opts);
            require_once __DIR__ . '/../models/HoaDon.php';
            (new HoaDon($this->db))->syncLoyaltyForOrder($id,$opts);
            (new HoaDon($this->db))->syncLoyaltyForCustomer((int)$order['ma_kh'],$opts);
            return true;
        });
        $this->releaseMascotSlots();
        return $result;
    }

    /** Sau khi giao dịch hủy đã commit: trả suất giá live mascot (idempotent, lỗi chỉ ghi log, không chặn hủy). */
    private function releaseMascotSlots(): void
    {
        $ids=array_keys($this->mascotRelease);$this->mascotRelease=[];
        foreach ($ids as $orderId) {
            try {
                require_once __DIR__ . '/LiveOffer.php';
                MascotDeal::releaseSafely(LiveOffer::mascotStore($this->db),(int)$orderId);
            } catch (\Throwable $e) {
                error_log('Mascot slot release skipped for order '.(int)$orderId.': '.get_class($e));
            }
        }
    }

    public function items(int $id, array $opts=[]): array
    {
        return array_map(static fn($row)=>(array)$row,iterator_to_array($this->db->chi_tiet_hoa_don->find(['ma_hoa_don'=>$id],$opts),false));
    }

    private function restock(array $item, int $qty, array $opts): void
    {
        $id=(string)$item['ma_san_pham'];
        $or=[['ma_san_pham'=>$id],['id'=>$id]];
        if (ctype_digit($id)) {$or[]=['ma_san_pham'=>(int)$id];$or[]=['id'=>(int)$id];}
        $product=$this->db->san_pham->findOne(['$or'=>$or],$opts);
        if (!$product) throw new DomainException('Không tìm thấy sản phẩm để hoàn kho; cần nhân viên đối chiếu.');
        $field='so_luong_ton_kho';
        foreach (['so_luong_ton_kho','so_luong_ton','ton_kho','stock','quantity'] as $f) if (isset($product[$f]) && $product[$f]!=='') {$field=$f;break;}
        $after=max(0,(int)($product[$field] ?? 0))+$qty;
        $set=[$field=>$after,'so_luong_ton_kho'=>$after,'trang_thai_kho'=>'con_hang','da_khoi_tao_kho'=>true,'updated_at'=>new UTCDateTime()];
        $this->db->san_pham->updateOne(['_id'=>$product['_id']],['$set'=>$set],$opts);
        $this->stockEvents[]=[$id,max(0,(int)($product[$field] ?? 0)),$after];
    }

    private function restoreVoucher(array $order,array $opts): void
    {
        if (!empty($order['commerce_voucher_restored'])) return;
        $id=(int)($order['ma_voucher'] ?? 0);
        if ($id>0) $this->db->voucher->updateOne(['ma_voucher'=>$id,'so_luong_da_dung'=>['$gt'=>0]],['$inc'=>['so_luong_da_dung'=>-1]],$opts);
        if (!empty($order['tier_voucher_reservation'])) $this->db->membership_vouchers->updateOne(
            ['reservation'=>$order['tier_voucher_reservation'],'customer_id'=>(int)$order['ma_kh']],
            ['$set'=>['used_at'=>null],'$unset'=>['reservation'=>1]],$opts);
    }

    public function submit(int $id,string $email,array $input,array $images=[],?array $video=null): string
    {
        return $this->locked($id,function($order,$opts) use ($id,$email,$input,$images,$video) {
            if (!$this->owner($order,$email,$opts)) throw new DomainException('Không tìm thấy đơn hàng của bạn.');
            if (CommercePolicy::status((string)$order['trang_thai'])!=='completed') throw new DomainException('Chỉ gửi đổi trả cho đơn đã hoàn tất.');
            $reason=is_string($input['reason'] ?? null)?$input['reason']:'';
            $description=is_string($input['description'] ?? null)?trim($input['description']):'';
            $resolution=is_string($input['resolution'] ?? 'refund') ? ($input['resolution'] ?? 'refund') : '';
            if (!isset(CommercePolicy::reasons()[$reason]) || mb_strlen($description)<10 || mb_strlen($description)>2000 || !in_array($resolution,['refund','exchange'],true)) throw new DomainException('Chọn lý do, phương án và nhập mô tả từ 10 đến 2.000 ký tự.');
            $seal=is_string($input['seal'] ?? null) ? $input['seal'] : '';
            if (!in_array($seal,['sealed','opened','unknown'],true)) throw new DomainException('Chọn tình trạng seal của sản phẩm.');
            $received=CommercePolicy::timestamp($order['ngay_hoan_thanh'] ?? $order['thoi_gian_hoan_thanh'] ?? null);
            $late=$received<=0 || $received>time() || time()>$received+86400*(int)(CommercePolicy::rules()['return_days'] ?? 7);
            if ($reason==='changed_mind' && ($late || $seal!=='sealed')) throw new DomainException('Đổi ý chỉ áp dụng trong '.(int)(CommercePolicy::rules()['return_days'] ?? 7).' ngày với hàng nguyên seal; khiếu nại lỗi vẫn được tiếp nhận riêng.');
            $selected=$input['quantities'] ?? [];
            if (!is_array($selected)) throw new DomainException('Chọn sản phẩm và số lượng cần đổi trả.');
            $nonce=is_string($input['request_key'] ?? null) ? $input['request_key'] : '';
            if (!preg_match('/^[a-f0-9]{32}$/D',$nonce)) throw new DomainException('Hãy tải lại biểu mẫu trước khi gửi.');
            $key='return:'.$id.':'.$nonce;
            if ($this->db->order_aftercare->findOne(['_id'=>$key],$opts)) return $key;
            $items=$this->items($id,$opts);$lines=[];$hasActiveLine=false;
            $previous=$this->db->order_aftercare->find(['order_id'=>$id,'kind'=>'return','status'=>['$ne'=>'rejected']],
                $opts+['projection'=>['kind'=>1,'status'=>1,'items'=>1]]);
            $usage=CustomerAftercare::lineUsage($previous);
            foreach ($items as $item) {
                $lineId=(string)($item['id'] ?? $item['ma_chi_tiet_hoa_don'] ?? '');
                $value=$selected[$lineId] ?? 0;
                $qty=$value==='' ? 0 : filter_var($value,FILTER_VALIDATE_INT);
                if ($qty===false) throw new DomainException('Số lượng đổi trả phải là số nguyên.');
                if (!$qty) continue;
                if ($qty<0 || $qty>(int)$item['so_luong']) throw new DomainException('Số lượng đổi trả không hợp lệ.');
                $used=$usage[$lineId]['used'] ?? 0;
                if ($used+$qty>(int)$item['so_luong']) throw new DomainException('Sản phẩm đã có yêu cầu hoặc đã được hoàn; không thể gửi trùng số lượng.');
                $hasActiveLine=$hasActiveLine || ($usage[$lineId]['active'] ?? false);
                $lines[]=['line_id'=>$lineId,'product_id'=>(string)$item['ma_san_pham'],'qty'=>$qty,'unit_price'=>(int)$item['don_gia']];
            }
            if (!$lines) throw new DomainException('Chọn ít nhất một sản phẩm với số lượng lớn hơn 0.');
            foreach ($this->db->order_aftercare->find(['order_id'=>$id,'kind'=>'return','reason'=>$reason,
                'resolution'=>$resolution,'description'=>$description,'status'=>['$in'=>['requested','accepted','approved','awaiting_return']]],$opts) as $other) {
                $currentLines=[];
                foreach (($other['items'] ?? []) as $line) $currentLines[]=(array)$line;
                if ($currentLines===$lines) throw new DomainException('Đã có yêu cầu giống hệt đang chờ xử lý. Kiểm tra lịch sử trước khi gửi lại.');
            }
            if ($hasActiveLine) throw new DomainException('Dòng sản phẩm này đang có yêu cầu đổi trả. Vui lòng theo dõi yêu cầu trước.');
            $actor=['role'=>'khach_hang','id'=>(string)$order['ma_kh'],'name'=>'Khách hàng'];
            $this->db->order_aftercare->insertOne(['_id'=>$key,'kind'=>'return','order_id'=>$id,'customer_id'=>(int)$order['ma_kh'],
                'status'=>'requested','reason'=>$reason,'description'=>$description,'resolution'=>$resolution,'seal'=>$seal,
                'late_or_unknown_delivery_date'=>$late,'policy_version'=>(string)(CommercePolicy::rules()['version'] ?? ''),
                'items'=>$lines,'images'=>$images,'has_video'=>$video!==null,'refund_amount'=>0,'history'=>[$this->event('requested',$actor)],
                'created_at'=>new UTCDateTime(),'updated_at'=>new UTCDateTime()],$opts);
            if ($video!==null) $this->db->order_aftercare_media->insertOne(['_id'=>'video:'.$key]+$video,$opts);
            return $key;
        });
    }

    public function listForOrder(int $id): array
    {
        return array_map(static fn($row)=>(array)$row,iterator_to_array($this->db->order_aftercare->find(['order_id'=>$id],['sort'=>['created_at'=>-1]]),false));
    }

    public function process(string $key,string $action,array $actor,array $input=[]): void
    {
        $this->requireStaff($actor);
        $request=$this->db->order_aftercare->findOne(['_id'=>$key]);
        if (!$request) throw new DomainException('Không tìm thấy yêu cầu hậu mãi.');
        $orderId=(int)$request['order_id'];
        $this->locked($orderId,function($order,$opts) use ($key,$action,$actor,$input,$orderId) {
            $request=(array)$this->db->order_aftercare->findOne(['_id'=>$key],$opts);
            $status=(string)$request['status'];$note=is_string($input['note'] ?? null)?trim($input['note']):'';
            if (mb_strlen($note)>2000) throw new DomainException('Ghi chú tối đa 2.000 ký tự.');
            $transitions=['requested'=>['accept'=>'accepted','reject'=>'rejected'],
                'accepted'=>['approve'=>'approved','reject'=>'rejected'],
                'approved'=>['await_return'=>'awaiting_return','receive'=>'received'],
                'awaiting_return'=>['receive'=>'received'],
                'received'=>['refund'=>'refund_pending','exchange'=>'closed','manual_exchange'=>'exchange_manual'],
                'exchange_manual'=>['exchange'=>'closed'],
                'refund_pending'=>['start_refund'=>'refund_pending','fail_refund'=>'refund_pending','complete_refund'=>'refund_pending']];
            if ($status==='received' && ($request['resolution'] ?? 'refund')==='refund' && (int)($request['refund_amount'] ?? 0)===0) $transitions['received']['close_no_refund']='closed';
            $target=$transitions[$status][$action] ?? null;
            if (in_array($status,['received','exchange_manual'],true) && ($request['resolution'] ?? '')==='exchange' && $action==='switch_refund') $target='received';
            if (!$target) throw new DomainException('Trạng thái yêu cầu đã thay đổi hoặc thao tác không được phép.');
            if (in_array($action,['reject','approve','receive','exchange','manual_exchange','fail_refund','close_no_refund'],true) && $note==='') throw new DomainException('Nhập lý do hoặc ghi chú xử lý.');
            $set=['status'=>$target,'updated_at'=>new UTCDateTime()];
            if ($action==='switch_refund') {
                if ($note==='' || empty($input['customer_refund_consent'])) throw new DomainException('Ghi rõ thỏa thuận và xác nhận chủ đơn đồng ý chuyển sang hoàn tiền.');
                $request['resolution']='refund';$set['resolution']='refund';
                $this->applyReturnedBenefits($order,$request,$opts);
                $set['refund_amount']=$this->refundAmount($order,$request,$opts);
                $set['refund_consent_by']=(string)$actor['id'];$set['refund_consent_at']=new UTCDateTime();
            }
            if ($action==='approve') {
                if (!empty($request['late_or_unknown_delivery_date']) && empty($input['exception_ack'])) {
                    throw new DomainException('Cần xác nhận đã xem xét khiếu nại ngoài hạn hoặc thiếu ngày nhận hàng.');
                }
                $currentResolution=$request['resolution'] ?? 'refund';
                $resolution=$input['approved_resolution'] ?? $currentResolution;
                if (!in_array($resolution,['refund','exchange'],true)) throw new DomainException('Chọn phương án đổi hàng hoặc hoàn tiền.');
                if ($resolution!==$currentResolution) {
                    if (empty($input['resolution_consent'])) throw new DomainException('Xác nhận chủ đơn đã đồng ý và ghi rõ phương án mới trong ghi chú.');
                    $set['resolution']=$resolution;
                    $note=($resolution==='exchange'?'Thống nhất đổi hàng. ':'Thống nhất hoàn tiền. ').$note;
                }
            }
            if ($action==='receive') {
                if (!in_array($input['restock'] ?? '',['yes','no'],true)) throw new DomainException('Xác nhận hàng có đủ điều kiện bán lại hay không.');
                $resell=($input['restock']==='yes');
                if ($resell && (($request['seal'] ?? '')!=='sealed' || in_array($request['reason'] ?? '',['defective','damaged','missing_item','wrong_item','not_described'],true))) {
                    throw new DomainException('Không nhập lại kho bán sản phẩm đang khiếu nại lỗi, hư hỏng, sai/thiếu hàng hoặc chưa xác minh được tình trạng.');
                }
                foreach ($request['items'] as $line) if ($resell) $this->restock(['ma_san_pham'=>$line['product_id']],(int)$line['qty'],$opts);
                $set['restocked']=$resell;$set['received_at']=new UTCDateTime();
                // A like-for-like exchange keeps the purchase and its benefits in force.
                if (($request['resolution'] ?? 'refund')==='refund') $this->applyReturnedBenefits($order,$request,$opts);
                $set['refund_amount']=($request['resolution'] ?? 'refund')==='refund'?$this->refundAmount($order,$request,$opts):0;
            }
            if ($action==='refund') {
                if (($request['resolution'] ?? 'refund')!=='refund') throw new DomainException('Cần thỏa thuận với khách trước khi chuyển đổi hàng sang hoàn tiền.');
                $payment=$this->refundPayment($order);
                $max=min((int)($request['refund_amount'] ?? 0),$payment['paid_amount']-(int)($order['commerce_refunded_amount'] ?? 0));
                $approved=filter_var($input['approved_amount'] ?? $max,FILTER_VALIDATE_INT);
                if ($approved===false || $approved<=0 || $approved>$max) throw new DomainException('Khoản duyệt phải lớn hơn 0 và nằm trong giới hạn tiền thực thu còn được hoàn.');
                $set['refund_amount']=$approved;
                $set['refund_payment']=$payment;
                $set['refund_state']='pending';
            }
            if ($action==='start_refund' || $action==='fail_refund') {
                $state=$request['refund_state'] ?? 'pending';
                $next=$action==='start_refund'?'processing':'failed';
                if ($state===$next) throw new DomainException('Trạng thái hoàn tiền đã được ghi nhận.');
                $set['refund_state']=$next;
            }
            if ($action==='manual_exchange' && ($request['resolution'] ?? '')!=='exchange') throw new DomainException('Yêu cầu này chọn hoàn tiền.');
            if ($action==='exchange') {
                if (($request['resolution'] ?? '')!=='exchange') throw new DomainException('Yêu cầu này chọn hoàn tiền.');
                $reference=trim((string)($input['replacement_reference'] ?? ''));
                if ($reference==='' || mb_strlen($reference)>150 || empty($input['replacement_dispatched'])) throw new DomainException('Nhập mã phiếu xuất thay thế và xác nhận đã xuất hàng.');
                foreach ($request['items'] as $line) $this->reserveReplacement((string)$line['product_id'],(int)$line['qty'],$opts);
                $set['replacement_reference']=$reference;
                $set['replacement_dispatched_at']=new UTCDateTime();
            }
            if ($action==='complete_refund') $this->completeRefund($order,$request,$actor,$input,$set,$opts);
            $event=$set['status'];
            if (in_array($action,['start_refund','fail_refund','complete_refund'],true) && $event!=='refunded') {
                $event='refund_'.$set['refund_state'];
            }
            if ($action==='complete_refund') {
                $amount=(int)$input['transferred_amount'];
                $note='Đã đối chiếu khoản chuyển '.number_format($amount,0,',','.').' ₫.'
                    .($note===''?'':' '.$note);
            }
            $this->db->order_aftercare->updateOne(['_id'=>$key,'status'=>$status],['$set'=>$set,'$push'=>['history'=>$this->event($event,$actor,$note)]],$opts);
            $this->db->hoa_don->updateOne(['ma_hoa_don'=>$orderId],['$push'=>['order_history'=>$this->event('aftercare_'.$event,$actor,$note)],'$set'=>['updated_at'=>new UTCDateTime()]],$opts);
            require_once __DIR__ . '/../models/HoaDon.php';
            (new HoaDon($this->db))->syncLoyaltyForCustomer((int)$order['ma_kh'],$opts);
        });
    }

    /** Allocate each line's net cash by prefix rounding, then quantity; total cannot exceed paid cash. */
    public function refundAmount(array $order,array $request,array $opts=[]): int
    {
        if (!CommercePolicy::paid($order)) return 0;
        $items=$this->items((int)$order['ma_hoa_don'],$opts);
        usort($items,static fn($a,$b)=>strcmp((string)($a['id'] ?? ''),(string)($b['id'] ?? '')));
        $gross=array_sum(array_map(static fn($x)=>(int)$x['don_gia']*(int)$x['so_luong'],$items));
        if ($gross<=0) throw new DomainException('Dữ liệu giá trị dòng đơn cần được đối chiếu.');
        $net=max(0,(int)$order['tong_tien']-(int)($order['phi_van_chuyen'] ?? 0));$prefix=0;$amount=0;
        foreach ($items as $item) {
            $lineGross=(int)$item['don_gia']*(int)$item['so_luong'];
            $lineCash=intdiv($net*($prefix+$lineGross),$gross)-intdiv($net*$prefix,$gross);$prefix+=$lineGross;
            foreach ($request['items'] as $line) if ((string)$line['line_id']===(string)($item['id'] ?? $item['ma_chi_tiet_hoa_don'] ?? '')) {
                $previous=0;
                foreach ($this->db->order_aftercare->find(['order_id'=>(int)$order['ma_hoa_don'],'_id'=>['$ne'=>$request['_id']],
                    'status'=>['$in'=>['received','refund_pending','refunded','closed']],'kind'=>'return','resolution'=>'refund'],$opts) as $other) {
                    foreach ($other['items'] as $r) if ((string)$r['line_id']===(string)$line['line_id']) $previous+=(int)$r['qty'];
                }
                $amount+=intdiv($lineCash*($previous+(int)$line['qty']),(int)$item['so_luong'])-intdiv($lineCash*$previous,(int)$item['so_luong']);
            }
        }
        // Shipping is reimbursed once, on a full return for store/product fault.
        $faultReasons=['defective','wrong_item','missing_item','damaged','not_described'];
        $allFault=in_array($request['reason'],$faultReasons,true);
        foreach ($this->db->order_aftercare->find(['order_id'=>(int)$order['ma_hoa_don'],'_id'=>['$ne'=>$request['_id']],
            'kind'=>'return','resolution'=>'refund','status'=>['$in'=>['received','refund_pending','refunded','closed']]],$opts) as $other) {
            if (!in_array($other['reason'],$faultReasons,true)) $allFault=false;
        }
        if (!empty($order['commerce_full_return']) && empty($order['commerce_shipping_allocated']) && $allFault) {
            $amount+=(int)($order['phi_van_chuyen'] ?? 0);
            $this->db->hoa_don->updateOne(['ma_hoa_don'=>(int)$order['ma_hoa_don']],['$set'=>['commerce_shipping_allocated'=>true]],$opts);
        }
        return min(max(0,$amount),(int)$order['tong_tien']);
    }

    private function applyReturnedBenefits(array &$order,array $request,array $opts): void
    {
        $id=(int)$order['ma_hoa_don'];$items=$this->items($id,$opts);$gross=0;$returned=0;$all=true;
        foreach ($items as $item) {
            $key=(string)($item['id'] ?? $item['ma_chi_tiet_hoa_don'] ?? '');$qty=0;
            foreach ($this->db->order_aftercare->find(['order_id'=>$id,'kind'=>'return','resolution'=>'refund','status'=>['$in'=>['received','refund_pending','refunded','closed']]],$opts) as $other) {
                foreach ($other['items'] as $r) if ((string)$r['line_id']===$key) $qty+=(int)$r['qty'];
            }
            foreach ($request['items'] as $r) if ((string)$r['line_id']===$key) $qty+=(int)$r['qty'];
            $gross+=(int)$item['don_gia']*(int)$item['so_luong'];$returned+=(int)$item['don_gia']*$qty;
            if ($qty<(int)$item['so_luong']) $all=false;
            if ($qty>0) $this->reverseReviewReward($id,$key,(int)$order['ma_kh'],$opts);
        }
        $ratio=$gross>0 ? min($returned,$gross) : 0;
        $fields=['commerce_returned_gross'=>$ratio,'commerce_full_return'=>$all,
            'commerce_returned_points'=>$gross>0?intdiv((int)($order['diem_su_dung'] ?? 0)*$ratio,$gross):0,
            'commerce_revoked_order_points'=>$gross>0?intdiv((int)($order['diem_cong'] ?? 0)*$ratio,$gross):0];
        if ($all) {$this->restoreVoucher($order,$opts);$fields['commerce_voucher_restored']=true;}
        $this->db->hoa_don->updateOne(['ma_hoa_don'=>$id],['$set'=>$fields],$opts);
        $order=array_merge($order,$fields);
    }

    public function reverseReviewReward(int $orderId,string $itemId,int $customerId,array $opts): void
    {
        require_once __DIR__ . '/../models/DanhGia.php';
        $key=(new DanhGia($this->db))->reviewPurchaseKey((string)$orderId,$itemId);$source='review:'.$key;
        $grant=$this->db->reward_xu_ledger->findOne(['source_key'=>$source,'ma_kh'=>$customerId,'source'=>'review'],$opts);
        if ($grant && (int)$grant['amount_xu']>0) {
            $reverse='review-reversal:'.$key;
            $this->db->reward_xu_ledger->updateOne(['_id'=>$reverse],['$setOnInsert'=>[
                'source_key'=>$reverse,'source'=>'review_reversal','customer_id'=>(string)$customerId,'ma_kh'=>$customerId,
                'amount_xu'=>-(int)$grant['amount_xu'],'date_vn'=>date('Y-m-d'),'created_at'=>new UTCDateTime(),
                'meta'=>['review_key'=>$key,'order_id'=>$orderId,'reason'=>'Dòng hàng hoàn trả hoặc đánh giá bị từ chối'],
            ]],$opts+['upsert'=>true]);
        }
        $this->db->danh_gia_san_pham->updateOne(['_id'=>$key,'ma_khach_hang'=>$customerId],['$set'=>['xu_reward_status'=>'revoked']],$opts);
        $this->db->danh_gia->updateMany(['ma_kh'=>$customerId,'ma_hoa_don'=>['$in'=>[$orderId,(string)$orderId]],
            'ma_chi_tiet_hoa_don'=>['$in'=>[$itemId,ctype_digit($itemId)?(int)$itemId:$itemId]]],['$set'=>['commerce_reward_revoked'=>true]],$opts);
    }

    private function refundPayment(array $order): array
    {
        $method=strtolower((string)($order['hinh_thuc_thanh_toan'] ?? 'cod'));
        $reference=trim((string)($order['transaction_id'] ?? ''));
        if ($method==='bank_transfer_qr' && CommercePolicy::paid($order) && $reference==='') {
            throw new DomainException('Cần đối chiếu giao dịch nhận tiền gốc SePay trước khi hoàn.');
        }
        return ['method'=>$method,'reference'=>$reference,'paid_amount'=>CommercePolicy::paid($order)?(int)$order['tong_tien']:0];
    }

    private function completeRefund(array $order,array $request,array $actor,array $input,array &$set,array $opts): void
    {
        $payment=$this->refundPayment($order);
        $approved=(int)($request['refund_amount'] ?? 0);
        $previous=(int)($request['refund_recorded_amount'] ?? 0);
        $amount=filter_var($input['transferred_amount'] ?? null,FILTER_VALIDATE_INT);
        if ($amount===false || $amount<=0 || $amount>$approved-$previous) throw new DomainException('Nhập số tiền thực chuyển hợp lệ, không vượt khoản còn phải hoàn.');
        $method=(string)($input['refund_method'] ?? '');$reference=trim((string)($input['transaction_reference'] ?? ''));
        $paidAt=trim((string)($input['refund_at'] ?? ''));$account=trim((string)($input['refund_account'] ?? ''));
        if (!in_array($method,['bank_transfer','original'],true) || !preg_match('/^[A-Za-z0-9_.:\/-]{6,100}$/D',$reference)
            || CommercePolicy::timestamp($paidAt)<=0 || CommercePolicy::timestamp($paidAt)>time()+300 || empty($input['evidence_confirmed'])) {
            throw new DomainException('Chọn phương thức, nhập mã giao dịch, thời gian hoàn tiền và xác nhận đã đối chiếu chứng từ.');
        }
        if ($method==='original' && $payment['method']!=='vnpay') throw new DomainException('Đơn COD và SePay được hoàn qua chuyển khoản thủ công.');
        if ($method==='bank_transfer' && (mb_strlen($account)<10 || mb_strlen($account)>300)) throw new DomainException('Nhập thông tin tài khoản nhận hoàn đã được chủ đơn xác nhận.');
        $proof=$input['refund_proof'] ?? null;
        if (!is_array($proof) || !in_array($proof['mime'] ?? '',['image/jpeg','image/png','image/webp'],true)
            || !(($proof['data'] ?? null) instanceof \MongoDB\BSON\Binary)) throw new DomainException('Đính kèm ảnh chứng từ chuyển tiền hợp lệ.');
        if (CommercePolicy::timestamp($paidAt)<max(CommercePolicy::timestamp($order['ngay_dat'] ?? null),CommercePolicy::timestamp($order['payment_time'] ?? null))) {
            throw new DomainException('Thời gian hoàn tiền không thể trước thời gian đặt hàng hoặc lúc ghi nhận thanh toán.');
        }
        $sent=(int)($order['commerce_refunded_amount'] ?? 0);
        if ($sent+$amount>$payment['paid_amount']) throw new DomainException('Số tiền hoàn vượt số tiền đã thanh toán.');
        $refKey=hash('sha256',mb_strtolower($reference));
        if ($this->db->order_refund_references->findOne(['_id'=>$refKey],$opts)) throw new DomainException('Mã giao dịch hoàn tiền đã được ghi nhận.');
        $at=new UTCDateTime(CommercePolicy::timestamp($paidAt)*1000);
        $now=new UTCDateTime();
        $this->db->order_refund_references->insertOne(['_id'=>$refKey,'order_id'=>(int)$order['ma_hoa_don'],
            'request_id'=>$request['_id'],'amount'=>$amount,'reference'=>$reference,'method'=>$method,
            'refund_at'=>$at,'actor_id'=>(string)$actor['id'],'actor_name'=>(string)($actor['name'] ?? ''),
            'proof'=>$proof,'created_at'=>$now],$opts);
        $complete=$previous+$amount===$approved;
        $set+=['refund_method'=>$method,'transaction_reference'=>$reference,'refund_at'=>$at,
            'refund_account'=>$method==='bank_transfer'?$account:'Phương thức thanh toán gốc','evidence_confirmed_by'=>(string)$actor['id'],
            'refund_payment'=>$payment,'refund_recorded_amount'=>$previous+$amount,'refund_state'=>$complete?'refunded':'processing'];
        $set['status']=$complete?'refunded':'refund_pending';
        $new=$sent+$amount;$full=$new===$payment['paid_amount'];
        $this->db->hoa_don->updateOne(['ma_hoa_don'=>(int)$order['ma_hoa_don']],['$set'=>[
            'commerce_refunded_amount'=>$new,'refund_status'=>$full?'refunded':'partially_refunded',
        ]],$opts);
    }

    public function rejectReview(string $ref,int $reviewId,array $actor,string $reason): void
    {
        $this->requireStaff($actor);
        if (($actor['role'] ?? '')!=='admin') throw new DomainException('Chỉ quản trị viên được từ chối đánh giá và thu hồi thưởng.');
        $reason=trim($reason);
        if (mb_strlen($reason)<10 || mb_strlen($reason)>1000) throw new DomainException('Nhập lý do từ chối từ 10 đến 1.000 ký tự; không từ chối chỉ vì khách chấm sao thấp.');
        require_once __DIR__.'/../models/QuanTri.php';
        $filter=QuanTri::reviewDocumentFilter($ref,$reviewId);
        $review=$filter?$this->db->danh_gia_san_pham->findOne($filter):null;
        if (!$review || ($review['review_source'] ?? '')!=='customer_order') throw new DomainException('Chỉ áp dụng cho đánh giá xác thực gắn dòng đơn hiện hành.');
        $orderId=(int)$review['ma_hoa_don'];$customer=(int)$review['ma_khach_hang'];
        $this->locked($orderId,function($order,$opts) use ($filter,$orderId,$customer,$reason,$actor,$review) {
            $current=$this->db->danh_gia_san_pham->findOne($filter,$opts);
            if (($current['moderation_decision'] ?? '')==='rejected') return;
            $this->db->danh_gia_san_pham->updateOne($filter,['$set'=>['trang_thai'=>'an','moderation_decision'=>'rejected',
                'moderation_reason'=>$reason,'updated_at'=>new UTCDateTime()],
                '$push'=>['moderation_history'=>$this->event('rejected',$actor,$reason)]],$opts);
            $this->reverseReviewReward($orderId,(string)$review['ma_chi_tiet_hoa_don'],$customer,$opts);
            require_once __DIR__.'/../models/HoaDon.php';
            (new HoaDon($this->db))->syncLoyaltyForCustomer($customer,$opts);
        });
    }

    private function reserveReplacement(string $id,int $qty,array $opts): void
    {
        $ids=[$id];if (ctype_digit($id)) $ids[]=(int)$id;
        $product=$this->db->san_pham->findOne(['$or'=>[['ma_san_pham'=>['$in'=>$ids]],['id'=>['$in'=>$ids]]]],$opts);
        if (!$product || !in_array((string)($product['trang_thai'] ?? 'active'),['active','hien_thi'],true)) throw new DomainException('Sản phẩm thay thế không còn bán. Cần liên hệ khách về phương án khác.');
        $field='so_luong_ton_kho';
        foreach (['so_luong_ton_kho','so_luong_ton','ton_kho','stock','quantity'] as $f) if (isset($product[$f]) && $product[$f]!=='') {$field=$f;break;}
        $stock=(int)($product[$field] ?? 0);
        if ($stock<$qty) throw new DomainException('Kho không đủ hàng cùng sản phẩm để đổi. Chưa xác nhận xuất hàng thay thế.');
        $after=$stock-$qty;
        $this->db->san_pham->updateOne(['_id'=>$product['_id']],['$set'=>[$field=>$after,'so_luong_ton_kho'=>$after,
            'trang_thai_kho'=>$after>0?'con_hang':'het_hang','updated_at'=>new UTCDateTime()]],$opts);
        $this->stockEvents[]=[$id,$stock,$after];
    }
}
