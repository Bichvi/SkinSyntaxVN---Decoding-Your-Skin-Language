<?php
// backend/app/models/NguoiDung.php

class NguoiDung {
    private $db;

    public function __construct($db) {
        $this->db = $db;
        // MongoDB không cần CREATE TABLE (schema-less), nên hàm ensureAuthTables không cần chạy SQL nữa
    }

    public function timTheoEmail(string $email): ?array {
        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i'); // So sánh email không phân biệt hoa thường
        $user = $this->db->nguoidung->findOne(['email' => $regex]);
        return $user ? (array) $user : null;
    }

    public function timNhanVienTheoEmail(string $email): ?array {
        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');
        
        // MongoDB không có JOIN dễ dàng như SQL, ta tìm nhân viên trước
        $nhanVien = $this->db->nhan_vien->findOne(['email' => $regex]);
        
        if ($nhanVien) {
            $nhanVien = (array) $nhanVien;
            // Nếu có ma_vai_tro, tìm tên vai trò bên bảng vai_tro (giả lập LEFT JOIN)
            if (isset($nhanVien['ma_vai_tro'])) {
                $vaiTro = $this->db->vai_tro->findOne(['ma_vai_tro' => $nhanVien['ma_vai_tro']]);
                if ($vaiTro) {
                    $nhanVien['ten_vai_tro'] = $vaiTro['ten_vai_tro'];
                }
            }
            return $nhanVien;
        }
        return null;
    }

    public function taoMoi(string $hoTen, string $email, string $matKhauPlain, array $consents = []): bool {
        return $this->insertCustomerAccount($hoTen, $email, $matKhauPlain, $consents);
    }

    private function insertCustomerAccount(string $hoTen, string $email, ?string $password, array $consents, ?string $socialSignup = null): bool {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || $this->timTheoEmail($email) || $this->timNhanVienTheoEmail($email)) {
            return false;
        }
        $privacyConsent = !empty($consents['privacy_consent']);
        $termsAgree = !empty($consents['terms_agree']);
        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');

        // A profile without a login can still own orders and survey data.
        // Require an explicit recovery flow before attaching new credentials.
        if ($this->db->khach_hang->findOne(['email' => $regex])) {
            return false;
        }

        // The built-in unique _id handles simultaneous signups for the same
        // address. Existing account IDs and associated records stay intact.
        $id = new \MongoDB\BSON\ObjectId(substr(hash('sha256', "customer-email\0" . $email), 0, 24));
        try {
            $account = [
                '_id' => $id,
                'ho_ten' => $hoTen,
                'email' => $email,
                'mat_khau' => $password === null ? '' : password_hash($password, PASSWORD_BCRYPT),
                'terms_agree' => $termsAgree,
                'privacy_consent' => $privacyConsent,
                'recommendation_consent' => $privacyConsent,
                'created_at' => new \MongoDB\BSON\UTCDateTime()
            ];
            if ($socialSignup !== null) {
                $account['social_signup'] = $socialSignup;
            }
            $result = $this->db->nguoidung->insertOne($account);
        } catch (\MongoDB\Driver\Exception\BulkWriteException $error) {
            if ((int)$error->getCode() === 11000) return false;
            throw $error;
        }

        $ok = $result->getInsertedCount() > 0;
        if ($ok && $socialSignup === null) {
            $this->ensureKhachHang($hoTen, $email);
            $this->db->khach_hang->updateOne(
                ['email' => $regex],
                ['$set' => [
                    'terms_agree' => $termsAgree,
                    'privacy_consent' => $privacyConsent,
                    'recommendation_consent' => $privacyConsent,
                    'updated_at' => new \MongoDB\BSON\UTCDateTime(),
                ]]
            );
            if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
        }

        return $ok;
    }

    public function createSocialCustomer(string $provider, string $subject, string $email, string $name): ?array {
        $email = strtolower(trim($email));
        $signup = hash('sha256', $provider . ':' . $subject);
        $account = $this->timTheoEmail($email);
        if (!$account) {
            $this->insertCustomerAccount($name, $email, null, [], $signup);
            $account = $this->timTheoEmail($email);
        }

        // A retry may finish a partial signup only for the provider identity
        // that created this account. Existing customers must confirm ownership.
        if (!$account || ($account['social_signup'] ?? null) !== $signup
            || !$this->ensureSocialProfile($account)) return null;

        return $this->linkSocialCustomer($provider, $subject, $account['_id']) ? $account : null;
    }

    private function ensureSocialProfile(array $account): bool {
        $id = $account['_id'];
        $profiles = $this->db->khach_hang;
        $email = $account['email'];
        $emailMatch = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $existing = $profiles->findOne(['email' => $emailMatch]);
            if ($existing) return (string)$existing['_id'] === (string)$id;

            $last = $profiles->findOne([], ['sort' => ['ma_kh' => -1], 'projection' => ['ma_kh' => 1]]);
            $now = new \MongoDB\BSON\UTCDateTime();
            try {
                $result = $profiles->updateOne(['_id' => $id], ['$setOnInsert' => [
                    'ma_kh' => (int)($last['ma_kh'] ?? 0) + 1,
                    'email' => $email,
                    'ho_ten' => $account['ho_ten'],
                    'terms_agree' => false,
                    'privacy_consent' => false,
                    'recommendation_consent' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]], ['upsert' => true]);
                if (class_exists('TaiKhoan', false)) TaiKhoan::forgetRequestCache();
                return $result->getUpsertedCount() > 0 || $result->getMatchedCount() > 0;
            } catch (\MongoDB\Driver\Exception\BulkWriteException $error) {
                if ((int)$error->getCode() !== 11000) throw $error;
            }
        }
        return false;
    }

    public function findOrCreateCustomerAccount(string $hoTen, string $email): ?array {
        $account = $this->timTheoEmail($email);
        if (!$account) {
            $created = $this->taoMoi($hoTen, $email, bin2hex(random_bytes(16)));
            if (!$created) {
                return null;
            }
            $account = $this->timTheoEmail($email);
        }

        if ($account) {
            $this->ensureKhachHang($hoTen, $email);
        }

        return $account ?: null;
    }

    public function findSocialCustomer(string $provider, string $subject): ?array {
        $id = hash('sha256', $provider . ':' . $subject);
        $link = $this->db->customer_social_identities->findOne(['_id' => $id]);
        if (!$link || !isset($link['customer_id'])) return null;

        $account = $this->db->nguoidung->findOne(['_id' => $link['customer_id']]);
        return $account ? (array)$account : null;
    }

    public function linkSocialCustomer(string $provider, string $subject, mixed $customerId): bool {
        $id = hash('sha256', $provider . ':' . $subject);
        try {
            $this->db->customer_social_identities->updateOne(
                ['_id' => $id],
                ['$setOnInsert' => [
                    'provider' => $provider,
                    'customer_id' => $customerId,
                    'created_at' => new \MongoDB\BSON\UTCDateTime(),
                ]],
                ['upsert' => true]
            );
        } catch (\MongoDB\Driver\Exception\BulkWriteException $error) {
            if ((int)$error->getCode() !== 11000) throw $error;
        }
        $link = $this->db->customer_social_identities->findOne(['_id' => $id]);
        return isset($link['customer_id']) && (string)$link['customer_id'] === (string)$customerId;
    }

    /** @return array<string,bool> */
    public function socialProvidersForCustomer(mixed $customerId): array {
        $providers = ['google' => false, 'facebook' => false];
        if ($customerId === null || (string)$customerId === '') return $providers;

        foreach ($this->db->customer_social_identities->find(
            ['customer_id' => $customerId, 'provider' => ['$in' => array_keys($providers)]],
            ['projection' => ['provider' => 1]]
        ) as $identity) {
            $provider = strtolower(trim((string)($identity['provider'] ?? '')));
            if (array_key_exists($provider, $providers)) $providers[$provider] = true;
        }
        return $providers;
    }

    public function createPasswordResetToken(string $email, int $ttlMinutes = 30): ?string {
        $account = $this->timTheoEmail($email);
        if (!$account) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $expiresAt = new \MongoDB\BSON\UTCDateTime((time() + max(5, $ttlMinutes) * 60) * 1000);

        // Xóa token cũ
        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');
        $this->db->password_reset_tokens->deleteMany([
            '$or' => [
                ['email' => $regex],
                ['expires_at' => ['$lt' => new \MongoDB\BSON\UTCDateTime()]],
                ['used_at' => ['$ne' => null]]
            ]
        ]);

        // TỰ ĐỘNG TĂNG ID ĐỂ KHÔNG BỊ TRÙNG NULL NỮA
        $lastToken = $this->db->password_reset_tokens->findOne([], ['sort' => ['id' => -1]]);
        $newId = $lastToken && isset($lastToken['id']) ? (int)$lastToken['id'] + 1 : 1;

        $result = $this->db->password_reset_tokens->insertOne([
            'id' => $newId,
            'email' => $email,
            'token_hash' => $hash,
            'expires_at' => $expiresAt,
            'used_at' => null,
            'created_at' => new \MongoDB\BSON\UTCDateTime()
        ]);

        return $result->getInsertedCount() > 0 ? $token : null;
    }

    public function validatePasswordResetToken(string $token): ?array {
        $hash = hash('sha256', trim($token));
        
        $options = [
            'sort' => ['id' => -1], // Sort theo id
            'limit' => 1
        ];

        $filter = [
            'token_hash' => $hash,
            'used_at' => null,
            'expires_at' => ['$gte' => new \MongoDB\BSON\UTCDateTime()]
        ];

        $tokenDoc = $this->db->password_reset_tokens->findOne($filter, $options);
        return $tokenDoc ? (array) $tokenDoc : null;
    }

    public function consumePasswordResetToken(string $token): ?array {
        $row = $this->db->password_reset_tokens->findOneAndUpdate(
            [
                'token_hash' => hash('sha256', trim($token)),
                'used_at' => null,
                'expires_at' => ['$gte' => new \MongoDB\BSON\UTCDateTime()],
            ],
            ['$set' => ['used_at' => new \MongoDB\BSON\UTCDateTime()]]
        );
        return $row ? (array)$row : null;
    }

    public function capNhatMatKhauTheoEmail(string $email, string $matKhauMoi): array {
        $email = trim($email);
        if ($email === '') {
            return ['ok' => false, 'message' => 'Không xác định được tài khoản.'];
        }

        $hashMoi = password_hash($matKhauMoi, PASSWORD_BCRYPT);
        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');

        $result = $this->db->nguoidung->updateOne(
            ['email' => $regex],
            ['$set' => ['mat_khau' => $hashMoi]]
        );

        return $result->getModifiedCount() > 0
            ? ['ok' => true, 'message' => 'Đặt lại mật khẩu thành công.']
            : ['ok' => false, 'message' => 'Không thể cập nhật mật khẩu.'];
    }

    public function ensureKhachHang(string $hoTen, string $email): bool {
        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');
        $khachHang = $this->db->khach_hang->findOne(['email' => $regex]);

        if ($khachHang) {
            $updateData = ['updated_at' => new \MongoDB\BSON\UTCDateTime()];
            if (!empty($hoTen)) {
                $updateData['ho_ten'] = $hoTen;
            }
            $result = $this->db->khach_hang->updateOne(
                ['_id' => $khachHang['_id']],
                ['$set' => $updateData]
            );
            if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
            return $result->getMatchedCount() > 0;
        }

        // Auto-increment ma_kh (Mô phỏng MAX(ma_kh) + 1 của SQL)
        $lastKh = $this->db->khach_hang->findOne([], ['sort' => ['ma_kh' => -1]]);
        $newMaKh = $lastKh ? (int)$lastKh['ma_kh'] + 1 : 1;

        $result = $this->db->khach_hang->insertOne([
            'ma_kh' => $newMaKh,
            'ho_ten' => $hoTen,
            'email' => $email,
            'created_at' => new \MongoDB\BSON\UTCDateTime(),
            'updated_at' => new \MongoDB\BSON\UTCDateTime()
        ]);
        if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }

        return $result->getInsertedCount() > 0;
    }

    private function layHoacTaoMaLoaiDa(?string $tenLoaiDa): ?int {
        $ten = trim((string)($tenLoaiDa ?? ''));
        if ($ten === '') return null;

        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($ten) . '$', 'i');
        $loaiDa = $this->db->loai_da->findOne(['ten_loai_da' => $regex]);

        if ($loaiDa) {
            return (int) $loaiDa['ma_loai_da'];
        }

        // Auto-increment
        $lastLoai = $this->db->loai_da->findOne([], ['sort' => ['ma_loai_da' => -1]]);
        $newMa = $lastLoai ? (int)$lastLoai['ma_loai_da'] + 1 : 1;

        $this->db->loai_da->insertOne([
            'ma_loai_da' => $newMa,
            'ten_loai_da' => $ten
        ]);
        if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }

        return $newMa;
    }

    public function luuKhaoSatKhachHang(string $hoTen, string $email, array $khaoSat): bool {
        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');
        $khachHang = $this->db->khach_hang->findOne(['email' => $regex]);
        $targetProfileId = trim((string)($khaoSat['_profile_id'] ?? ''));

        $maLoaiDa = $this->layHoacTaoMaLoaiDa($khaoSat['loai_da'] ?? null);
        $tinhTrangDacBietRaw = trim((string)($khaoSat['tinh_trang_dac_biet'] ?? ''));
        $tinhTrangDacBiet = $tinhTrangDacBietRaw !== '' ? $tinhTrangDacBietRaw : null;
        if ($maLoaiDa) {
            $tinhTrangDacBiet = 'loaida:' . $maLoaiDa . ($tinhTrangDacBiet ? ' | ' . $tinhTrangDacBiet : '');
        }

        $payload = [
            'gioi_tinh' => $khaoSat['gioi_tinh'] ?? null,
            'nam_sinh' => $khaoSat['nam_sinh'] ?? null,
            'muc_do_nhay_cam' => $khaoSat['muc_do_nhay_cam'] ?? null,
            'van_de_da' => $khaoSat['van_de_da'] ?? null,
            'muc_do_mun' => $khaoSat['muc_do_mun'] ?? null,
            'muc_tieu_cham_soc' => $khaoSat['muc_tieu_cham_soc'] ?? null,
            'tieu_chi_uu_tien' => $khaoSat['tieu_chi_uu_tien'] ?? null,
            'tinh_trang_dac_biet' => $tinhTrangDacBiet,
            'kinh_nghiem_skincare' => $khaoSat['kinh_nghiem_skincare'] ?? null,
            'so_buoc_skincare' => $khaoSat['so_buoc_skincare'] ?? null,
            'thanh_phan_tranh' => $khaoSat['thanh_phan_tranh'] ?? null,
            'ngan_sach' => $khaoSat['ngan_sach'] ?? null,
            'updated_at' => new \MongoDB\BSON\UTCDateTime()
        ];

        $baseProfile = [
            'gioi_tinh' => $payload['gioi_tinh'],
            'nam_sinh' => $payload['nam_sinh'],
            'loai_da' => $khaoSat['loai_da'] ?? null,
            'tieu_chi_uu_tien' => $payload['tieu_chi_uu_tien'],
            'thanh_phan_tranh' => $payload['thanh_phan_tranh'],
            'kinh_nghiem_skincare' => $payload['kinh_nghiem_skincare'],
            'so_buoc_skincare' => $payload['so_buoc_skincare'],
            'tinh_trang_dac_biet' => $payload['tinh_trang_dac_biet'],
            'updated_at' => $payload['updated_at'],
        ];
        $currentState = [
            'muc_do_nhay_cam' => $payload['muc_do_nhay_cam'],
            'van_de_da' => $payload['van_de_da'],
            'muc_tieu_cham_soc' => $payload['muc_tieu_cham_soc'],
            'ngan_sach' => $payload['ngan_sach'],
            'updated_at' => $payload['updated_at'],
        ];

        if ($targetProfileId !== '') {
            // Full Quiz for an "other" profile is isolated by owner email. It never writes khach_hang.
            $target = $this->db->skin_profiles->findOne([
                'profile_id' => $targetProfileId,
                'owner_email' => strtolower(trim($email)),
            ]);
            if (!$target) {
                return false;
            }

            try {
                $update = [
                    'base_profile' => $baseProfile,
                    'current_state' => $currentState,
                    'updated_at' => new \MongoDB\BSON\UTCDateTime(),
                ];
                if ($hoTen !== '') {
                    $update['display_name'] = (string)($target['display_name'] ?? $hoTen);
                }
                $result = $this->db->skin_profiles->updateOne(
                    ['profile_id' => $targetProfileId, 'owner_email' => strtolower(trim($email))],
                    ['$set' => $update]
                );
                if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
                return $result->getMatchedCount() > 0;
            } catch (Throwable $e) {
                return false;
            }
        }

        if (!empty($hoTen)) {
            $payload['ho_ten'] = $hoTen;
        }

        // Keep the legacy flat fields for existing consumers while recording explicit base/current layers.
        $payload['skin_base_profile'] = $baseProfile;
        $payload['skin_current_state'] = $currentState;
        $payload['skin_profile_updated_at'] = $payload['updated_at'];

        if ($khachHang) {
            $result = $this->db->khach_hang->updateOne(
                ['_id' => $khachHang['_id']],
                ['$set' => $payload]
            );
            if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
            return true; // Trả về true luôn để tránh lỗi nếu dữ liệu y hệt không update
        }

        // Tạo mới nếu chưa có
        $lastKh = $this->db->khach_hang->findOne([], ['sort' => ['ma_kh' => -1]]);
        $newMaKh = $lastKh ? (int)$lastKh['ma_kh'] + 1 : 1;

        $payload['ma_kh'] = $newMaKh;
        $payload['email'] = $email;
        $payload['created_at'] = new \MongoDB\BSON\UTCDateTime();

        $result = $this->db->khach_hang->insertOne($payload);
        if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
        return $result->getInsertedCount() > 0;
    }
}
