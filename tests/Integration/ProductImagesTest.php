<?php

declare(strict_types=1);

namespace Tests\Integration;

use Dibi\Connection;
use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;

final class ProductImagesTest extends TestCase
{
    private Connection $db;
    private string $publicDir;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 2);
        Dotenv::createImmutable($root)->safeLoad();
        $this->publicDir = $root . '/public';

        $this->db = new Connection([
            'driver' => 'mysqli',
            'host' => $_ENV['DB_HOST'] ?? '127.0.0.1',
            'port' => (int) ($_ENV['DB_PORT'] ?? 3306),
            'database' => $_ENV['DB_NAME'] ?? 'ordering_system',
            'username' => $_ENV['DB_USER'] ?? 'root',
            'password' => $_ENV['DB_PASS'] ?? '',
            'charset' => $_ENV['DB_CHARSET'] ?? 'utf8mb4',
        ]);
    }

    public function testAllNinetyEightCatalogProductsHaveOptimizedPngAndWebpImagesOnDisk(): void
    {
        $products = $this->db->query('SELECT slug, image_path FROM products ORDER BY id')->fetchAll();
        $this->assertCount(98, $products, 'Expected exactly 98 seeded products.');

        $missing = [];
        $invalid = [];
        $missingWebp = [];
        $invalidWebp = [];

        foreach ($products as $product) {
            $slug = (string) $product->slug;
            $imagePath = (string) ($product->image_path ?? '');
            $expectedRel = "assets/images/products/{$slug}.png";

            $this->assertSame($expectedRel, $imagePath, "Product '{$slug}' has unexpected image_path.");

            $fullPath = $this->publicDir . '/' . $imagePath;
            if (!is_file($fullPath) || filesize($fullPath) < 2048) {
                $missing[] = $slug;
                continue;
            }

            $info = @getimagesize($fullPath);
            if ($info === false || $info[2] !== IMAGETYPE_PNG || $info[0] !== 360 || $info[1] !== 360) {
                $invalid[] = $slug;
            }

            $webpPath = $this->publicDir . "/assets/images/products/{$slug}.webp";
            if (!is_file($webpPath) || filesize($webpPath) < 1024) {
                $missingWebp[] = $slug;
                continue;
            }

            $webpInfo = @getimagesize($webpPath);
            if ($webpInfo === false || $webpInfo[2] !== IMAGETYPE_WEBP || $webpInfo[0] !== 360 || $webpInfo[1] !== 360) {
                $invalidWebp[] = $slug;
            }
        }

        $this->assertSame([], $missing, 'Missing or empty product PNG image files: ' . implode(', ', $missing));
        $this->assertSame([], $invalid, 'Invalid or non-360x360 PNG files: ' . implode(', ', $invalid));
        $this->assertSame([], $missingWebp, 'Missing or empty product WebP sibling files: ' . implode(', ', $missingWebp));
        $this->assertSame([], $invalidWebp, 'Invalid or non-360x360 WebP sibling files: ' . implode(', ', $invalidWebp));

        $htaccess = (string) file_get_contents($this->publicDir . '/.htaccess');
        $this->assertStringContainsString('image/webp', $htaccess);
        $this->assertStringContainsString('Vary Accept', $htaccess);
    }
}
