<?php

final class SurveyService
{
    public const SCALE = [
        1 => 'Hoàn toàn không đồng ý',
        2 => 'Không đồng ý',
        3 => 'Trung lập',
        4 => 'Đồng ý',
        5 => 'Hoàn toàn đồng ý',
    ];

    private const INTERACTION_TTL_SECONDS = 86400;
    public const NOT_APPLICABLE = 'not_applicable';

    public static function templates(): array
    {
        return [
            'recommendation-v4' => [
                'id' => 'recommendation-v4',
                'version' => 4,
                'feature' => 'recommendation',
                'feature_label' => 'Gợi ý sản phẩm',
                'roles' => ['khach_hang'],
                'questions' => [
                    ['id' => 'REC4_01', 'criterion' => 'routine_skin_fit', 'criterion_label' => 'Routine phù hợp với da', 'text' => 'Routine được đề xuất phù hợp với tình trạng da của tôi.'],
                    ['id' => 'REC4_02', 'criterion' => 'product_need_fit', 'criterion_label' => 'Sản phẩm đáp ứng nhu cầu', 'text' => 'Các sản phẩm được đề xuất đáp ứng mục tiêu chăm sóc da ban đầu của tôi.'],
                    ['id' => 'REC4_03', 'criterion' => 'budget_fit', 'criterion_label' => 'Phù hợp ngân sách', 'text' => 'Các sản phẩm được đề xuất phù hợp với ngân sách của tôi.', 'allow_na' => true],
                    ['id' => 'REC4_04', 'criterion' => 'routine_step_clarity', 'criterion_label' => 'Xác định các bước chăm sóc da', 'text' => 'Sau khi xem routine được đề xuất, tôi biết nên thực hiện những bước chăm sóc da nào.'],
                    ['id' => 'REC4_05', 'criterion' => 'overall_satisfaction', 'criterion_label' => 'Hài lòng sau khi nhận gợi ý', 'text' => 'Nhìn chung, tôi hài lòng với trải nghiệm nhận gợi ý routine trên SkinSyntaxVN.'],
                ],
            ],
            'syna-chat-v4' => [
                'id' => 'syna-chat-v4',
                'version' => 4,
                'feature' => 'syna_chat',
                'feature_label' => 'Tư vấn SYNA',
                'roles' => ['khach_hang'],
                'questions' => [
                    ['id' => 'SYNA4_01', 'criterion' => 'need_understanding', 'criterion_label' => 'Hiểu đúng câu hỏi', 'text' => 'Câu trả lời của SYNA đúng với vấn đề chăm sóc da tôi hỏi.'],
                    ['id' => 'SYNA4_02', 'criterion' => 'information_clarity', 'criterion_label' => 'Dễ hiểu', 'text' => 'Tôi hiểu được nội dung SYNA giải thích.'],
                    ['id' => 'SYNA4_03', 'criterion' => 'advice_fit', 'criterion_label' => 'Tư vấn phù hợp', 'text' => 'Lời khuyên của SYNA phù hợp với tình trạng da của tôi.'],
                    ['id' => 'SYNA4_04', 'criterion' => 'next_step', 'criterion_label' => 'Biết bước tiếp theo', 'text' => 'Sau khi đọc tư vấn, tôi biết mình nên làm gì tiếp theo để chăm sóc da.', 'allow_na' => true],
                    ['id' => 'SYNA4_05', 'criterion' => 'overall_satisfaction', 'criterion_label' => 'Hài lòng với tư vấn', 'text' => 'Nhìn chung, tôi hài lòng với trải nghiệm tư vấn của SYNA.'],
                ],
            ],
            'customer-account-v4' => [
                'id' => 'customer-account-v4',
                'version' => 4,
                'feature' => 'customer_account',
                'feature_label' => 'Tài khoản khách hàng',
                'roles' => ['khach_hang'],
                'questions' => [
                    ['id' => 'ACC4_01', 'criterion' => 'account_task_completion', 'criterion_label' => 'Hoàn thành việc cần làm', 'text' => 'Tôi làm được việc mình cần trong khu vực Tài khoản.'],
                    ['id' => 'ACC4_02', 'criterion' => 'profile_update', 'criterion_label' => 'Cập nhật hồ sơ', 'text' => 'Tôi có thể cập nhật thông tin hồ sơ của mình.', 'allow_na' => true],
                    ['id' => 'ACC4_03', 'criterion' => 'order_tracking', 'criterion_label' => 'Nhận biết tình trạng đơn', 'text' => 'Tôi biết đơn hàng của mình đang ở trạng thái nào.', 'allow_na' => true],
                    ['id' => 'ACC4_04', 'criterion' => 'shipping_address', 'criterion_label' => 'Quản lý địa chỉ giao hàng', 'text' => 'Tôi có thể chỉnh sửa địa chỉ giao hàng khi cần.', 'allow_na' => true],
                    ['id' => 'ACC4_05', 'criterion' => 'overall_satisfaction', 'criterion_label' => 'Hài lòng với khu vực Tài khoản', 'text' => 'Nhìn chung, tôi hài lòng với trải nghiệm sử dụng khu vực Tài khoản.'],
                ],
            ],
            'staff-workspace-v4' => [
                'id' => 'staff-workspace-v4',
                'version' => 4,
                'feature' => 'staff_workspace',
                'feature_label' => 'Công cụ nhân viên',
                'roles' => ['nhanvien'],
                'questions' => [
                    ['id' => 'STF4_01', 'criterion' => 'find_order', 'criterion_label' => 'Tìm đúng đơn', 'text' => 'Tôi tìm được đơn hàng được giao xử lý.'],
                    ['id' => 'STF4_02', 'criterion' => 'order_information', 'criterion_label' => 'Đủ thông tin xử lý', 'text' => 'Thông tin hiển thị trên đơn hàng đủ để tôi xử lý đơn.'],
                    ['id' => 'STF4_03', 'criterion' => 'order_status_update', 'criterion_label' => 'Cập nhật trạng thái đơn', 'text' => 'Tôi cập nhật được trạng thái đơn hàng theo tiến độ xử lý.', 'allow_na' => true],
                    ['id' => 'STF4_04', 'criterion' => 'verify_order_state', 'criterion_label' => 'Kiểm tra trạng thái đã lưu', 'text' => 'Tôi kiểm tra được trạng thái của đơn hàng sau khi cập nhật.', 'allow_na' => true],
                    ['id' => 'STF4_05', 'criterion' => 'overall_satisfaction', 'criterion_label' => 'Hài lòng với luồng xử lý đơn', 'text' => 'Nhìn chung, tôi hài lòng với trải nghiệm xử lý đơn hàng trên SkinSyntaxVN.'],
                ],
            ],
            'admin-workspace-v4' => [
                'id' => 'admin-workspace-v4',
                'version' => 4,
                'feature' => 'admin_workspace',
                'feature_label' => 'Không gian quản trị',
                'roles' => ['admin'],
                'questions' => [
                    ['id' => 'ADM4_01', 'criterion' => 'sales_lookup', 'criterion_label' => 'Tra cứu doanh thu', 'text' => 'Tôi tìm được số liệu doanh thu cho khoảng thời gian cần xem.'],
                    ['id' => 'ADM4_02', 'criterion' => 'revenue_clarity', 'criterion_label' => 'Đọc số liệu doanh thu', 'text' => 'Tôi hiểu số liệu doanh thu hiển thị đang tính cho khoảng thời gian nào.'],
                    ['id' => 'ADM4_03', 'criterion' => 'low_stock_visibility', 'criterion_label' => 'Nhận biết tồn kho thấp', 'text' => 'Tôi xác định được sản phẩm nào sắp hết hàng từ trang tổng quan.', 'allow_na' => true],
                    ['id' => 'ADM4_04', 'criterion' => 'top_products', 'criterion_label' => 'Nhận biết sản phẩm bán chạy', 'text' => 'Tôi xác định được sản phẩm nào bán chạy trong khoảng thời gian cần xem.', 'allow_na' => true],
                    ['id' => 'ADM4_05', 'criterion' => 'overall_satisfaction', 'criterion_label' => 'Hài lòng với trang quản trị', 'text' => 'Nhìn chung, tôi hài lòng với trải nghiệm theo dõi vận hành trên trang quản trị.'],
                ],
            ],
            'customer-account-v3' => [
                'id' => 'customer-account-v3',
                'version' => 3,
                'feature' => 'customer_account',
                'feature_label' => 'Tài khoản khách hàng',
                'roles' => ['khach_hang'],
                'questions' => [
                    ['id' => 'ACC01', 'criterion' => 'account_update', 'criterion_label' => 'Cập nhật thông tin tài khoản', 'text' => 'Tôi có thể dễ dàng tìm và cập nhật thông tin tài khoản khi cần.', 'allow_na' => true],
                    ['id' => 'ACC02', 'criterion' => 'profile_address_management', 'criterion_label' => 'Quản lý hồ sơ và địa chỉ', 'text' => 'Khu vực tài khoản giúp tôi quản lý thông tin hồ sơ và địa chỉ giao hàng thuận tiện.', 'allow_na' => true],
                    ['id' => 'ACC03', 'criterion' => 'order_tracking', 'criterion_label' => 'Theo dõi đơn hàng', 'text' => 'Tôi có thể theo dõi lịch sử và tình trạng đơn hàng để nắm được quá trình mua sắm.', 'allow_na' => true],
                    ['id' => 'ACC04', 'criterion' => 'shopping_benefits', 'criterion_label' => 'Sử dụng quyền lợi mua sắm', 'text' => 'Tôi dễ dàng kiểm tra và sử dụng các quyền lợi mua sắm như voucher, ví thưởng.', 'allow_na' => true],
                    ['id' => 'ACC05', 'criterion' => 'shopping_continuity', 'criterion_label' => 'Tiếp tục hoạt động mua sắm', 'text' => 'Khu vực tài khoản giúp tôi quản lý các hoạt động mua sắm và tiếp tục quá trình mua hàng thuận tiện hơn.'],
                ],
            ],
            'syna-chat-v3' => [
                'id' => 'syna-chat-v3',
                'version' => 3,
                'feature' => 'syna_chat',
                'feature_label' => 'Tư vấn SYNA',
                'roles' => ['khach_hang'],
                'questions' => [
                    ['id' => 'SYNA01', 'criterion' => 'need_understanding', 'criterion_label' => 'Hiểu nhu cầu tư vấn', 'text' => 'SYNA hiểu đúng vấn đề về da và nhu cầu chăm sóc da mà tôi trình bày.'],
                    ['id' => 'SYNA02', 'criterion' => 'skin_issue_clarity', 'criterion_label' => 'Hiểu vấn đề về da', 'text' => 'Thông tin tư vấn của SYNA giúp tôi hiểu rõ hơn về vấn đề da mình đang quan tâm.'],
                    ['id' => 'SYNA03', 'criterion' => 'advice_fit', 'criterion_label' => 'Mức độ phù hợp của tư vấn', 'text' => 'Những lời khuyên và giải pháp SYNA đưa ra phù hợp với tình trạng da và nhu cầu của tôi.'],
                    ['id' => 'SYNA04', 'criterion' => 'next_step_clarity', 'criterion_label' => 'Xác định bước tiếp theo', 'text' => 'Sau khi được tư vấn, tôi biết nên lựa chọn sản phẩm hoặc thực hiện bước chăm sóc da nào tiếp theo.', 'allow_na' => true],
                    ['id' => 'SYNA05', 'criterion' => 'need_resolution', 'criterion_label' => 'Giải quyết nhu cầu ban đầu', 'text' => 'Cuộc trò chuyện với SYNA giúp tôi giải quyết được nhu cầu tư vấn chăm sóc da ban đầu.'],
                ],
            ],
            'recommendation-v3' => [
                'id' => 'recommendation-v3',
                'version' => 3,
                'feature' => 'recommendation',
                'feature_label' => 'Gợi ý sản phẩm',
                'roles' => ['khach_hang'],
                'questions' => [
                    ['id' => 'REC01', 'criterion' => 'routine_skin_fit', 'criterion_label' => 'Routine phù hợp với da', 'text' => 'Routine được đề xuất phù hợp với tình trạng da và vấn đề da tôi đang gặp phải.'],
                    ['id' => 'REC02', 'criterion' => 'product_need_fit', 'criterion_label' => 'Sản phẩm đáp ứng nhu cầu', 'text' => 'Các sản phẩm được gợi ý đáp ứng nhu cầu chăm sóc da của tôi.'],
                    ['id' => 'REC03', 'criterion' => 'budget_fit', 'criterion_label' => 'Phù hợp ngân sách và điều kiện', 'text' => 'Các sản phẩm được đề xuất phù hợp với ngân sách và điều kiện lựa chọn của tôi.', 'allow_na' => true],
                    ['id' => 'REC04', 'criterion' => 'recommendation_explanation', 'criterion_label' => 'Hiểu lý do gợi ý', 'text' => 'Phần giải thích giúp tôi hiểu vì sao những sản phẩm này phù hợp với nhu cầu của mình.', 'allow_na' => true],
                    ['id' => 'REC05', 'criterion' => 'routine_step_clarity', 'criterion_label' => 'Xác định các bước chăm sóc da', 'text' => 'Routine được đề xuất giúp tôi xác định được các bước chăm sóc da cần thực hiện.'],
                ],
            ],
            'recommendation-v2' => [
                'id' => 'recommendation-v2',
                'version' => 2,
                'feature' => 'recommendation',
                'feature_label' => 'Gợi ý sản phẩm',
                'roles' => ['khach_hang'],
                'questions' => [
                    ['id' => 'REC_EASE', 'criterion' => 'ease_of_use', 'criterion_label' => 'Tính dễ sử dụng', 'text' => 'Tôi dễ dàng thực hiện các bước để nhận gợi ý sản phẩm.'],
                    ['id' => 'REC_RELEVANCE', 'criterion' => 'relevance', 'criterion_label' => 'Mức độ phù hợp', 'text' => 'Các sản phẩm được gợi ý phù hợp với nhu cầu chăm sóc da của tôi.'],
                    ['id' => 'REC_EXPLANATION', 'criterion' => 'information_quality', 'criterion_label' => 'Chất lượng giải thích', 'text' => 'Phần giải thích giúp tôi hiểu vì sao sản phẩm được gợi ý.'],
                    ['id' => 'REC_SPEED', 'criterion' => 'response_time', 'criterion_label' => 'Thời gian phản hồi', 'text' => 'Kết quả gợi ý được hiển thị trong thời gian hợp lý.'],
                    ['id' => 'REC_SATISFACTION', 'criterion' => 'overall_satisfaction', 'criterion_label' => 'Hài lòng tổng thể', 'text' => 'Nhìn chung, tôi hài lòng với trải nghiệm gợi ý sản phẩm.'],
                ],
            ],
            'syna-chat-v2' => [
                'id' => 'syna-chat-v2',
                'version' => 2,
                'feature' => 'syna_chat',
                'feature_label' => 'Tư vấn SYNA',
                'roles' => ['khach_hang'],
                'questions' => [
                    ['id' => 'SYNA_EASE', 'criterion' => 'ease_of_use', 'criterion_label' => 'Tính dễ sử dụng', 'text' => 'Tôi dễ dàng gửi câu hỏi cho SYNA.'],
                    ['id' => 'SYNA_USEFUL', 'criterion' => 'usefulness', 'criterion_label' => 'Mức độ hữu ích', 'text' => 'Câu trả lời của SYNA hữu ích với tôi.'],
                    ['id' => 'SYNA_RELEVANCE', 'criterion' => 'relevance', 'criterion_label' => 'Mức độ phù hợp', 'text' => 'Câu trả lời của SYNA phù hợp với nhu cầu tư vấn của tôi.'],
                    ['id' => 'SYNA_SPEED', 'criterion' => 'response_time', 'criterion_label' => 'Thời gian phản hồi', 'text' => 'SYNA phản hồi trong thời gian hợp lý.'],
                    ['id' => 'SYNA_SATISFACTION', 'criterion' => 'overall_satisfaction', 'criterion_label' => 'Hài lòng tổng thể', 'text' => 'Nhìn chung, tôi hài lòng với trải nghiệm tư vấn của SYNA.'],
                ],
            ],
            'customer-account-v2' => [
                'id' => 'customer-account-v2',
                'version' => 2,
                'feature' => 'customer_account',
                'feature_label' => 'Tài khoản khách hàng',
                'roles' => ['khach_hang'],
                'questions' => [
                    ['id' => 'CUS_EASE', 'criterion' => 'ease_of_use', 'criterion_label' => 'Tính dễ sử dụng', 'text' => 'Tôi dễ dàng tìm thấy thông tin cần thiết trong khu vực tài khoản.'],
                    ['id' => 'CUS_INFO', 'criterion' => 'information_quality', 'criterion_label' => 'Chất lượng thông tin', 'text' => 'Thông tin đơn hàng, hồ sơ và quyền lợi được trình bày rõ ràng.'],
                    ['id' => 'CUS_USEFUL', 'criterion' => 'usefulness', 'criterion_label' => 'Mức độ hữu ích', 'text' => 'Khu vực tài khoản hỗ trợ tốt việc quản lý hoạt động mua sắm của tôi.'],
                    ['id' => 'CUS_SATISFACTION', 'criterion' => 'overall_satisfaction', 'criterion_label' => 'Hài lòng tổng thể', 'text' => 'Nhìn chung, tôi hài lòng với khu vực tài khoản.'],
                    ['id' => 'CUS_CONTINUE', 'criterion' => 'continued_use', 'criterion_label' => 'Ý định tiếp tục sử dụng', 'text' => 'Tôi có ý định tiếp tục sử dụng khu vực tài khoản khi mua sắm trên SkinSyntaxVN.'],
                ],
            ],
            'staff-workspace-v2' => [
                'id' => 'staff-workspace-v2',
                'version' => 2,
                'feature' => 'staff_workspace',
                'feature_label' => 'Công cụ nhân viên',
                'roles' => ['nhanvien'],
                'questions' => [
                    ['id' => 'STF_EASE', 'criterion' => 'ease_of_use', 'criterion_label' => 'Tính dễ sử dụng', 'text' => 'Tôi dễ dàng thực hiện các tác vụ được giao trên khu vực làm việc.'],
                    ['id' => 'STF_INFO', 'criterion' => 'information_quality', 'criterion_label' => 'Chất lượng thông tin', 'text' => 'Thông tin cần xử lý được trình bày rõ ràng.'],
                    ['id' => 'STF_EFFICIENCY', 'criterion' => 'workflow_efficiency', 'criterion_label' => 'Hiệu quả nghiệp vụ', 'text' => 'Công cụ giúp tôi hoàn thành công việc hiệu quả hơn.'],
                    ['id' => 'STF_SPEED', 'criterion' => 'response_time', 'criterion_label' => 'Thời gian phản hồi', 'text' => 'Các thao tác nghiệp vụ phản hồi trong thời gian hợp lý.'],
                    ['id' => 'STF_SATISFACTION', 'criterion' => 'overall_satisfaction', 'criterion_label' => 'Hài lòng tổng thể', 'text' => 'Nhìn chung, tôi hài lòng với công cụ làm việc dành cho nhân viên.'],
                ],
            ],
            'admin-workspace-v2' => [
                'id' => 'admin-workspace-v2',
                'version' => 2,
                'feature' => 'admin_workspace',
                'feature_label' => 'Không gian quản trị',
                'roles' => ['admin'],
                'questions' => [
                    ['id' => 'ADM_EASE', 'criterion' => 'ease_of_use', 'criterion_label' => 'Tính dễ sử dụng', 'text' => 'Tôi dễ dàng tìm và sử dụng các chức năng quản trị cần thiết.'],
                    ['id' => 'ADM_INFO', 'criterion' => 'information_quality', 'criterion_label' => 'Chất lượng thông tin', 'text' => 'Thông tin vận hành trên trang quản trị được trình bày rõ ràng.'],
                    ['id' => 'ADM_USEFUL', 'criterion' => 'usefulness', 'criterion_label' => 'Mức độ hữu ích', 'text' => 'Các công cụ quản trị đáp ứng nhu cầu theo dõi và điều hành hệ thống.'],
                    ['id' => 'ADM_EFFICIENCY', 'criterion' => 'workflow_efficiency', 'criterion_label' => 'Hiệu quả nghiệp vụ', 'text' => 'Trang quản trị giúp tôi hoàn thành tác vụ vận hành hiệu quả hơn.'],
                    ['id' => 'ADM_SATISFACTION', 'criterion' => 'overall_satisfaction', 'criterion_label' => 'Hài lòng tổng thể', 'text' => 'Nhìn chung, tôi hài lòng với trải nghiệm quản trị SkinSyntaxVN.'],
                ],
            ],
        ];
    }

    public static function templateFor(string $feature, string $role, ?int $version = null): ?array
    {
        $latest = null;
        foreach (self::templates() as $template) {
            if ($template['feature'] !== $feature || !in_array($role, $template['roles'], true)) {
                continue;
            }
            if ($version !== null && (int)$template['version'] !== $version) {
                continue;
            }
            if ($latest === null || $template['version'] > $latest['version']) {
                $latest = $template;
            }
        }
        return $latest;
    }

    public static function accountId(array $user): string
    {
        return trim((string)($user['ma_nv'] ?? $user['id'] ?? ''));
    }

    public static function issueInteraction(array &$session, array $template, string $role, string $accountId, ?int $now = null): string
    {
        $now ??= time();
        $items = is_array($session['survey_interactions'] ?? null) ? $session['survey_interactions'] : [];
        foreach ($items as $id => $entry) {
            if (!is_array($entry) || $now - (int)($entry['issued_at'] ?? 0) > self::INTERACTION_TTL_SECONDS) {
                unset($items[$id]);
            }
        }
        $items = array_slice($items, -63, null, true);
        $interactionId = bin2hex(random_bytes(16));
        $items[$interactionId] = [
            'template_id' => $template['id'],
            'template_version' => (int)$template['version'],
            'feature' => $template['feature'],
            'role' => $role,
            'account_id' => $accountId,
            'issued_at' => $now,
        ];
        $session['survey_interactions'] = $items;
        return $interactionId;
    }

    public static function resolveInteraction(array $session, string $interactionId, string $role, string $accountId, ?int $now = null): array
    {
        $now ??= time();
        if (!preg_match('/^[a-f0-9]{32}$/D', $interactionId)) {
            throw new InvalidArgumentException('Lượt khảo sát không hợp lệ. Hãy tải lại trang.');
        }
        $entry = $session['survey_interactions'][$interactionId] ?? null;
        if (!is_array($entry) || ($entry['role'] ?? '') !== $role ||
            $accountId === '' || ($entry['account_id'] ?? '') !== $accountId ||
            $now - (int)($entry['issued_at'] ?? 0) > self::INTERACTION_TTL_SECONDS) {
            throw new InvalidArgumentException('Lượt khảo sát đã hết hạn. Hãy tải lại trang để tiếp tục.');
        }
        $template = self::templateFor((string)($entry['feature'] ?? ''), $role, (int)($entry['template_version'] ?? 0));
        if ($template === null || $template['id'] !== ($entry['template_id'] ?? '')) {
            throw new InvalidArgumentException('Phiên bản khảo sát không được hỗ trợ.');
        }
        return ['interaction' => $entry, 'template' => $template];
    }

    public static function validateAnswers(array $template, $rawAnswers): array
    {
        if (!is_array($rawAnswers)) {
            throw new InvalidArgumentException('Vui lòng trả lời đầy đủ các câu hỏi.');
        }
        $questionMap = [];
        foreach ($template['questions'] as $question) {
            $questionMap[$question['id']] = $question;
        }
        if (count($rawAnswers) !== count($questionMap) || array_diff(array_keys($rawAnswers), array_keys($questionMap))) {
            throw new InvalidArgumentException('Danh sách câu hỏi không khớp với phiên bản khảo sát.');
        }
        $answers = [];
        foreach ($questionMap as $questionId => $question) {
            $rawRating = $rawAnswers[$questionId] ?? null;
            $notApplicable = $rawRating === self::NOT_APPLICABLE && !empty($question['allow_na']);
            if (!$notApplicable && ((!is_string($rawRating) && !is_int($rawRating)) || !preg_match('/^[1-5]$/D', (string)$rawRating))) {
                throw new InvalidArgumentException('Vui lòng chọn một mức từ 1 đến 5 cho mỗi câu hỏi.');
            }
            $answer = [
                'question_id' => $questionId,
                'criterion' => $question['criterion'],
                'criterion_label' => $question['criterion_label'],
                'question_text' => $question['text'],
                'rating' => $notApplicable ? null : (int)$rawRating,
            ];
            if ($notApplicable) $answer['status'] = self::NOT_APPLICABLE;
            $answers[] = $answer;
        }
        return $answers;
    }

    public static function participantHash(string $role, string $accountId, string $secret): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            throw new RuntimeException('SURVEY_PARTICIPANT_SECRET chưa được cấu hình.');
        }
        return hash_hmac('sha256', $role . ':' . $accountId, $secret);
    }

    public static function buildResponseDocument(
        array $template,
        string $role,
        string $participant,
        string $interactionId,
        array $answers,
        string $comment,
        $submittedAt = null
    ): array {
        if (mb_strlen($comment) > 1000) {
            throw new InvalidArgumentException('Góp ý không được dài quá 1.000 ký tự.');
        }
        $responseId = hash('sha256', implode(':', [
            $participant,
            $interactionId,
            $template['id'],
            (string)$template['version'],
        ]));
        return [
            '_id' => $responseId,
            'schema_version' => 2,
            'template_id' => $template['id'],
            'template_version' => (int)$template['version'],
            'feature' => $template['feature'],
            'role' => $role,
            'participant' => $participant,
            'interaction_id' => $interactionId,
            'answers' => $answers,
            'comment' => $comment,
            'submitted_at' => $submittedAt ?? new \MongoDB\BSON\UTCDateTime(),
        ];
    }

    /** Input is sorted newest first. Keep the earliest valid response per participant and template. */
    public static function firstResponsesForReport(array $newestFirst): array
    {
        $seen = [];
        $selected = [];
        for ($i = count($newestFirst) - 1; $i >= 0; $i--) {
            $raw = $newestFirst[$i];
            $document = self::normalizeDocument(self::arrayValue($raw));
            if ($document === null || $document['template_version'] !== 4 || $document['participant'] === '') continue;
            $key = $document['role'] . '|' . $document['template_id'] . '|' . $document['participant'];
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $selected[] = $raw;
        }
        return array_reverse($selected);
    }

    public static function summarize(iterable $documents): array
    {
        $participants = [];
        $criteria = [];
        $groups = ['feature' => [], 'role' => [], 'version' => []];
        $comments = [];
        $surveys = 0;
        $answerCount = 0;
        $notApplicableCount = 0;
        $legacySurveys = 0;

        foreach ($documents as $rawDocument) {
            $document = self::normalizeDocument(self::arrayValue($rawDocument));
            if ($document === null) {
                continue;
            }
            $surveys++;
            if ($document['legacy']) {
                $legacySurveys++;
            }
            $participant = (string)$document['participant'];
            if ($participant !== '') {
                $participants[$participant] = true;
            }
            $groupKeys = [
                'feature' => $document['feature'],
                'role' => $document['role'],
                'version' => 'v' . $document['template_version'],
            ];
            foreach ($groupKeys as $dimension => $key) {
                self::addGroupSurvey($groups[$dimension], $key, $participant);
            }
            foreach ($document['answers'] as $answer) {
                $rating = $answer['rating'];
                $criterionKey = implode('|', [
                    $document['template_id'],
                    (string)$document['template_version'],
                    $document['role'],
                    $answer['question_id'],
                ]);
                if (!isset($criteria[$criterionKey])) {
                    $criteria[$criterionKey] = [
                        'template_id' => $document['template_id'],
                        'version' => $document['template_version'],
                        'feature' => $document['feature'],
                        'role' => $document['role'],
                        'question_id' => $answer['question_id'],
                        'criterion' => $answer['criterion'],
                        'criterion_label' => $answer['criterion_label'],
                        'question_text' => $answer['question_text'],
                        'count' => 0,
                        'not_applicable_count' => 0,
                        'sum' => 0,
                        'satisfied' => 0,
                        'distribution' => array_fill_keys(range(1, 5), 0),
                    ];
                }
                $counter = $rating === null ? 'not_applicable_count' : 'answers';
                foreach ($groupKeys as $dimension => $key) {
                    $groups[$dimension][$key !== '' ? $key : 'unknown'][$counter]++;
                }
                if ($rating === null) {
                    $notApplicableCount++;
                    $criteria[$criterionKey]['not_applicable_count']++;
                    continue;
                }
                $answerCount++;
                $criteria[$criterionKey]['count']++;
                $criteria[$criterionKey]['sum'] += $rating;
                $criteria[$criterionKey]['distribution'][$rating]++;
                if ($rating >= 4) {
                    $criteria[$criterionKey]['satisfied']++;
                }
            }
            $comment = trim((string)$document['comment']);
            if ($comment !== '') {
                $comments[] = [
                    'feature' => $document['feature'],
                    'role' => $document['role'],
                    'template_id' => $document['template_id'],
                    'version' => $document['template_version'],
                    'participant_code' => substr($participant, 0, 12),
                    'comment' => $comment,
                    'submitted_at' => self::dateText($document['submitted_at']),
                ];
            }
        }

        foreach ($criteria as &$criterion) {
            $criterion['average'] = $criterion['count'] > 0 ? round($criterion['sum'] / $criterion['count'], 2) : null;
            $criterion['median'] = self::median($criterion['distribution']);
            $criterion['positive_count'] = $criterion['satisfied'];
            $criterion['satisfaction_rate'] = $criterion['count'] > 0 ? round(100 * $criterion['satisfied'] / $criterion['count'], 1) : null;
            unset($criterion['sum'], $criterion['satisfied']);
        }
        unset($criterion);
        foreach ($groups as &$dimensionGroups) {
            foreach ($dimensionGroups as &$group) {
                $group['participants'] = count($group['_participants']);
                unset($group['_participants']);
            }
            unset($group);
            ksort($dimensionGroups);
        }
        unset($dimensionGroups);
        usort($comments, static fn(array $a, array $b): int => strcmp($b['submitted_at'], $a['submitted_at']));
        usort($criteria, static fn(array $a, array $b): int => [$a['feature'], $a['version'], $a['question_id']] <=> [$b['feature'], $b['version'], $b['question_id']]);

        $singleCriterion = count($criteria) === 1 ? $criteria[0] : [];
        return [
            'participants' => count($participants),
            'surveys' => $surveys,
            'answers' => $answerCount,
            'not_applicable_count' => $notApplicableCount,
            'average' => $singleCriterion['average'] ?? null,
            'positive_count' => $singleCriterion['positive_count'] ?? null,
            'satisfaction_rate' => $singleCriterion['satisfaction_rate'] ?? null,
            'distribution' => $singleCriterion['distribution'] ?? null,
            'criteria' => array_values($criteria),
            'groups' => $groups,
            'comments' => $comments,
            'legacy_surveys' => $legacySurveys,
        ];
    }

    private static function median(array $distribution): ?float
    {
        $n = array_sum($distribution);
        if ($n === 0) return null;
        $remaining = [intdiv($n + 1, 2), intdiv($n, 2) + 1];
        $middle = 0;
        foreach ($distribution as $score => $count) {
            foreach ($remaining as $index => $position) {
                if ($position <= $count) {
                    $middle += $score;
                    unset($remaining[$index]);
                } else {
                    $remaining[$index] -= $count;
                }
            }
        }
        return $middle / 2;
    }

    public static function exportRows(iterable $documents): array
    {
        $rows = [];
        foreach ($documents as $rawDocument) {
            $document = self::normalizeDocument(self::arrayValue($rawDocument));
            if ($document === null) {
                continue;
            }
            foreach ($document['answers'] as $answer) {
                $rows[] = [
                    'participant_code' => substr((string)$document['participant'], 0, 12),
                    'feature' => $document['feature'],
                    'role' => $document['role'],
                    'template_id' => $document['template_id'],
                    'template_version' => $document['template_version'],
                    'question_id' => $answer['question_id'],
                    'criterion' => $answer['criterion'],
                    'question_text' => $answer['question_text'],
                    'rating' => $answer['rating'],
                    'submitted_at' => self::dateText($document['submitted_at']),
                    'legacy' => $document['legacy'] ? 1 : 0,
                    'answer_status' => $answer['rating'] === null ? self::NOT_APPLICABLE : 'rated',
                ];
            }
        }
        return $rows;
    }

    private static function normalizeDocument(array $document): ?array
    {
        $ratingAnswers = [];
        $answers = self::arrayValue($document['answers'] ?? []);
        $isV2 = ($document['schema_version'] ?? null) === 2;
        $template = $isV2 ? (self::templates()[(string)($document['template_id'] ?? '')] ?? null) : null;
        $questionMap = array_column($template['questions'] ?? [], null, 'id');
        $questionIds = [];
        if ($answers !== []) {
            foreach ($answers as $rawAnswer) {
                $answer = self::arrayValue($rawAnswer);
                $rating = $answer['rating'] ?? null;
                $questionId = trim((string)($answer['question_id'] ?? ''));
                $status = $answer['status'] ?? null;
                $notApplicable = $status === self::NOT_APPLICABLE && array_key_exists('rating', $answer)
                    && $rating === null && !empty($questionMap[$questionId]['allow_na']);
                $rated = $status === null && is_int($rating) && $rating >= 1 && $rating <= 5;
                if ((!$rated && !$notApplicable) || $questionId === '' || isset($questionIds[$questionId])) {
                    if ($isV2) return null;
                    continue;
                }
                $questionIds[$questionId] = true;
                $ratingAnswers[] = [
                    'question_id' => $questionId,
                    'criterion' => (string)($answer['criterion'] ?? 'unknown'),
                    'criterion_label' => (string)($answer['criterion_label'] ?? $questionId),
                    'question_text' => (string)($answer['question_text'] ?? $questionId),
                    'rating' => $rating,
                ];
            }
        }
        if ($isV2) {
            if ($template === null || $template['version'] !== ($document['template_version'] ?? null) ||
                $template['feature'] !== ($document['feature'] ?? null) ||
                !in_array($document['role'] ?? null, $template['roles'], true) ||
                count($ratingAnswers) !== count($template['questions']) ||
                array_diff(array_column($template['questions'], 'id'), array_keys($questionIds))) {
                return null;
            }
        }
        $legacy = false;
        if ($ratingAnswers === []) {
            $rating = (int)($document['rating'] ?? 0);
            if ($rating < 1 || $rating > 5) {
                return null;
            }
            $legacy = true;
            $ratingAnswers[] = [
                'question_id' => 'LEGACY_OVERALL',
                'criterion' => 'legacy_overall',
                'criterion_label' => 'Câu hỏi tổng hợp cũ',
                'question_text' => 'Câu hỏi tổng hợp của module khảo sát phiên bản 1.',
                'rating' => $rating,
            ];
        }
        $version = (int)($document['template_version'] ?? $document['question_version'] ?? 1);
        $feature = (string)($document['feature'] ?? 'unknown');
        return [
            'template_id' => (string)($document['template_id'] ?? ('legacy-' . $feature)),
            'template_version' => max(1, $version),
            'feature' => $feature,
            'role' => (string)($document['role'] ?? 'unknown'),
            'participant' => (string)($document['participant'] ?? ''),
            'answers' => $ratingAnswers,
            'comment' => (string)($document['comment'] ?? ''),
            'submitted_at' => $document['submitted_at'] ?? null,
            'legacy' => $legacy,
        ];
    }

    private static function addGroupSurvey(array &$groups, string $key, string $participant): void
    {
        $key = $key !== '' ? $key : 'unknown';
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'surveys' => 0,
                'answers' => 0,
                'not_applicable_count' => 0,
                'distribution' => null,
                'satisfaction_rate' => null,
                '_participants' => [],
            ];
        }
        $groups[$key]['surveys']++;
        if ($participant !== '') {
            $groups[$key]['_participants'][$participant] = true;
        }
    }

    private static function arrayValue($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if ($value instanceof Traversable) {
            return iterator_to_array($value);
        }
        if (is_object($value)) {
            return get_object_vars($value);
        }
        return [];
    }

    private static function dateText($value): string
    {
        if ($value instanceof \MongoDB\BSON\UTCDateTime) {
            return $value->toDateTime()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s');
        }
        if ($value instanceof DateTimeInterface) {
            return $value->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s');
        }
        $text = trim((string)($value ?? ''));
        if ($text === '') {
            return '';
        }
        $timestamp = strtotime($text);
        return $timestamp === false ? $text : date('Y-m-d H:i:s', $timestamp);
    }
}
