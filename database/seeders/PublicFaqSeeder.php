<?php

namespace Database\Seeders;

use App\Models\Faq;
use Illuminate\Database\Seeder;

/** Întrebările generale de pe pagina Proces. Idempotent: o întrebare existentă (același text) nu este atinsă, nici dacă a fost oprită. */
class PublicFaqSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('Întrebări frecvente: '.self::load().' adăugate.');
    }

    public static function load(): int
    {
        $rows = json_decode((string) file_get_contents(database_path('fixtures/content/faq-public.json')), true)['intrebari'] ?? [];
        $existing = Faq::all()->map(fn (Faq $f) => trim((string) $f->t('question', 'ro', false)))->flip();
        $position = (int) Faq::max('position');
        $created = 0;
        foreach ($rows as $row) {
            if (isset($existing[$row['q']])) {
                continue;
            }
            // approved_for_ai rămâne oprit: ce spune asistentul se aprobă separat, din panou
            Faq::create(['question' => ['ro' => $row['q']], 'answer' => ['ro' => '<p>'.e($row['a']).'</p>'], 'topic' => $row['tema'],
                'position' => ++$position, 'is_active' => true, 'approved_for_ai' => false]);
            $created++;
        }

        return $created;
    }
}
