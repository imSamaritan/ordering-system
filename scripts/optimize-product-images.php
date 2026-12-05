<?php

declare(strict_types=1);

/**
 * Optimizes product PNG assets in public/assets/images/products/:
 *  1. Generates a resized (max 360px) WebP sibling (<name>.webp, quality 82) for transparent Apache delivery.
 *  2. Optimizes the fallback PNG in-place (max 360px, 256-color palette, compression level 9) when smaller.
 *
 * Usage:
 *   php scripts/optimize-product-images.php
 */

$productsDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'products';
$maxDim = 360;
$webpQuality = 82;

if (!is_dir($productsDir)) {
    fwrite(STDERR, "Products directory not found: {$productsDir}\n");
    exit(1);
}

if (!function_exists('imagecreatefrompng') || !function_exists('imagepng') || !function_exists('imagewebp')) {
    fwrite(STDERR, "PHP GD extension with PNG and WebP support is required.\n");
    exit(1);
}

$pngFiles = glob($productsDir . DIRECTORY_SEPARATOR . '*.png');
if ($pngFiles === false || $pngFiles === []) {
    fwrite(STDOUT, "No PNG files found in {$productsDir}.\n");
    exit(0);
}

sort($pngFiles);

$origTotalBytes = 0;
$newPngTotalBytes = 0;
$webpTotalBytes = 0;
$processed = 0;

foreach ($pngFiles as $pngPath) {
    $origSize = filesize($pngPath);
    if ($origSize === false) {
        continue;
    }
    $origTotalBytes += $origSize;

    $src = @imagecreatefrompng($pngPath);
    if ($src === false) {
        fwrite(STDERR, 'Skipping unreadable PNG: ' . basename($pngPath) . "\n");
        $newPngTotalBytes += $origSize;
        continue;
    }

    $width = imagesx($src);
    $height = imagesy($src);

    $target = $src;
    if ($width > $maxDim || $height > $maxDim) {
        $scale = min($maxDim / $width, $maxDim / $height);
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $resized = imagecreatetruecolor($newWidth, $newHeight);
        if ($resized !== false) {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);
            }
            imagecopyresampled($resized, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            $target = $resized;
        }
    } else {
        imagepalettetotruecolor($target);
        imagealphablending($target, false);
        imagesavealpha($target, true);
    }

    // 1. Write WebP sibling
    $webpPath = preg_replace('/\.png$/i', '.webp', $pngPath);
    if (is_string($webpPath) && $webpPath !== $pngPath) {
        $tmpWebp = $webpPath . '.tmp';
        if (imagewebp($target, $tmpWebp, $webpQuality)) {
            $webpSize = filesize($tmpWebp);
            if ($webpSize !== false && $webpSize > 0) {
                rename($tmpWebp, $webpPath);
                $webpTotalBytes += $webpSize;
            } else {
                @unlink($tmpWebp);
            }
        } else {
            @unlink($tmpWebp);
        }
    }

    // 2. Optimize PNG fallback in-place (only overwrite if smaller)
    $tmpPng = $pngPath . '.tmp';
    $pngClone = imagecreatetruecolor(imagesx($target), imagesy($target));
    if ($pngClone !== false) {
        imagealphablending($pngClone, false);
        imagesavealpha($pngClone, true);
        imagecopy($pngClone, $target, 0, 0, 0, 0, imagesx($target), imagesy($target));
        imagetruecolortopalette($pngClone, true, 256);
        imagepng($pngClone, $tmpPng, 9);
        imagedestroy($pngClone);
    }

    $newPngSize = is_file($tmpPng) ? filesize($tmpPng) : false;
    if ($newPngSize !== false && $newPngSize > 0 && $newPngSize < $origSize) {
        rename($tmpPng, $pngPath);
        $newPngTotalBytes += $newPngSize;
    } else {
        @unlink($tmpPng);
        $newPngTotalBytes += $origSize;
    }

    if ($target !== $src) {
        imagedestroy($target);
    }
    imagedestroy($src);
    $processed++;
}

$origMb = round($origTotalBytes / 1048576, 2);
$newPngMb = round($newPngTotalBytes / 1048576, 2);
$webpMb = round($webpTotalBytes / 1048576, 2);

fwrite(
    STDOUT,
    sprintf(
        "Optimized %d product images: PNG %.2f MB -> %.2f MB | WebP siblings: %.2f MB\n",
        $processed,
        $origMb,
        $newPngMb,
        $webpMb
    )
);
