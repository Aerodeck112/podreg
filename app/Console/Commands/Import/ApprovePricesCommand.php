<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Wp\ConfirmedPrices;
use App\Domain\Import\Wp\OwnerDecisions;
use App\Models\CatalogItem;
use App\Models\Price;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ApprovePricesCommand extends Command
{
    protected $signature = 'podreg:import:approve-prices {--dry-run : Afișează ce s-ar aproba, fără a salva}';

    protected $description = 'Aprobă prețurile importate de pe site conform deciziei proprietarului (valorile de pe site, separator de mii). Idempotent; nu atinge prețurile introduse de om.';

    public function handle(ConfirmedPrices $confirmed): int
    {
        $this->line(OwnerDecisions::PRICE_CONFIRMATION);
        DB::beginTransaction();
        $approved = $shown = 0;
        foreach (Price::where('priceable_type', (new CatalogItem)->getMorphClass())->whereNotNull('raw_source_value')->where('source', 'like', 'http%')->where('approval_status', 'draft')->orderBy('id')->get() as $price) {
            if ($confirmed->approve($price)) {
                $approved++;
            } else {
                $this->warn("Rămâne neaprobat (cere confirmare): „{$price->raw_source_value}” — {$price->source} — {$price->ambiguity}");
            }
        }
        // modelele cu preț de import aprobat și neatinse de un om: afișare normală + deviz rapid
        foreach (Price::where('priceable_type', (new CatalogItem)->getMorphClass())->where('source', 'like', 'http%')->where('approval_status', 'approved')->where('is_public', true)->pluck('priceable_id')->unique() as $itemId) {
            $item = CatalogItem::find($itemId);
            $shown += $item && $confirmed->showOn($item) ? 1 : 0;
        }
        $rows = Price::where('priceable_type', (new CatalogItem)->getMorphClass())->whereNotNull('raw_source_value')->where('source', 'like', 'http%')->orderBy('source')->get()
            ->map(fn (Price $p) => [(string) parse_url((string) $p->source, PHP_URL_PATH), $p->raw_source_value, $p->amount_minor !== null ? number_format($p->amount_minor / 100, 2, ',', '.').' '.$p->currency : '—',
                ($p->is_from ? 'de la; ' : '').$p->vat_mode.($p->vat_rate_bp ? ' ('.($p->vat_rate_bp / 100).'%)' : ''), $p->approval_status])->all();
        $this->table(['Pagină', 'Pe site', 'Sumă interpretată', 'Formulare / TVA', 'Stare'], $rows);
        $this->info("Aprobate acum: $approved; modele cu afișarea prețului și devizul rapid activate: $shown.");
        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn('DRY-RUN: nicio modificare salvată.');
        } else {
            DB::commit();
        }

        return self::SUCCESS;
    }
}
