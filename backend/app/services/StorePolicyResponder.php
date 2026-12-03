<?php
declare(strict_types=1);

require_once __DIR__ . '/SupportKnowledge.php';
require_once __DIR__ . '/CommerceAftercare.php';

/** Authored commerce answers bypass LLM/cache. Product/routine advice stays on its existing path. */
final class StorePolicyResponder
{
    public function __construct(private $db) {}

    public function reply(string $message, string $baseUrl, ?array $user, string $role): ?array
    {
        $fold=SupportKnowledge::fold($message);
        $personal=preg_match('/\b(?:don(?: hang)?|order)\s*(?:so|ma)?\s*(\d+)\b/',$fold,$match)
            || preg_match('/\bdon(?: hang)? (?:cua toi|cua minh|cua khach|cua nguoi khac)\b/',$fold);
        $knowledge=new SupportKnowledge();
        if ($personal) {
            if (!$user || $role!=='khach_hang') return $this->response('Vui lòng đăng nhập bằng tài khoản khách hàng để xem đơn thuộc tài khoản của bạn. Mình không cung cấp thông tin đơn của người khác.','theo-doi-don',$knowledge,$baseUrl);
            $id=(int)($match[1] ?? 0);
            if (!$id) return $this->response('Bạn mở Hồ sơ → Lịch sử đơn hàng để chọn đơn, hoặc gửi mã đơn cần kiểm tra. Chỉ đơn thuộc tài khoản đang đăng nhập mới được tra cứu.','theo-doi-don',$knowledge,$baseUrl);
            $service=new CommerceAftercare($this->db);
            $order=$service->database()->hoa_don->findOne(['ma_hoa_don'=>$id]);
            if (!$order || !$service->owner((array)$order,(string)($user['email'] ?? ''))) return $this->response('Không tìm thấy đơn hàng thuộc tài khoản của bạn. Mình không cung cấp thông tin đơn của người khác.','theo-doi-don',$knowledge,$baseUrl);
            return $this->response('Đơn #'.$id.': '.(string)$order['trang_thai'].'. Thanh toán: '.(string)($order['status_thanh_toan'] ?? 'Chưa có xác nhận').'. Xem lịch sử và yêu cầu hậu mãi trong tài khoản.','theo-doi-don',$knowledge,$baseUrl);
        }
        if (!preg_match('/\b(?:doi tra|doi hang|tra hang|tra lai|tra mot|co duoc tra|tra duoc|tra dc|mo seal|khui seal|mo nap|hoan tien|tien hoan|hoan xu|thu hoi xu|huy don|don dang giao|van chuyen|giao hang|phi ship|freeship|voucher|diem thanh vien|thanh toan|mua hang|dat hang|danh gia.*(?:xu|thuong)|(?:xu|thuong).*danh gia|chinh sach.*(?:shop|cua hang|skinsyntax))\b/',$fold)) return null;
        $ranked=$knowledge->rank($message,3,$baseUrl);
        if (!$ranked) return $this->response('Chưa có thông tin chính sách được xác nhận cho câu hỏi này. Vui lòng liên hệ nhân viên qua Trung tâm trợ giúp.','lien-he',$knowledge,$baseUrl);
        $answers=[];$sources=[];
        foreach ($ranked as $entry) {
            $article=$entry['article'];
            if (!in_array($article['slug'],['doi-tra','hoan-tien','huy-sua-don','hoan-voucher-xu','thuong-danh-gia','van-chuyen','theo-doi-don','hang-loi','dat-hang','thanh-toan','dung-voucher','danh-gia'],true)) continue;
            $answers[]=$article['answer'];
            $sources[]=['title'=>$article['title'],'url'=>$entry['url'],'version'=>$knowledge->data()['version']];
            if (count($answers)===2) break;
        }
        if (!$answers) return $this->response('Chưa có thông tin chính sách được xác nhận cho câu hỏi này. Vui lòng liên hệ nhân viên.','lien-he',$knowledge,$baseUrl);
        return ['ok'=>true,'answer'=>implode("\n\n",$answers),'products'=>[],'conflicts'=>[],
            'intent_mode'=>'STORE_SUPPORT','pipeline_mode'=>'verified_store_content','support_topic'=>$ranked[0]['article']['slug'],
            'sources'=>$sources,'suggested_questions'=>$knowledge->suggestedQuestions($ranked,$message)];
    }

    private function response(string $answer,string $slug,SupportKnowledge $knowledge,string $baseUrl): array
    {
        return ['ok'=>true,'answer'=>$answer,'products'=>[],'conflicts'=>[],'intent_mode'=>'STORE_SUPPORT',
            'pipeline_mode'=>'verified_store_content','support_topic'=>$slug,'sources'=>[
                ['title'=>$knowledge->article($slug)['title'] ?? 'Trung tâm trợ giúp','url'=>$baseUrl.'/index.php?r=tro_giup&bai='.$slug,'version'=>$knowledge->data()['version']]]];
    }
}
