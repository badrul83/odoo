<?php
declare(strict_types=1);

namespace Erp\Modules\Settings;

use Erp\Core\Config;
use InvalidArgumentException;
use RuntimeException;

final class UserAvatarStorage
{
    private const MAX_BYTES = 3_145_728;
    private const ALLOWED_MIME = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public function __construct(private readonly Config $config) {}

    /** @param array<string,mixed>|null $upload */
    public function store(?array $upload): string
    {
        if ($upload === null || !isset($upload['error'], $upload['tmp_name'], $upload['size'])) {
            throw new InvalidArgumentException('Choose a profile photo first.');
        }
        if ((int)$upload['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('The profile photo upload did not complete.');
        }
        $size = (int)$upload['size'];
        $temporaryPath = (string)$upload['tmp_name'];
        if ($size < 1 || $size > self::MAX_BYTES || !is_uploaded_file($temporaryPath)) {
            throw new InvalidArgumentException('Profile photos must be valid images no larger than 3 MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
        $image = @getimagesize($temporaryPath);
        if (!is_string($mime) || !isset(self::ALLOWED_MIME[$mime]) || !is_array($image) || ($image['mime'] ?? null) !== $mime) {
            throw new InvalidArgumentException('Profile photos must be PNG, JPEG, or WebP images.');
        }
        if ((int)$image[0] > 4096 || (int)$image[1] > 4096 || (int)$image[0] * (int)$image[1] > 16_000_000) {
            throw new InvalidArgumentException('Photo dimensions cannot exceed 4096 by 4096 pixels or 16 megapixels.');
        }

        $directory = $this->config->storagePath() . DIRECTORY_SEPARATOR . 'user-avatars';
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Profile photo storage could not be prepared.');
        }
        $baseName = bin2hex(random_bytes(24)) . '.' . self::ALLOWED_MIME[$mime];
        if (!move_uploaded_file($temporaryPath, $directory . DIRECTORY_SEPARATOR . $baseName)) {
            throw new RuntimeException('Profile photo could not be saved.');
        }
        @chmod($directory . DIRECTORY_SEPARATOR . $baseName, 0640);
        return 'user-avatars/' . $baseName;
    }

    public function read(string $relativePath): ?array
    {
        if (preg_match('#^user-avatars/([a-f0-9]{48})\.(png|jpg|webp)$#', $relativePath, $matches) !== 1) return null;
        $path = $this->config->storagePath() . DIRECTORY_SEPARATOR . 'user-avatars' . DIRECTORY_SEPARATOR . $matches[1] . '.' . $matches[2];
        if (!is_file($path) || !is_readable($path)) return null;
        $mime = match ($matches[2]) { 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp' };
        $body = file_get_contents($path);
        return is_string($body) ? ['body' => $body, 'mime' => $mime] : null;
    }

    public function delete(?string $relativePath): void
    {
        if ($relativePath === null || preg_match('#^user-avatars/([a-f0-9]{48})\.(png|jpg|webp)$#', $relativePath, $matches) !== 1) return;
        $path = $this->config->storagePath() . DIRECTORY_SEPARATOR . 'user-avatars' . DIRECTORY_SEPARATOR . $matches[1] . '.' . $matches[2];
        if (is_file($path)) @unlink($path);
    }
}
