<?php
declare(strict_types=1);

final class ProductReviewMedia
{
    private const MAX_FILES = 5;
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private array $written = [];

    public function __construct(private string $directory) {}

    /** Validate the full batch before moving any files. */
    public function store(array $upload): array
    {
        $errors = $upload['error'] ?? [];
        if (!is_array($errors) || count($errors) > self::MAX_FILES) {
            throw new DomainException('Bạn có thể tải tối đa 5 ảnh.');
        }
        $validated = [];
        $mime = new finfo(FILEINFO_MIME_TYPE);
        foreach ($errors as $index => $error) {
            if ($error === UPLOAD_ERR_NO_FILE) continue;
            $tmp = $upload['tmp_name'][$index] ?? null;
            if ($error !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
                throw new DomainException('Không thể tải ảnh. Vui lòng thử lại với ảnh dưới 5 MB.');
            }
            $bytes = filesize($tmp);
            $type = $mime->file($tmp);
            $dimensions = @getimagesize($tmp);
            if ($bytes === false || $bytes <= 0 || $bytes > self::MAX_BYTES
                || !isset(self::EXTENSIONS[$type]) || !$dimensions || ($dimensions['mime'] ?? '') !== $type
                || $dimensions[0] < 1 || $dimensions[1] < 1 || $dimensions[0] * $dimensions[1] > 16000000) {
                throw new DomainException('Chỉ nhận ảnh JPG, PNG hoặc WebP hợp lệ, tối đa 5 MB và 16 triệu pixel mỗi ảnh.');
            }
            $validated[] = [$tmp, self::EXTENSIONS[$type]];
        }
        if ($validated && !is_dir($this->directory)
            && !@mkdir($this->directory, 0755, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Review upload directory unavailable');
        }
        $paths = [];
        foreach ($validated as [$tmp, $extension]) {
            $name = bin2hex(random_bytes(16)) . '.' . $extension;
            $target = $this->directory . DIRECTORY_SEPARATOR . $name;
            if (!move_uploaded_file($tmp, $target)) {
                throw new RuntimeException('Could not move review image');
            }
            $this->written[] = $target;
            $paths[] = 'uploads/reviews/' . $name;
        }
        return $paths;
    }

    public function discard(): void
    {
        foreach ($this->written as $target) {
            if (is_file($target) && !@unlink($target)) {
                error_log('Could not discard a review image after failed submission');
            }
        }
        $this->written = [];
    }
}
