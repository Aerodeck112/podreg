<?php

namespace App\Console\Commands\Seo;

use App\Domain\Google\SearchConsole;
use App\Domain\Google\SearchConsoleException;
use Illuminate\Console\Command;

class SearchConsoleCommand extends Command
{
    protected $signature = 'seo:search-console';

    protected $description = 'Actualizează raportul Google Search Console afișat în panou.';

    public function handle(SearchConsole $console): int
    {
        if (! SearchConsole::connected()) {
            $this->info('Search Console nu este conectat; nimic de făcut.');

            return self::SUCCESS;
        }
        try {
            $r = $console->refresh();
        } catch (SearchConsoleException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Raport actualizat: {$r['total']['clicks']} clicuri, {$r['total']['impressions']} afișări ({$r['from']} – {$r['to']}).");

        return self::SUCCESS;
    }
}
