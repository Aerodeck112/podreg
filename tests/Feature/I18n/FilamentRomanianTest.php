<?php

namespace Tests\Feature\I18n;

use App\Filament\Support\InitialsAvatarProvider;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Tests\TestCase;

/** QA m2 + m3: panoul de administrare nu arată chei netraduse în română și nu încarcă avatare de la terți. */
class FilamentRomanianTest extends TestCase
{
    private const NAMESPACES = ['filament' => 'filament-panels', 'forms' => 'filament-forms', 'infolists' => 'filament-infolists', 'notifications' => 'filament-notifications',
        'query-builder' => 'filament-query-builder', 'schemas' => 'filament-schemas', 'support' => 'filament', 'tables' => 'filament-tables', 'widgets' => 'filament-widgets', 'actions' => 'filament-actions'];

    public function test_every_filament_key_has_a_romanian_translation(): void
    {
        $missing = [];
        $checked = 0;
        foreach (self::NAMESPACES as $package => $namespace) {
            $en = base_path("vendor/filament/{$package}/resources/lang/en");
            if (! is_dir($en)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($en, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $group = str_replace('.php', '', substr($file->getPathname(), strlen($en) + 1));
                foreach (array_keys(Arr::dot(require $file->getPathname())) as $key) {
                    $id = "{$namespace}::{$group}.{$key}";
                    $checked++;
                    if (! trans()->hasForLocale($id, 'ro')) {
                        $missing[] = $id;
                    }
                }
            }
        }
        $this->assertGreaterThan(900, $checked);
        $this->assertSame([], $missing, 'Chei Filament fără traducere RO (completează lang/vendor/<pachet>/ro)');
        $this->assertSame('Sari la conținut', trans('filament-panels::layout.skip_to_content.label', [], 'ro'));
        $this->assertSame('3 rezultate', trans_choice('filament-tables::table.result_count', 3, [], 'ro'));
        $this->assertSame('Se încarcă…', trans('filament-tables::table.loading', [], 'ro'));
    }

    public function test_admin_avatar_is_generated_locally_with_initials(): void
    {
        $url = (new InitialsAvatarProvider)->get(new User(['name' => 'Ștefan Brânză', 'email' => 's@example.test']));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $url);
        $svg = base64_decode(substr($url, strlen('data:image/svg+xml;base64,')));
        $this->assertStringContainsString('>ȘB</text>', $svg);
        $this->assertStringNotContainsString('http', str_replace('http://www.w3.org/2000/svg', '', $svg));
        $this->assertSame(InitialsAvatarProvider::class, Filament::getPanel('admin')->getDefaultAvatarProvider());
    }
}
