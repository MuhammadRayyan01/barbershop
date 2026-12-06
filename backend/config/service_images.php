<?php
declare(strict_types=1);

const SERVICE_IMAGE_MAX_BYTES = 2 * 1024 * 1024; // 2 MB upload limit
const SERVICE_IMAGE_MAX_DIMENSION = 600;
const SERVICE_IMAGE_ALLOWED_MIMES = [
    'image/jpeg',
    'image/png',
    'image/webp',
];

/**
 * Checks whether image_data columns exist on service and additional_service,
 * attempting an idempotent migration if they are missing.
 */
function ensureServiceImageColumns(PDO $pdo): bool
{
    static $ready = null;
    if ($ready === true) {
        return true;
    }

    $checkColumns = static function (PDO $pdo): bool {
        $stmt = $pdo->query(
            "SELECT COUNT(DISTINCT table_name)
             FROM information_schema.columns
             WHERE table_schema = current_schema()
               AND table_name IN ('service', 'additional_service')
               AND column_name = 'image_data'"
        );
        return (int) $stmt->fetchColumn() === 2;
    };

    try {
        if ($checkColumns($pdo)) {
            $ready = true;
            return true;
        }

        $pdo->exec('ALTER TABLE public.service ADD COLUMN IF NOT EXISTS image_data text');
        $pdo->exec('ALTER TABLE public.additional_service ADD COLUMN IF NOT EXISTS image_data text');

        $ready = $checkColumns($pdo);
        return $ready;
    } catch (PDOException $e) {
        error_log('Service image column check/migration warning: ' . $e->getMessage());
        $ready = false;
        return false;
    }
}

/**
 * Builds the public image endpoint URL for a service or additional service.
 */
function buildServiceImageUrl(string $type, int $id, ?string $version): ?string
{
    if ($id < 1 || $version === null || $version === '') {
        return null;
    }
    if (!in_array($type, ['service', 'additional_service'], true)) {
        return null;
    }

    return '/backend/api/service_image.php?type=' . rawurlencode($type)
        . '&id=' . $id
        . '&v=' . rawurlencode(substr($version, 0, 12));
}

/**
 * Reads, validates, and resizes/compresses an optional uploaded service image
 * into a data URI string suitable for database storage.
 *
 * Returns null if no file was uploaded.
 * Throws InvalidArgumentException on invalid file type, size, or upload error.
 */
function processUploadedServiceImage(string $fieldName): ?string
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return null;
    }

    $file = $_FILES[$fieldName];
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new InvalidArgumentException('Ukuran foto maksimal 2 MB.');
    }

    if ($error !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Upload foto gagal. Silakan coba lagi.');
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > SERVICE_IMAGE_MAX_BYTES) {
        throw new InvalidArgumentException('Ukuran foto harus antara 1 byte hingga 2 MB.');
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        throw new InvalidArgumentException('File upload tidak valid.');
    }

    $rawBytes = file_get_contents($tmpPath);
    if ($rawBytes === false || $rawBytes === '') {
        throw new InvalidArgumentException('File foto tidak dapat dibaca.');
    }

    $imageInfo = @getimagesizefromstring($rawBytes);
    if ($imageInfo === false) {
        throw new InvalidArgumentException('File harus berupa gambar yang valid (JPG, PNG, atau WebP).');
    }

    $width = (int) ($imageInfo[0] ?? 0);
    $height = (int) ($imageInfo[1] ?? 0);
    $mime = strtolower((string) ($imageInfo['mime'] ?? ''));

    if (!in_array($mime, SERVICE_IMAGE_ALLOWED_MIMES, true)) {
        throw new InvalidArgumentException('Format foto harus JPG, PNG, atau WebP.');
    }

    if ($width < 1 || $height < 1 || $width > 6000 || $height > 6000) {
        throw new InvalidArgumentException('Dimensi gambar tidak valid (maksimal 6000×6000 piksel).');
    }

    $outputMime = $mime;
    $outputBytes = $rawBytes;

    if (function_exists('imagecreatefromstring')) {
        $source = @imagecreatefromstring($rawBytes);
        if ($source !== false) {
            $maxSide = max($width, $height);
            $scale = $maxSide > SERVICE_IMAGE_MAX_DIMENSION
                ? SERVICE_IMAGE_MAX_DIMENSION / $maxSide
                : 1.0;
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            if ($canvas !== false) {
                $useWebp = function_exists('imagewebp');
                if ($useWebp || $mime === 'image/png') {
                    imagealphablending($canvas, false);
                    imagesavealpha($canvas, true);
                    $transparent = imagecolorallocatealpha($canvas, 255, 255, 255, 127);
                    imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
                } else {
                    $white = imagecolorallocate($canvas, 255, 255, 255);
                    imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);
                }

                imagecopyresampled(
                    $canvas,
                    $source,
                    0,
                    0,
                    0,
                    0,
                    $targetWidth,
                    $targetHeight,
                    $width,
                    $height
                );

                ob_start();
                $encoded = false;
                if ($useWebp) {
                    $encoded = imagewebp($canvas, null, 82);
                    $candidateMime = 'image/webp';
                } elseif ($mime === 'image/png') {
                    $encoded = imagepng($canvas, null, 7);
                    $candidateMime = 'image/png';
                } else {
                    $encoded = imagejpeg($canvas, null, 82);
                    $candidateMime = 'image/jpeg';
                }
                $buffered = ob_get_clean();

                if ($encoded && is_string($buffered) && $buffered !== '') {
                    $outputBytes = $buffered;
                    $outputMime = $candidateMime;
                }

                imagedestroy($canvas);
            }
            imagedestroy($source);
        }
    }

    return 'data:' . $outputMime . ';base64,' . base64_encode($outputBytes);
}

/**
 * Decodes a stored data URI into ['mime' => ..., 'bytes' => ...].
 */
function decodeServiceImageData(?string $imageData): ?array
{
    if ($imageData === null || $imageData === '') {
        return null;
    }

    if (preg_match('/^data:(image\/(?:jpeg|png|webp));base64,([A-Za-z0-9+\/=]+)$/', $imageData, $matches) !== 1) {
        return null;
    }

    $bytes = base64_decode($matches[2], true);
    if ($bytes === false || $bytes === '') {
        return null;
    }

    return [
        'mime' => $matches[1],
        'bytes' => $bytes,
    ];
}
