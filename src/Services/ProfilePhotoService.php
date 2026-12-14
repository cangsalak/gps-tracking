<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use RuntimeException;

class ProfilePhotoService
{
    private const MAX_FILE_SIZE = 5242880;
    private const MAX_DIMENSION = 4096;
    private const MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public static function uploadForUser(int $userId, array $file): string
    {
        $error = $file['error'] ?? null;
        if ($error !== UPLOAD_ERR_OK) {
            $message = match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'รูปภาพต้องมีขนาดไม่เกิน 5 MB',
                UPLOAD_ERR_NO_FILE => 'กรุณาเลือกรูปโปรไฟล์',
                default => 'อัปโหลดรูปภาพไม่สำเร็จ กรุณาลองใหม่',
            };
            throw new \InvalidArgumentException($message);
        }

        $temporaryPath = $file['tmp_name'] ?? null;
        if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
            throw new \InvalidArgumentException('ไฟล์อัปโหลดไม่ถูกต้อง');
        }

        $size = filesize($temporaryPath);
        if ($size === false || $size === 0 || $size > self::MAX_FILE_SIZE) {
            throw new \InvalidArgumentException('รูปภาพต้องมีขนาดมากกว่า 0 และไม่เกิน 5 MB');
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
        $extension = is_string($mimeType) ? (self::MIME_TYPES[$mimeType] ?? null) : null;
        $imageSize = getimagesize($temporaryPath);
        if (
            $extension === null ||
            $imageSize === false ||
            $imageSize[0] > self::MAX_DIMENSION ||
            $imageSize[1] > self::MAX_DIMENSION
        ) {
            throw new \InvalidArgumentException('รองรับเฉพาะรูป JPEG, PNG หรือ WebP ขนาดไม่เกิน 4096 × 4096 พิกเซล');
        }

        $directory = self::storageDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('ไม่สามารถเตรียมพื้นที่จัดเก็บรูปโปรไฟล์ได้');
        }
        if (!is_writable($directory)) {
            throw new RuntimeException('พื้นที่จัดเก็บรูปโปรไฟล์เขียนไม่ได้');
        }

        $oldFileName = self::getStoredFileName($userId);
        $newFileName = bin2hex(random_bytes(16)) . '.' . $extension;
        $newPath = $directory . DIRECTORY_SEPARATOR . $newFileName;
        if (!move_uploaded_file($temporaryPath, $newPath)) {
            throw new RuntimeException('ไม่สามารถบันทึกรูปโปรไฟล์ได้');
        }
        if (!chmod($newPath, 0600)) {
            self::logCleanupFailure($newPath);
            throw new RuntimeException('ไม่สามารถกำหนดสิทธิ์ไฟล์รูปโปรไฟล์ได้');
        }

        try {
            Database::transaction(static function (PDO $pdo) use ($userId, $newFileName): void {
                $stmt = $pdo->prepare("
                    INSERT INTO personnel_profiles (user_id, profile_photo_path, updated_at)
                    VALUES (:user_id, :photo_path, clock_timestamp())
                    ON CONFLICT (user_id) DO UPDATE SET
                        profile_photo_path = EXCLUDED.profile_photo_path,
                        updated_at = clock_timestamp()
                ");
                $stmt->execute([
                    'user_id' => $userId,
                    'photo_path' => $newFileName,
                ]);
            });
        } catch (\Throwable $error) {
            self::logCleanupFailure($newPath);
            throw $error;
        }

        if ($oldFileName !== null && $oldFileName !== $newFileName) {
            self::removeStoredFile($oldFileName);
        }

        return $newFileName;
    }

    public static function getStoredFileName(int $userId): ?string
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT profile_photo_path FROM personnel_profiles WHERE user_id = :user_id'
        );
        $stmt->execute(['user_id' => $userId]);
        $fileName = $stmt->fetchColumn();

        if ($fileName === false || $fileName === null || $fileName === '') {
            return null;
        }
        if (!self::isSafeFileName((string)$fileName)) {
            throw new RuntimeException('Stored profile photo reference is invalid.');
        }

        return (string)$fileName;
    }

    public static function getPhotoUrl(int $userId, ?string $fileName): ?string
    {
        if ($fileName === null) {
            return null;
        }
        if (!self::isSafeFileName($fileName)) {
            throw new RuntimeException('Stored profile photo reference is invalid.');
        }

        return 'api/auth/profile-photo.php?user_id=' . $userId . '&photo=' . rawurlencode($fileName);
    }

    public static function resolvePhotoFile(int $userId, string $requestedFileName): ?array
    {
        if (!self::isSafeFileName($requestedFileName)) {
            return null;
        }
        $storedFileName = self::getStoredFileName($userId);
        if ($storedFileName === null || !hash_equals($storedFileName, $requestedFileName)) {
            return null;
        }

        $path = self::storageDirectory() . DIRECTORY_SEPARATOR . $storedFileName;
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $extension = pathinfo($storedFileName, PATHINFO_EXTENSION);
        $mimeType = array_search($extension, self::MIME_TYPES, true);
        if (!is_string($mimeType)) {
            throw new RuntimeException('Stored profile photo type is invalid.');
        }

        return ['path' => $path, 'mime_type' => $mimeType];
    }

    private static function storageDirectory(): string
    {
        return dirname(__DIR__, 2) . '/storage/profile-photos';
    }

    private static function isSafeFileName(string $fileName): bool
    {
        return preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $fileName) === 1;
    }

    private static function removeStoredFile(string $fileName): void
    {
        if (!self::isSafeFileName($fileName)) {
            throw new RuntimeException('Stored profile photo reference is invalid.');
        }
        $path = self::storageDirectory() . DIRECTORY_SEPARATOR . $fileName;
        if (is_file($path) && !unlink($path)) {
            error_log('[PROFILE_PHOTO_CLEANUP_ERR] Could not remove replaced profile photo.');
        }
    }

    private static function logCleanupFailure(string $path): void
    {
        if (is_file($path) && !unlink($path)) {
            error_log('[PROFILE_PHOTO_CLEANUP_ERR] Could not remove failed upload.');
        }
    }
}
