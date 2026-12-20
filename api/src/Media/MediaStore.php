<?php

declare(strict_types=1);

namespace Arbeaute\Media;

use GdImage;

/**
 * Les fichiers envoyés depuis l'administration, à la place de Vercel Blob :
 * `public_html/media/uploads`, que le déploiement ne touche jamais.
 *
 * Hostinger sert les fichiers tels quels, sans transformation à la volée :
 * chaque photo est donc préparée à l'envoi, en WebP, à sa taille d'origine
 * (plafonnée) et en trois largeurs que la balise `<img srcset>` propose au
 * navigateur. Le nom porte la largeur : `soin-ab12…-384.webp`.
 */
final readonly class MediaStore
{
    public const string PUBLIC_PREFIX = '/media/uploads/';
    /** Doit rester aligné sur `IMAGE_WIDTHS` de `src/components/ui/image.tsx`. */
    public const array IMAGE_WIDTHS = [384, 828, 1080];
    public const int IMAGE_MAX_BYTES = 5 * 1024 * 1024;
    public const int CONSENT_MAX_BYTES = 10 * 1024 * 1024;
    private const int MAX_WIDTH = 1600;
    /** Au-delà, décoder l'image demanderait plus de mémoire que l'hébergement n'en donne. */
    private const int MAX_PIXELS = 40_000_000;
    private const int QUALITY = 80;

    public function __construct(private string $root)
    {
    }

    /** GD avec WebP : sans lui, l'écran le dit plutôt que d'échouer à moitié. */
    public static function imagesSupported(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatefromjpeg') && function_exists('imagecreatefrompng') && function_exists('imagecreatefromwebp');
    }

    /** Adresse publique d'un fichier que ce stockage a écrit, jamais d'un autre. */
    public static function owns(?string $url): bool
    {
        return $url !== null && preg_match('#^/media/uploads/[a-z]+/[a-z0-9-]+\.(webp|pdf)$#', $url) === 1;
    }

    /**
     * JPEG, PNG ou WebP de 5 Mo au plus, réorienté selon l'EXIF, enregistré
     * en WebP. Renvoie l'adresse publique de la plus grande version.
     */
    public function storeImage(string $path, int $size, string $folder, string $name): string
    {
        if (!self::imagesSupported()) {
            throw new MediaException(MediaException::UNSUPPORTED);
        }
        if ($size <= 0 || $size > self::IMAGE_MAX_BYTES || !is_file($path)) {
            throw new MediaException(MediaException::INVALID_IMAGE);
        }
        $info = @getimagesize($path);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new MediaException(MediaException::INVALID_IMAGE);
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new MediaException(MediaException::IMAGE_TOO_LARGE);
        }

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            default => @imagecreatefromwebp($path),
        };
        if (!$image instanceof GdImage) {
            throw new MediaException(MediaException::INVALID_IMAGE);
        }
        if ($info[2] === IMAGETYPE_JPEG) {
            $image = self::orient($image, $path);
        }

        $base = $this->directory($folder) . '/' . self::fileName($name);
        $written = [];
        try {
            $width = imagesx($image);
            foreach ([null, ...self::IMAGE_WIDTHS] as $target) {
                $file = $target === null ? "{$base}.webp" : "{$base}-{$target}.webp";
                self::writeWebp($image, min($width, $target ?? self::MAX_WIDTH), $file);
                $written[] = $file;
            }
        } catch (\Throwable $exception) {
            array_map(static fn (string $file): bool => @unlink($file), $written);
            throw $exception instanceof MediaException ? $exception : new MediaException(MediaException::WRITE_FAILED);
        }

        return $this->publicUrl("{$base}.webp");
    }

    /** Un PDF de 10 Mo au plus, reconnu à sa signature et non à son nom. */
    public function storePdf(string $path, int $size, string $folder, string $name): string
    {
        if ($size <= 0 || $size > self::CONSENT_MAX_BYTES || !is_file($path)) {
            throw new MediaException(MediaException::INVALID_PDF);
        }
        $handle = fopen($path, 'rb');
        $signature = $handle === false ? '' : (string) fread($handle, 5);
        if ($handle !== false) {
            fclose($handle);
        }
        if ($signature !== '%PDF-') {
            throw new MediaException(MediaException::INVALID_PDF);
        }
        $file = $this->directory($folder) . '/' . self::fileName($name) . '.pdf';
        if (!@copy($path, $file)) {
            throw new MediaException(MediaException::WRITE_FAILED);
        }
        @chmod($file, 0644);

        return $this->publicUrl($file);
    }

    /** Supprime un fichier écrit ici, avec ses variantes ; ignore tout le reste. */
    public function delete(?string $url): void
    {
        if (!self::owns($url)) {
            return;
        }
        $file = $this->root . substr((string) $url, strlen(self::PUBLIC_PREFIX) - 1);
        $files = [$file];
        if (str_ends_with($file, '.webp')) {
            foreach (self::IMAGE_WIDTHS as $width) {
                $files[] = substr($file, 0, -5) . "-{$width}.webp";
            }
        }
        foreach ($files as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function directory(string $folder): string
    {
        if (preg_match('/^[a-z]+$/', $folder) !== 1) {
            throw new MediaException(MediaException::WRITE_FAILED);
        }
        $directory = $this->root . '/' . $folder;
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new MediaException(MediaException::WRITE_FAILED);
        }

        return $directory;
    }

    private function publicUrl(string $file): string
    {
        return rtrim(self::PUBLIC_PREFIX, '/') . substr($file, strlen($this->root));
    }

    /** `soin-du-visage-3f9a0c1d2e4b5a67` : lisible, et jamais deviné. */
    private static function fileName(string $name): string
    {
        $decomposed = \Normalizer::normalize($name, \Normalizer::FORM_D);
        $ascii = preg_replace('/\p{Mn}+/u', '', is_string($decomposed) ? $decomposed : $name) ?? '';
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)) ?? '', '-');
        $slug = substr($slug, 0, 60);

        return ($slug === '' ? 'fichier' : rtrim($slug, '-')) . '-' . bin2hex(random_bytes(8));
    }

    private static function writeWebp(GdImage $image, int $width, string $file): void
    {
        $height = max(1, (int) round(imagesy($image) * $width / imagesx($image)));
        $resized = $width === imagesx($image) ? $image : imagecreatetruecolor(max(1, $width), $height);
        if ($resized === false) {
            throw new MediaException(MediaException::WRITE_FAILED);
        }
        if ($resized !== $image) {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        } else {
            imagesavealpha($resized, true);
        }
        if (!imagewebp($resized, $file, self::QUALITY)) {
            throw new MediaException(MediaException::WRITE_FAILED);
        }
        @chmod($file, 0644);
    }

    /** Une photo de téléphone est souvent couchée : l'EXIF dit comment la redresser. */
    private static function orient(GdImage $image, string $path): GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = is_array($exif) && is_int($exif['Orientation'] ?? null) ? $exif['Orientation'] : 1;
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }
}
