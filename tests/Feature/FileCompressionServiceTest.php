<?php

use App\Services\FileCompressionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('FileCompressionService downscales and compresses large uploaded JPEG photos', function () {
    Storage::fake('secure_procurement');

    // Create a large 2400x1800 noisy JPEG at 100% quality (>100KB)
    $tmpFile = tempnam(sys_get_temp_dir(), 'aim_img_') . '.jpg';
    $img = imagecreatetruecolor(2400, 1800);
    for ($i = 0; $i < 400; $i++) {
        $color = imagecolorallocate($img, ($i * 37) % 255, ($i * 73) % 255, ($i * 113) % 255);
        imagefilledrectangle($img, ($i * 19) % 2300, ($i * 29) % 1700, (($i * 19) % 2300) + 120, (($i * 29) % 1700) + 120, $color);
    }
    imagejpeg($img, $tmpFile, 100);
    imagedestroy($img);

    $origSize = filesize($tmpFile);
    $uploaded = new UploadedFile($tmpFile, 'scan-photo.jpg', 'image/jpeg', null, true);

    $result = app(FileCompressionService::class)->storeCompressed($uploaded, 'test-folder/uploaded', 'scan-photo.jpg', 'secure_procurement');

    Storage::disk('secure_procurement')->assertExists($result['path']);
    expect($result['compressed'])->toBeTrue()
        ->and($result['size'])->toBeLessThan($origSize)
        ->and($result['size'])->toBeGreaterThan(0);

    $savedDimensions = getimagesize(Storage::disk('secure_procurement')->path($result['path']));
    expect($savedDimensions[0])->toBeLessThanOrEqual(1920)
        ->and($savedDimensions[1])->toBeLessThanOrEqual(1920);

    @unlink($tmpFile);
});

test('FileCompressionService safely stores non-compressible or tiny files without failing', function () {
    Storage::fake('secure_procurement');

    $uploaded = UploadedFile::fake()->create('small-doc.pdf', 10, 'application/pdf');
    $result = app(FileCompressionService::class)->storeCompressed($uploaded, 'test-folder/uploaded', 'small-doc.pdf', 'secure_procurement');

    Storage::disk('secure_procurement')->assertExists($result['path']);
    expect($result['path'])->toBe('test-folder/uploaded/small-doc.pdf')
        ->and($result['compressed'])->toBeFalse();
});
