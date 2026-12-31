<?php

namespace Tests\Feature\Crm\Concerns;

use App\Domain\Offers\OfferBuilder;
use App\Domain\Offers\OfferTotals;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\User;
use Database\Factories\LeadFactory;
use Database\Factories\OfferFactory;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

trait BuildsCrm
{
    /**
     * Like Storage::fake(), but in a directory owned by this PHP process: several agents/CI jobs run the suite at the
     * same time from the same checkout, and the shared fake directory would be wiped under a running test.
     */
    protected function isolatedDisk(string $disk = 'local'): void
    {
        $root = storage_path('framework/testing/disks/crm-'.getmypid().'/'.$disk);
        (new Filesystem)->cleanDirectory($root);
        Storage::set($disk, Storage::createLocalDriver(['root' => $root, 'throw' => false]));
        $this->beforeApplicationDestroyed(fn () => (new Filesystem)->deleteDirectory(dirname($root)));
    }

    protected function staff(string $role = 'sales', array $over = []): User
    {
        return User::factory()->create($over + ['role' => $role, 'is_active' => true]);
    }

    protected function lead(array $over = []): Lead
    {
        return LeadFactory::new()->create($over + ['name' => 'Ștefan Brânză', 'email' => 'stefan@example.test', 'location' => 'Târgu Mureș']);
    }

    /**
     * @param  array<int,array<string,mixed>>  $lines  [description, qty, unit_price_minor, is_optional?, is_selected?, chapter?, code?, unit?, cost_minor?]
     */
    protected function offer(array $lines, array $attrs = [], ?Lead $lead = null): Offer
    {
        $offer = OfferFactory::new()->create($attrs + ['lead_id' => ($lead ?? $this->lead())->id]);
        foreach ($lines as $i => $l) {
            $offer->items()->create(app(OfferBuilder::class)->lineAttributes($l, $i + 1));
        }

        return app(OfferTotals::class)->recalculate($offer)->fresh();
    }

    protected function standardLines(): array
    {
        return [
            ['chapter' => 'Structură', 'code' => 'ST-01', 'description' => 'Pereți exteriori din lemn masiv 20 cm', 'unit' => 'm²', 'qty' => '12.500', 'unit_price_minor' => 19999, 'cost_minor' => 12000],
            ['chapter' => 'Structură', 'code' => 'ST-02', 'description' => 'Șarpantă și învelitoare', 'unit' => 'buc', 'qty' => '1', 'unit_price_minor' => 1000000, 'cost_minor' => 700000],
            ['chapter' => 'Opțiuni', 'code' => 'OP-01', 'description' => 'Terasă acoperită', 'unit' => 'buc', 'qty' => '1', 'unit_price_minor' => 300000, 'is_optional' => true, 'is_selected' => false],
            ['chapter' => 'Opțiuni', 'code' => 'OP-02', 'description' => 'Tâmplărie triplu vitraj', 'unit' => 'set', 'qty' => '2', 'unit_price_minor' => 125050, 'is_optional' => true, 'is_selected' => true],
        ];
    }

    protected function pdfText(string $bytes): string
    {
        $f = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($f, $bytes);
        $out = shell_exec('pdftotext -layout -enc UTF-8 '.escapeshellarg($f).' - 2>/dev/null');
        @unlink($f);

        return (string) $out;
    }

    protected function pdfPages(string $bytes): int
    {
        $f = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($f, $bytes);
        $info = (string) shell_exec('pdfinfo '.escapeshellarg($f).' 2>/dev/null');
        @unlink($f);

        return preg_match('/Pages:\s+(\d+)/', $info, $m) ? (int) $m[1] : preg_match_all('/\/Type\s*\/Page\b/', $bytes);
    }
}
