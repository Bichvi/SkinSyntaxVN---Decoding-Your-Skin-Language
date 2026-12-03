<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/CommerceAftercare.php';
require_once __DIR__ . '/../services/CommerceCsrf.php';
require_once __DIR__ . '/../models/QuanTri.php';
require_once __DIR__ . '/../models/AftercareWorkQueue.php';

final class AftercareController
{
    private CommerceAftercare $service;
    private $db;

    public function __construct($db)
    {
        $this->service=new CommerceAftercare($db);$this->db=$this->service->database();
    }

    private function identity(bool $staff=false): array
    {
        if (!is_logged_in()) {
            set_flash('error','Vui lòng đăng nhập để xem thông tin đơn hàng.');
            redirect(BASE_URL.'/index.php?r=dangnhap');
        }
        $user=current_user() ?? [];$role=current_role();
        if (!in_array($role,$staff?['admin','nhanvien']:['khach_hang','admin','nhanvien'],true)) {
            http_response_code(403);exit('Bạn không có quyền truy cập chức năng này.');
        }
        if (in_array($role,['admin','nhanvien'],true) && !(new QuanTri($this->db))->isStaffAccountActive((int)($user['ma_nv'] ?? 0))) {
            http_response_code(403);exit('Tài khoản nhân viên đã bị tạm khóa hoặc ngừng hoạt động.');
        }
        return CommerceAftercare::actor($user,$role);
    }

    public function show(): void
    {
        $actor=$this->identity();$staff=in_array($actor['role'],['admin','nhanvien'],true);
        header('Cache-Control: private, no-store');header('X-SS-No-Store-Page: 1');
        $id=filter_var($_GET['order_id'] ?? 0,FILTER_VALIDATE_INT) ?: 0;
        $order=$this->db->hoa_don->findOne(['ma_hoa_don'=>$id]);
        if (!$order || (!$staff && !$this->service->owner((array)$order,$actor['email']))) {
            http_response_code(404);echo 'Không tìm thấy đơn hàng của bạn.';return;
        }
        $order=(array)$order;
        $refundEntries=[];$lineUsage=[];
        $focus=is_string($_GET['request_id'] ?? null)?$_GET['request_id']:'';
        if (!$staff && $focus!=='') {
            $request=$this->db->order_aftercare->findOne(['_id'=>$focus,'order_id'=>$id,'customer_id'=>(int)$order['ma_kh']],
                ['projection'=>['images.data'=>0]]);
            if (!$request) {http_response_code(404);echo 'Không tìm thấy yêu cầu hậu mãi của đơn này.';return;}
            $requests=[(array)$request];
        } else {
            $requests=$this->service->listForOrder($id);
            if (!$staff) $lineUsage=CustomerAftercare::lineUsage($requests);
        }
        $items=$this->service->items($id);
        if ($staff) {
            foreach ($this->db->order_refund_references->find(['order_id'=>$id],['projection'=>['proof.data'=>0],'sort'=>['created_at'=>1]]) as $entry) {
                $refundEntries[(string)$entry['request_id']][]=$entry;
            }
        }
        $productNames=[];$productImages=[];
        foreach ($items as $item) {
            $sku=(string)$item['ma_san_pham'];$ids=[$sku];if (ctype_digit($sku)) $ids[]=(int)$sku;
            $product=$this->db->san_pham->findOne(['ma_san_pham'=>['$in'=>$ids]],['projection'=>['ten_san_pham'=>1,'ten_sp'=>1,'link_hinh_anh'=>1,'hinh_anh'=>1]]);
            $productNames[$sku]=(string)($product['ten_san_pham'] ?? $product['ten_sp'] ?? ('Sản phẩm #'.$sku));
            if (!$staff) $productImages[$sku]=resolve_image_url((string)($item['link_hinh_anh'] ?? $product['link_hinh_anh'] ?? $product['hinh_anh'] ?? ''));
        }
        $labels=CommercePolicy::labels();$reasons=CommercePolicy::reasons();$policy=CommercePolicy::rules();
        $csrf=CommerceCsrf::token();$requestKey=bin2hex(random_bytes(16));
        $viewDir=defined('VIEW_DIR')?VIEW_DIR:dirname(__DIR__,3).'/frontend/views';
        if ($staff) {
            $pageTitle='Lịch sử và hậu mãi đơn #'.$id;
            require $viewDir.'/admin/layouts/header.php';
        } else require $viewDir.'/layouts/header.php';
        require $viewDir.'/orders/aftercare.php';
        require $viewDir.($staff?'/admin/layouts/footer.php':'/layouts/footer.php');
    }

    public function listing(): void
    {
        $actor=$this->identity(true);$csrf=CommerceCsrf::token();$labels=CommercePolicy::labels();
        header('Cache-Control: private, no-store');header('X-SS-No-Store-Page: 1');
        $status=is_string($_GET['status'] ?? null)?$_GET['status']:'';
        $refundOnly=($_GET['tab'] ?? '')==='refunds';
        $refundLabels=CommercePolicy::refundLabels();
        $q=is_string($_GET['q'] ?? null)?mb_substr(trim($_GET['q']),0,100):'';
        $conditions=[];
        $queueFilter=AftercareWorkQueue::filter($status,$refundOnly);
        $queueFilterLabels=AftercareWorkQueue::filterLabels($refundOnly);
        if ($refundOnly) {
            $conditions[]=['status'=>['$in'=>['refund_pending','refunded']]];
            if ($queueFilter!==null) $conditions[]=$queueFilter;
            elseif ($status==='pending') $conditions[]=['status'=>'refund_pending','refund_state'=>['$in'=>[null,'pending']]];
            elseif ($status==='refunded') $conditions[]=['status'=>'refunded'];
            elseif (isset($refundLabels[$status])) $conditions[]=['refund_state'=>$status];
        } elseif ($queueFilter!==null) $conditions[]=$queueFilter;
        elseif (isset($labels[$status])) $conditions[]=['status'=>$status];
        if ($q!=='') {
            $orderSearch=ltrim($q,'#');
            $match=[['_id'=>$q],['transaction_reference'=>$q],['refund_payment.reference'=>$q]];
            if (ctype_digit($orderSearch)) $match[]=['order_id'=>(int)$orderSearch];
            $entry=$this->db->order_refund_references->findOne(['_id'=>hash('sha256',mb_strtolower($q))],['projection'=>['request_id'=>1]]);
            if ($entry) $match[]=['_id'=>(string)$entry['request_id']];
            $paymentOrder=$this->db->hoa_don->findOne(['transaction_id'=>$q],['projection'=>['ma_hoa_don'=>1]]);
            if ($paymentOrder) $match[]=['order_id'=>(int)$paymentOrder['ma_hoa_don']];
            $conditions[]=['$or'=>$match];
        }
        $filter=$conditions?['$and'=>$conditions]:[];
        $page=max(1,min(10000,(int)($_GET['page'] ?? 1)));$count=$this->db->order_aftercare->countDocuments($filter);
        $requests=iterator_to_array($this->db->order_aftercare->find($filter,['projection'=>['images'=>0],
            'sort'=>['created_at'=>-1],'limit'=>30,'skip'=>($page-1)*30]),false);
        $orders=[];$customers=[];
        if ($refundOnly && $requests) {
            $ids=array_values(array_unique(array_map(static fn($row)=>(int)$row['order_id'],$requests)));
            foreach ($this->db->hoa_don->find(['ma_hoa_don'=>['$in'=>$ids]]) as $order) $orders[(int)$order['ma_hoa_don']]=(array)$order;
            $customerIds=array_values(array_unique(array_map(static fn($order)=>(int)$order['ma_kh'],$orders)));
            foreach ($this->db->khach_hang->find(['ma_kh'=>['$in'=>$customerIds]],['projection'=>['ma_kh'=>1,'ho_ten'=>1]]) as $customer) {
                $customers[(int)$customer['ma_kh']]=(string)($customer['ho_ten'] ?? '');
            }
        }
        $pageTitle='Đổi trả và hoàn tiền';$viewDir=defined('VIEW_DIR')?VIEW_DIR:dirname(__DIR__,3).'/frontend/views';
        require $viewDir.'/admin/layouts/header.php';require $viewDir.'/admin/aftercare.php';require $viewDir.'/admin/layouts/footer.php';
    }

    public function save(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {http_response_code(405);return;}
        if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0)>0) {
            http_response_code(413);echo 'Không đọc được biểu mẫu. Kiểm tra tổng dung lượng tệp và thử lại.';return;
        }
        $actor=$this->identity();$id=max(0,(int)($_POST['order_id'] ?? 0));
        $url=BASE_URL.'/index.php?r=order_aftercare&order_id='.$id;
        if (!CommerceCsrf::valid($_POST['commerce_csrf'] ?? null)) {http_response_code(403);echo 'Phiên xác nhận không hợp lệ. Vui lòng tải lại trang.';return;}
        try {
            if (($_POST['operation'] ?? '')==='submit') {
                if ($actor['role']!=='khach_hang') throw new DomainException('Chỉ khách hàng sở hữu đơn được gửi yêu cầu đổi trả.');
                $key=$this->service->submit($id,$actor['email'],$_POST,$this->evidence($_FILES['evidence'] ?? []),
                    $this->upload($_FILES['video'] ?? [],true));
                $url.='&request_id='.rawurlencode($key).'#aftercare-focus';
                set_flash('success','Đã gửi yêu cầu đổi trả. Bạn có thể theo dõi lịch sử xử lý tại đây.');
            } else {
                $operation=is_string($_POST['operation'] ?? null)?$_POST['operation']:'';
                $key=is_string($_POST['request_id'] ?? null)?$_POST['request_id']:'';
                $input=$_POST;
                if (!in_array($actor['role'],['admin','nhanvien'],true)) {
                    http_response_code(403);
                    return;
                }
                if (!$this->db->order_aftercare->findOne(['_id'=>$key,'order_id'=>$id],['projection'=>['_id'=>1]])) {
                    throw new DomainException('Phiếu hậu mãi không thuộc đơn hàng này. Mở lại đúng phiếu trước khi xử lý.');
                }
                if ($operation==='complete_refund') {
                    $input['refund_proof']=$this->upload($_FILES['refund_proof'] ?? []);
                }
                $this->service->process($key,$operation,$actor,$input);
                $url.='&request_id='.rawurlencode($key).'#aftercare-focus';
                set_flash('success','Đã cập nhật yêu cầu hậu mãi.');
            }
        } catch (DomainException $e) {set_flash('error',$e->getMessage());}
        catch (Throwable $e) {error_log('Aftercare operation failed: '.get_class($e));set_flash('error','Chưa thể xử lý yêu cầu. Vui lòng tải lại trang để kiểm tra trước khi thử lại.');}
        redirect($url);
    }

    /** Keep evidence private in Mongo, bounded below the BSON document size limit. */
    private function evidence(array $files): array
    {
        if (!$files) return [];
        if (!is_array($files['error'] ?? null) || count($files['error'])>3) throw new DomainException('Chọn tối đa 3 ảnh minh chứng.');
        $result=[];
        foreach ($files['error'] as $index=>$error) {
            $asset=$this->upload(['error'=>$error,'tmp_name'=>$files['tmp_name'][$index] ?? null]);
            if ($asset!==null) $result[]=$asset;
        }
        return $result;
    }

    private function upload(array $file,bool $video=false): ?array
    {
        if (!$file || ($file['error'] ?? null)===UPLOAD_ERR_NO_FILE) return null;
        $path=$file['tmp_name'] ?? null;
        $maxMb=$video?8:2;
        if (($file['error'] ?? null)!==UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
            throw new DomainException("Tệp tải lên không hợp lệ hoặc vượt giới hạn {$maxMb} MB.");
        }
        $size=filesize($path);
        if (!$size || $size>$maxMb*1024*1024) throw new DomainException("Dung lượng tệp phải lớn hơn 0 và không quá {$maxMb} MB.");
        $type=(new finfo(FILEINFO_MIME_TYPE))->file($path);
        if ($video) {
            if (!in_array($type,['video/mp4','video/webm'],true)) throw new DomainException('Chỉ nhận video MP4 hoặc WebM hợp lệ.');
        } else {
            $dimensions=@getimagesize($path);
            if (!in_array($type,['image/jpeg','image/png','image/webp'],true) || !$dimensions || ($dimensions['mime'] ?? '')!==$type || $dimensions[0]*$dimensions[1]>16000000) {
                throw new DomainException('Chỉ nhận ảnh JPG, PNG hoặc WebP hợp lệ, tối đa 16 triệu pixel.');
            }
        }
        $data=file_get_contents($path);
        if ($data===false) throw new DomainException('Không đọc được tệp tải lên.');
        return ['mime'=>$type,'data'=>new \MongoDB\BSON\Binary($data)];
    }

    public function image(): void
    {
        $actor=$this->identity();$key=is_string($_GET['request_id'] ?? null)?$_GET['request_id']:'';
        $index=filter_var($_GET['image'] ?? -1,FILTER_VALIDATE_INT);
        $request=$this->db->order_aftercare->findOne(['_id'=>$key]);
        $order=$request?$this->db->hoa_don->findOne(['ma_hoa_don'=>(int)$request['order_id']]):null;
        if (!$request || !$order || ($actor['role']==='khach_hang' && !$this->service->owner((array)$order,$actor['email']))) {http_response_code(404);return;}
        $asset=null;
        $proof=$_GET['proof'] ?? null;
        if ($proof!==null) {
            if ($actor['role']!=='khach_hang' && is_string($proof) && preg_match('/^[a-f0-9]{64}$/D',$proof)) {
                $entry=$this->db->order_refund_references->findOne(['_id'=>$proof,'request_id'=>$key]);
                $asset=$entry['proof'] ?? null;
            }
        } elseif (($_GET['media'] ?? '')==='video') {
            if (!empty($request['has_video'])) $asset=$this->db->order_aftercare_media->findOne(['_id'=>'video:'.$key]);
        } elseif ($index!==false && $index>=0) $asset=$request['images'][$index] ?? null;
        if (!(($asset['data'] ?? null) instanceof \MongoDB\BSON\Binary)) {http_response_code(404);return;}
        $data=$asset['data']->getData();
        header('Content-Type: '.$asset['mime']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        if (str_starts_with((string)$asset['mime'],'video/')) {
            $size=strlen($data);
            header('Accept-Ranges: bytes');
            $range=$_SERVER['HTTP_RANGE'] ?? null;
            if (is_string($range) && preg_match('/^bytes=(\d*)-(\d*)$/D',$range,$parts)) {
                $start=$parts[1]===''?max(0,$size-(int)$parts[2]):(int)$parts[1];
                $end=($parts[1]==='' || $parts[2]==='')?$size-1:min($size-1,(int)$parts[2]);
                if ($start>$end) {
                    http_response_code(416);
                    header('Content-Range: bytes */'.$size);
                    return;
                }
                http_response_code(206);
                header("Content-Range: bytes {$start}-{$end}/{$size}");
                $data=substr($data,$start,$end-$start+1);
            }
        }
        header('Content-Length: '.strlen($data));
        echo $data;
    }

    public function rejectReview(): void
    {
        $actor=$this->identity(true);
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {http_response_code(405);return;}
        if (!CommerceCsrf::valid($_POST['commerce_csrf'] ?? null)) {http_response_code(403);echo 'Phiên xác nhận không hợp lệ. Vui lòng tải lại trang.';return;}
        try {
            $this->service->rejectReview((string)($_POST['review_ref'] ?? ''),(int)($_POST['ma_danh_gia'] ?? 0),$actor,(string)($_POST['rejection_reason'] ?? ''));
            set_flash('success','Đã từ chối đánh giá và đối chiếu thu hồi Xu đã cấp.');
        } catch (DomainException $e) {set_flash('error',$e->getMessage());}
        catch (Throwable $e) {error_log('Review rejection failed: '.get_class($e));set_flash('error','Chưa thể từ chối đánh giá. Vui lòng thử lại.');}
        redirect(BASE_URL.'/index.php?r=admin_reviews&'.http_build_query(['detail'=>(int)($_POST['ma_danh_gia'] ?? 0),'review_ref'=>(string)($_POST['review_ref'] ?? '')]));
    }
}
