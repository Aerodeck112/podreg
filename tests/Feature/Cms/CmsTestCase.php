<?php

namespace Tests\Feature\Cms;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\BaselineSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class CmsTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $editor;

    protected User $admin;

    protected User $translator;

    protected User $sales;

    protected string $diskRoot;

    protected function tearDown(): void
    {
        File::deleteDirectory($this->diskRoot);
        File::deleteDirectory($this->diskRoot.'-tmp');
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // own disk root per process: other agents' test runs call Storage::fake('public'), which wipes the shared fake directory
        $this->diskRoot = storage_path('framework/testing/disks/cms-public-'.getmypid());
        File::deleteDirectory($this->diskRoot);
        File::ensureDirectoryExists($this->diskRoot);
        config(['filesystems.disks.public.root' => $this->diskRoot, 'filesystems.disks.public.throw' => true]);
        Storage::forgetDisk('public');
        // same for Livewire's temporary uploads ("tmp-for-tests" is a shared directory that any other test process may wipe)
        File::ensureDirectoryExists($this->diskRoot.'-tmp');
        config(['filesystems.disks.tmp-for-tests' => ['driver' => 'local', 'root' => $this->diskRoot.'-tmp', 'throw' => false]]);
        Storage::forgetDisk('tmp-for-tests');
        $this->seed(BaselineSeeder::class);
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Test'])->fresh();
        $this->editor = User::factory()->create(['role' => 'editor', 'name' => 'Editor Test'])->fresh();
        $this->translator = User::factory()->create(['role' => 'translator', 'name' => 'Traducător Test'])->fresh();
        $this->sales = User::factory()->create(['role' => 'sales', 'name' => 'Vânzări Test'])->fresh();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** A real image file generated with GD (distinct content per call). */
    protected function image(string $name = 'foto.jpg', int $w = 1800, int $h = 1200): UploadedFile
    {
        static $n = 0;
        $n++;
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, ($n * 37) % 255, ($n * 91) % 255, ($n * 53) % 255));
        imagefilledellipse($img, intdiv($w, 2), intdiv($h, 2), intdiv($w, 3) + $n, intdiv($h, 3), imagecolorallocate($img, 255, 255, 255));
        ob_start();
        str_ends_with($name, '.png') ? imagepng($img) : imagejpeg($img, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** Minimal file that finfo detects as video/mp4 (ftyp box). */
    protected function fakeMp4(string $name = 'film.mp4'): UploadedFile
    {
        static $n = 0;
        $n++;

        return UploadedFile::fake()->createWithContent($name, "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41".str_repeat("\x00", 64).pack('N', $n))->mimeType('video/mp4');
    }

    protected function category(string $code = 'cabane-case'): Category
    {
        return Category::where('code', $code)->firstOrFail();
    }

    protected function item(array $attrs = []): CatalogItem
    {
        static $n = 0;
        $n++;

        return CatalogItem::create($attrs + [
            'category_id' => $this->category()->id, 'code' => 'model-test-'.$n, 'construction_type' => 'cabin', 'delivery_stage' => 'executed_project',
            'template' => 'premium_project', 'slug' => ['ro' => 'model-test-'.$n], 'title' => ['ro' => 'Model de test '.$n],
            'description' => ['ro' => '<p>Descriere de test.</p>'], 'price_display' => 'none', 'status' => 'draft', 'published_locales' => [],
        ]);
    }
}
