<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class MediaThumbnailService
{
    protected string $thumbnailDir;

    protected int $maxDimension = 480;

    public function __construct()
    {
        $this->thumbnailDir = storage_path('app/public/gedcom/thumbnails');
        File::ensureDirectoryExists($this->thumbnailDir);
    }

    /**
     * Return the cached JPEG thumbnail path for a media file, generating it on the fly if missing.
     */
    public function getOrGenerateThumbnail(string $sourcePath, string $safeFilename): ?string
    {
        if (! File::exists($sourcePath) || ! is_file($sourcePath)) {
            return null;
        }

        $mtime = File::lastModified($sourcePath);
        $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($safeFilename, PATHINFO_FILENAME)) ?: 'media';
        $hash = substr(sha1($safeFilename.'|'.$mtime), 0, 12);
        $cachedPath = $this->thumbnailDir.'/'.$base.'_'.$hash.'.jpg';

        if (File::exists($cachedPath) && File::size($cachedPath) > 0) {
            return $cachedPath;
        }

        File::ensureDirectoryExists($this->thumbnailDir);

        $ext = strtolower(pathinfo($safeFilename, PATHINFO_EXTENSION));
        $generated = match ($ext) {
            'pdf' => $this->generatePdfThumbnail($sourcePath, $cachedPath),
            'jpg', 'jpeg', 'png', 'gif', 'webp' => $this->generateImageThumbnail($sourcePath, $cachedPath, $ext),
            'mp4', 'mov', 'webm', 'm4v' => $this->generateVideoThumbnail($sourcePath, $cachedPath),
            default => false,
        };

        if ($generated && File::exists($cachedPath) && File::size($cachedPath) > 0) {
            return $cachedPath;
        }

        if (File::exists($cachedPath)) {
            File::delete($cachedPath);
        }

        return null;
    }

    protected function generatePdfThumbnail(string $sourcePath, string $targetPath): bool
    {
        // 1. Try PHP Imagick extension if available
        if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
            try {
                $imagick = new \Imagick;
                $imagick->setResolution(144, 144);
                $imagick->readImage($sourcePath.'[0]');
                $imagick->setImageBackgroundColor('white');
                $imagick = $imagick->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
                $imagick->thumbnailImage($this->maxDimension, $this->maxDimension, true);
                $imagick->setImageFormat('jpeg');
                $imagick->setImageCompressionQuality(82);
                $written = $imagick->writeImage($targetPath);
                $imagick->clear();
                $imagick->destroy();

                if ($written && File::exists($targetPath) && File::size($targetPath) > 0) {
                    return true;
                }
            } catch (\Throwable) {
                // Fall through to CLI tools
            }
        }

        // 2. Try pdftoppm (poppler)
        if ($pdftoppm = $this->findBinary('pdftoppm')) {
            $prefix = $targetPath.'_tmp';
            $process = new Process([
                $pdftoppm,
                '-jpeg',
                '-f', '1',
                '-l', '1',
                '-singlefile',
                '-scale-to', (string) $this->maxDimension,
                $sourcePath,
                $prefix,
            ]);
            $process->setTimeout(20);
            $process->run();

            $tmpOut = $prefix.'.jpg';
            if ($process->isSuccessful() && File::exists($tmpOut) && File::size($tmpOut) > 0) {
                File::move($tmpOut, $targetPath);

                return true;
            }
            if (File::exists($tmpOut)) {
                File::delete($tmpOut);
            }
        }

        // 3. Try Ghostscript (gs)
        if ($gs = $this->findBinary('gs')) {
            $process = new Process([
                $gs,
                '-dSAFER',
                '-dBATCH',
                '-dNOPAUSE',
                '-sDEVICE=jpeg',
                '-dFirstPage=1',
                '-dLastPage=1',
                '-r120',
                '-dJPEGQ=82',
                '-sOutputFile='.$targetPath,
                $sourcePath,
            ]);
            $process->setTimeout(20);
            $process->run();

            if ($process->isSuccessful() && File::exists($targetPath) && File::size($targetPath) > 0) {
                $this->resizeImageInPlace($targetPath);

                return true;
            }
        }

        // 4. Try ImageMagick CLI (magick / convert)
        if ($magick = ($this->findBinary('magick') ?? $this->findBinary('convert'))) {
            $process = new Process([
                $magick,
                '-density', '144',
                $sourcePath.'[0]',
                '-background', 'white',
                '-alpha', 'remove',
                '-alpha', 'off',
                '-thumbnail', $this->maxDimension.'x'.$this->maxDimension.'>',
                '-quality', '82',
                $targetPath,
            ]);
            $process->setTimeout(20);
            $process->run();

            if ($process->isSuccessful() && File::exists($targetPath) && File::size($targetPath) > 0) {
                return true;
            }
        }

        return false;
    }

    protected function generateImageThumbnail(string $sourcePath, string $targetPath, string $ext): bool
    {
        if (extension_loaded('gd')) {
            $raw = @file_get_contents($sourcePath);
            if ($raw !== false) {
                $src = @imagecreatefromstring($raw);
                if ($src !== false) {
                    // Respect JPEG EXIF orientation when available
                    if (in_array($ext, ['jpg', 'jpeg'], true) && function_exists('exif_read_data')) {
                        $exif = @exif_read_data($sourcePath);
                        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
                        $rotated = match ($orientation) {
                            3 => imagerotate($src, 180, 0),
                            6 => imagerotate($src, -90, 0),
                            8 => imagerotate($src, 90, 0),
                            default => false,
                        };
                        if ($rotated !== false) {
                            imagedestroy($src);
                            $src = $rotated;
                        }
                    }

                    $w = imagesx($src);
                    $h = imagesy($src);

                    $scale = min(1.0, $this->maxDimension / max($w, $h));
                    $newW = max(1, (int) round($w * $scale));
                    $newH = max(1, (int) round($h * $scale));

                    $dst = imagecreatetruecolor($newW, $newH);
                    if ($dst !== false) {
                        $white = imagecolorallocate($dst, 255, 255, 255);
                        if ($white !== false) {
                            imagefill($dst, 0, 0, $white);
                        }
                        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
                        $ok = imagejpeg($dst, $targetPath, 82);
                        imagedestroy($dst);
                        imagedestroy($src);

                        if ($ok && File::exists($targetPath) && File::size($targetPath) > 0) {
                            return true;
                        }
                    } else {
                        imagedestroy($src);
                    }
                }
            }
        }

        if ($magick = ($this->findBinary('magick') ?? $this->findBinary('convert'))) {
            $process = new Process([
                $magick,
                $sourcePath,
                '-auto-orient',
                '-thumbnail', $this->maxDimension.'x'.$this->maxDimension.'>',
                '-quality', '82',
                $targetPath,
            ]);
            $process->setTimeout(15);
            $process->run();

            if ($process->isSuccessful() && File::exists($targetPath) && File::size($targetPath) > 0) {
                return true;
            }
        }

        return false;
    }

    protected function generateVideoThumbnail(string $sourcePath, string $targetPath): bool
    {
        $ffmpeg = $this->findBinary('ffmpeg');
        if (! $ffmpeg) {
            return false;
        }

        $process = new Process([
            $ffmpeg,
            '-y',
            '-ss', '00:00:01',
            '-i', $sourcePath,
            '-vframes', '1',
            '-vf', "scale='min({$this->maxDimension},iw)':-2",
            '-q:v', '4',
            $targetPath,
        ]);
        $process->setTimeout(15);
        $process->run();

        return $process->isSuccessful() && File::exists($targetPath) && File::size($targetPath) > 0;
    }

    protected function resizeImageInPlace(string $path): void
    {
        if (! extension_loaded('gd')) {
            return;
        }

        $tmp = $path.'.resized.jpg';
        if ($this->generateImageThumbnail($path, $tmp, 'jpg')) {
            File::move($tmp, $path);
        } elseif (File::exists($tmp)) {
            File::delete($tmp);
        }
    }

    protected function findBinary(string $name): ?string
    {
        $candidates = [
            '/opt/homebrew/bin/'.$name,
            '/usr/local/bin/'.$name,
            '/usr/bin/'.$name,
            '/bin/'.$name,
        ];

        foreach ($candidates as $path) {
            if (is_file($path) && is_executable($path)) {
                return $path;
            }
        }

        $process = new Process(['which', $name]);
        $process->setTimeout(3);
        $process->run();

        if ($process->isSuccessful()) {
            $found = trim($process->getOutput());
            if ($found !== '' && is_file($found) && is_executable($found)) {
                return $found;
            }
        }

        return null;
    }
}
