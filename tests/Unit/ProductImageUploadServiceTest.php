<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ProductImageUploadService;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\UploadedFile;

final class ProductImageUploadServiceTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ordering_img_upload_' . bin2hex(random_bytes(4));
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            $files = glob($this->tempDir . DIRECTORY_SEPARATOR . '*');
            if (is_array($files)) {
                foreach ($files as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            }
            @rmdir($this->tempDir);
        }
    }

    public function testUploadsValidPngAndGeneratesSluggedUniquePath(): void
    {
        $service = new ProductImageUploadService($this->tempDir, 'assets/images/products');
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
        $this->assertIsString($pngBytes);

        $stream = (new StreamFactory())->createStream($pngBytes);
        $uploaded = new UploadedFile($stream, 'fresh-photo.png', 'image/png', strlen($pngBytes), UPLOAD_ERR_OK);

        $result = $service->upload($uploaded, 'Oyster Mushrooms (Fresh)');

        $this->assertTrue($result['ok']);
        $this->assertSame(201, $result['status']);
        $this->assertArrayHasKey('image_path', $result);
        $this->assertArrayHasKey('filename', $result);
        $this->assertMatchesRegularExpression('#^assets/images/products/oyster-mushrooms-fresh-[a-f0-9]{8}\.png$#', $result['image_path']);
        $this->assertSame('image/png', $result['mime_type']);
        $this->assertSame(1, $result['width']);
        $this->assertSame(1, $result['height']);

        $diskPath = $this->tempDir . DIRECTORY_SEPARATOR . $result['filename'];
        $this->assertFileExists($diskPath);
        $this->assertSame($pngBytes, file_get_contents($diskPath));
    }

    public function testRejectsNonImageDisguisedWithPngExtension(): void
    {
        $service = new ProductImageUploadService($this->tempDir, 'assets/images/products');
        $fakePayload = '<?php echo "not an image"; ?>';
        $stream = (new StreamFactory())->createStream($fakePayload);
        $uploaded = new UploadedFile($stream, 'evil.png', 'image/png', strlen($fakePayload), UPLOAD_ERR_OK);

        $result = $service->upload($uploaded, 'Fake Image');

        $this->assertFalse($result['ok']);
        $this->assertSame(422, $result['status']);
        $this->assertArrayHasKey('errors', $result);
        $this->assertArrayHasKey('image', $result['errors']);
    }

    public function testRejectsEmptyFileAndUploadErrors(): void
    {
        $service = new ProductImageUploadService($this->tempDir, 'assets/images/products');

        $emptyStream = (new StreamFactory())->createStream('');
        $emptyFile = new UploadedFile($emptyStream, 'empty.png', 'image/png', 0, UPLOAD_ERR_OK);
        $emptyResult = $service->upload($emptyFile);
        $this->assertFalse($emptyResult['ok']);
        $this->assertSame(422, $emptyResult['status']);

        $noFile = new UploadedFile($emptyStream, '', null, 0, UPLOAD_ERR_NO_FILE);
        $noFileResult = $service->upload($noFile);
        $this->assertFalse($noFileResult['ok']);
        $this->assertSame(422, $noFileResult['status']);

        $tooBig = new UploadedFile($emptyStream, 'huge.png', 'image/png', ProductImageUploadService::MAX_FILE_SIZE_BYTES + 1, UPLOAD_ERR_INI_SIZE);
        $tooBigResult = $service->upload($tooBig);
        $this->assertFalse($tooBigResult['ok']);
        $this->assertSame(422, $tooBigResult['status']);
    }

    public function testSupplierProductModalIncludesCustomThemedUploadButton(): void
    {
        $templatePath = dirname(__DIR__, 2) . '/templates/supplier/dashboard.php';
        $html = file_get_contents($templatePath);
        $this->assertIsString($html);

        $this->assertStringContainsString('id="prod-image-file"', $html);
        $this->assertStringContainsString('data-product-image-upload-btn="true"', $html);
        $this->assertStringContainsString('triggerProductImagePicker()', $html);
        $this->assertStringContainsString('bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/70 dark:hover:bg-emerald-900/70', $html);
    }
}
