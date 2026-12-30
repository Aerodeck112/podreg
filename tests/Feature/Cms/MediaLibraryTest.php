<?php

namespace Tests\Feature\Cms;

use App\Domain\Cms\MediaLibrary;
use App\Filament\Resources\Cms\Media\Pages\ManageMedia;
use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class MediaLibraryTest extends CmsTestCase
{
    private function library(): MediaLibrary
    {
        return app(MediaLibrary::class);
    }

    public function test_image_is_stored_with_hash_dimensions_and_responsive_variants_without_upscaling(): void
    {
        $big = $this->library()->store($this->image('Cabană Mare.jpg', 2000, 1000), ['alt' => ['ro' => 'Cabană']]);
        $this->assertSame('public', $big->disk);
        $this->assertMatchesRegularExpression('#^media/\d{4}/\d{2}/[0-9a-f]{12}-cabana-mare\.jpg$#', $big->path);
        $this->assertSame('image', $big->kind);
        $this->assertSame('image/jpeg', $big->mime);
        $this->assertSame([2000, 1000], [$big->width, $big->height]);
        $this->assertSame(64, strlen($big->sha256));
        $this->assertSame('Cabană', $big->t('alt', 'ro'));
        $this->assertSame(MediaLibrary::webpSupported() ? ['480', 'webp_480', '960', 'webp_960', '1600', 'webp_1600'] : ['480', '960', '1600'], array_map('strval', array_keys($big->variants)));
        foreach ($big->variants as $key => $path) {
            Storage::disk('public')->assertExists($path);
            [$w, $h] = getimagesize(Storage::disk('public')->path($path));
            $this->assertSame((int) str_replace('webp_', '', (string) $key), $w);
            $this->assertSame((int) round($w / 2), $h, 'aspect ratio kept');
        }
        $this->assertStringContainsString('960w', $big->srcset());
        $this->assertStringContainsString('.webp 480w', $big->srcset(webp: true));

        // 700 px wide: only the 480 variant (never upscaled to 960/1600)
        $small = $this->library()->store($this->image('mic.png', 700, 500));
        $this->assertSame(['480', 'webp_480'], array_map('strval', array_keys($small->variants)));
        $tiny = $this->library()->store($this->image('minuscul.jpg', 300, 200));
        $this->assertNull($tiny->variants);
    }

    public function test_identical_files_are_deduplicated_by_sha256(): void
    {
        $file = $this->image('aceeasi.jpg', 640, 480);
        $copy = UploadedFile::fake()->createWithContent('alt-nume.jpg', file_get_contents($file->getRealPath()));
        $first = $this->library()->store($file);
        $second = $this->library()->store($copy);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Media::count());
    }

    public function test_real_file_type_is_checked_not_the_extension(): void
    {
        $php = UploadedFile::fake()->createWithContent('poza.jpg', '<?php echo "hacked"; ?>');
        $svg = UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $html = UploadedFile::fake()->createWithContent('plan.pdf', '<html><script>alert(1)</script></html>');
        foreach ([$php, $svg, $html] as $file) {
            try {
                $this->library()->store($file);
                $this->fail('must reject '.$file->getClientOriginalName());
            } catch (ValidationException $e) {
                $this->assertStringContainsString('nepermis', collect($e->errors())->flatten()->first());
            }
        }
        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_size_limit_is_enforced(): void
    {
        config(['cms.media.max_bytes.image' => 1024]);
        $this->expectException(ValidationException::class);
        $this->library()->store($this->image('mare.jpg', 800, 600));
    }

    public function test_video_and_pdf_are_accepted_and_a_poster_must_be_an_image(): void
    {
        $video = $this->library()->store($this->fakeMp4());
        $this->assertSame(['video', 'video/mp4', null], [$video->kind, $video->mime, $video->variants]);
        $this->assertStringEndsWith('.mp4', $video->path);
        $pdf = $this->library()->store(UploadedFile::fake()->createWithContent('plan parter.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n"));
        $this->assertSame(['pdf', 'application/pdf'], [$pdf->kind, $pdf->mime]);

        $poster = $this->library()->store($this->image('poster.jpg', 640, 360));
        $this->library()->setPoster($video, $poster);
        $this->assertSame($poster->id, $video->fresh()->poster_media_id);
        $this->expectException(ValidationException::class);
        $this->library()->setPoster($video, $pdf);
    }

    public function test_exif_orientation_is_applied(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('ext-exif missing');
        }
        // landscape 800×400 JPEG flagged "rotate 90° CW" (orientation 6) must be stored upright: 400×800
        $source = $this->image('rotita.jpg', 800, 400);
        $jpeg = file_get_contents($source->getRealPath());
        $tiff = "II*\x00\x08\x00\x00\x00"."\x01\x00"."\x12\x01\x03\x00\x01\x00\x00\x00\x06\x00\x00\x00"."\x00\x00\x00\x00";
        $app1 = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\x00\x00".$tiff;
        $file = UploadedFile::fake()->createWithContent('rotita.jpg', substr($jpeg, 0, 2).$app1.substr($jpeg, 2));
        $this->assertSame(6, exif_read_data($file->getRealPath())['Orientation']);

        $media = $this->library()->store($file);
        $this->assertSame([400, 800], [$media->width, $media->height]);
        [$w, $h] = getimagesize(Storage::disk('public')->path($media->path));
        $this->assertSame([400, 800], [$w, $h]);
        [$vw, $vh] = getimagesize(Storage::disk('public')->path($media->variants['480'] ?? $media->path));
        $this->assertLessThan($vh, $vw, 'variants are upright too');
    }

    public function test_replace_keeps_id_and_usages_and_delete_is_refused_while_used(): void
    {
        $item = $this->item();
        $media = $this->library()->store($this->image('veche.jpg', 1200, 800), ['alt' => ['ro' => 'Text păstrat']]);
        $this->library()->attach($item, $media, 'exterior');
        $this->library()->attach($item, $media, 'exterior'); // idempotent
        $oldFiles = $this->library()->filePaths($media);

        $replaced = $this->library()->replace($media, $this->image('noua.png', 1000, 1000));
        $this->assertSame($media->id, $replaced->id);
        $this->assertSame('image/png', $replaced->mime);
        $this->assertSame([1000, 1000], [$replaced->width, $replaced->height]);
        $this->assertSame('Text păstrat', $replaced->t('alt', 'ro'));
        foreach ($oldFiles as $path) {
            Storage::disk('public')->assertMissing($path);
        }
        Storage::disk('public')->assertExists($replaced->path);
        $this->assertSame([['type' => 'Model', 'id' => $item->id, 'label' => $item->t('title', 'ro'), 'where' => 'Exterior']], $this->library()->usages($replaced));

        try {
            $this->library()->replace($replaced, $this->fakeMp4());
            $this->fail('cannot replace an image with a video');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        try {
            $this->library()->delete($replaced);
            $this->fail('used media must not be deletable');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        $this->library()->syncCollection($item, 'exterior', []);
        $this->library()->delete($replaced->fresh());
        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_library_screen_upload_search_details_and_translator_limits(): void
    {
        $this->actingAs($this->editor);
        Livewire::test(ManageMedia::class)
            ->callAction('upload', ['files' => [$this->image('fatada-sud.jpg', 900, 600), $this->image('living.jpg', 900, 600)], 'rights_note' => 'Foto PODREG', 'is_authentic' => true])
            ->assertHasNoActionErrors();
        $this->assertSame(2, Media::count());
        $fatada = Media::where('original_name', 'fatada-sud.jpg')->firstOrFail();
        $living = Media::where('original_name', 'living.jpg')->firstOrFail();
        $this->assertSame('Foto PODREG', $fatada->rights_note);
        $this->assertTrue($fatada->is_authentic);

        Livewire::test(ManageMedia::class)
            ->searchTable('fatada')->assertCanSeeTableRecords([$fatada])->assertCanNotSeeTableRecords([$living])
            ->searchTable(null)
            ->callTableAction('details', $fatada, data: [
                'alt' => ['ro' => 'Fațada sudică a cabanei', 'en' => 'South façade'], 'caption' => ['ro' => 'Vara 2025'],
                'focal' => ['x' => 0.25, 'y' => 0.8], 'rights_note' => 'Foto PODREG 2025', 'is_authentic' => false,
            ])->assertHasNoTableActionErrors()
            ->filterTable('no_alt')->assertCanSeeTableRecords([$living])->assertCanNotSeeTableRecords([$fatada]);
        $fatada->refresh();
        $this->assertSame(['ro' => 'Fațada sudică a cabanei', 'en' => 'South façade'], $fatada->alt);
        $this->assertSame([0.25, 0.8], [$fatada->focal_x, $fatada->focal_y]);
        $this->assertFalse($fatada->is_authentic);

        // translator: may translate alt, nothing else
        $this->actingAs($this->translator);
        Livewire::test(ManageMedia::class)
            ->assertActionHidden('upload')
            ->assertTableActionHidden('delete', $fatada)
            ->callTableAction('details', $fatada, data: ['alt' => ['ro' => 'Schimbat', 'fr' => 'Façade sud'], 'is_authentic' => true, 'rights_note' => 'x']);
        $fatada->refresh();
        $this->assertSame('Fațada sudică a cabanei', $fatada->alt['ro']);
        $this->assertSame('Façade sud', $fatada->alt['fr']);
        $this->assertFalse($fatada->is_authentic);
        $this->assertSame('Foto PODREG 2025', $fatada->rights_note);
    }
}
