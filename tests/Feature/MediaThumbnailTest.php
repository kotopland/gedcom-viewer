<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MediaThumbnailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MediaThumbnailTest extends TestCase
{
    use RefreshDatabase;

    public function test_image_thumbnail_is_generated_on_the_fly_and_cached(): void
    {
        $mediaDir = storage_path('app/public/gedcom/media');
        File::ensureDirectoryExists($mediaDir);

        $filename = 'test_thumb_image.jpg';
        $sourcePath = $mediaDir.'/'.$filename;

        $img = imagecreatetruecolor(800, 600);
        $color = imagecolorallocate($img, 60, 120, 200);
        imagefill($img, 0, 0, $color);
        imagejpeg($img, $sourcePath, 90);
        imagedestroy($img);

        $user = User::factory()->create([
            'is_superuser' => true,
            'is_verified' => true,
        ]);

        $generatedPath = null;

        try {
            $response = $this->actingAs($user)->get("/storage/gedcom/thumbnails/{$filename}");
            $response->assertOk();
            $response->assertHeader('Content-Type', 'image/jpeg');

            $service = app(MediaThumbnailService::class);
            $generatedPath = $service->getOrGenerateThumbnail($sourcePath, $filename);
            $this->assertNotNull($generatedPath);
            $this->assertFileExists($generatedPath);

            $dims = getimagesize($generatedPath);
            $this->assertIsArray($dims);
            $this->assertLessThanOrEqual(480, $dims[0]);
            $this->assertLessThanOrEqual(480, $dims[1]);

            // Subsequent request reuses cached file (same mtime)
            $mtimeBefore = File::lastModified($generatedPath);
            $response2 = $this->actingAs($user)->get("/storage/gedcom/thumbnails/{$filename}");
            $response2->assertOk();
            $this->assertSame($mtimeBefore, File::lastModified($generatedPath));
        } finally {
            File::delete($sourcePath);
            if ($generatedPath && File::exists($generatedPath)) {
                File::delete($generatedPath);
            }
        }
    }

    public function test_pdf_thumbnail_is_generated_on_the_fly_and_cached(): void
    {
        $mediaDir = storage_path('app/public/gedcom/media');
        File::ensureDirectoryExists($mediaDir);

        $filename = 'test_thumb_doc.pdf';
        $sourcePath = $mediaDir.'/'.$filename;

        // Minimal valid 1-page PDF
        $pdf = "%PDF-1.4\n"
            ."1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
            ."2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n"
            ."3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >> endobj\n"
            ."xref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n"
            ."trailer << /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF\n";
        File::put($sourcePath, $pdf);

        $user = User::factory()->create([
            'is_superuser' => true,
            'is_verified' => true,
        ]);

        $generatedPath = null;

        try {
            $response = $this->actingAs($user)->get("/storage/gedcom/thumbnails/{$filename}");
            $response->assertOk();
            $response->assertHeader('Content-Type', 'image/jpeg');

            $service = app(MediaThumbnailService::class);
            $generatedPath = $service->getOrGenerateThumbnail($sourcePath, $filename);
            $this->assertNotNull($generatedPath);
            $this->assertFileExists($generatedPath);
        } finally {
            File::delete($sourcePath);
            if ($generatedPath && File::exists($generatedPath)) {
                File::delete($generatedPath);
            }
        }
    }
}
