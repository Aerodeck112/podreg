<?php

namespace App\Domain\Chat;

use App\Models\CatalogItem;
use App\Models\Faq;

/**
 * Importă propunerile din database/fixtures/content/faq.json în resursa existentă „Întrebări frecvente”,
 * ca NEAPROBATE (approved_for_ai = false) și neafișate pe site. Aprobarea se face de un om, întrebare cu întrebare.
 * Idempotent: o întrebare deja existentă (același text în română) nu este atinsă.
 */
class FaqImporter
{
    public function path(): string
    {
        return database_path('fixtures/content/faq.json');
    }

    /** @return array{created:int, skipped:int} */
    public function import(): array
    {
        $data = is_file($this->path()) ? json_decode((string) file_get_contents($this->path()), true) : null;
        $created = $skipped = 0;
        $position = (int) Faq::max('position');
        $existing = Faq::all()->map(fn (Faq $f) => trim((string) $f->t('question', 'ro', false)))->filter()->flip();
        foreach ((array) ($data['intrebari'] ?? []) as $row) {
            $q = trim((string) ($row['intrebare']['ro'] ?? ''));
            $a = trim((string) ($row['raspuns']['ro'] ?? ''));
            if ($q === '' || $a === '' || isset($existing[$q])) {
                $skipped++;

                continue;
            }
            $item = filled($row['model'] ?? null) ? CatalogItem::where('code', $row['model'])->first() : null;
            $question = $answer = [];
            foreach (['ro', 'en', 'fr', 'bg'] as $l) {
                if (filled($row['intrebare'][$l] ?? null) && filled($row['raspuns'][$l] ?? null)) {
                    $question[$l] = trim((string) $row['intrebare'][$l]);
                    $answer[$l] = '<p>'.e(trim((string) $row['raspuns'][$l])).'</p>';
                }
            }
            Faq::create([
                'question' => $question, 'answer' => $answer, 'topic' => mb_substr((string) ($row['categorie'] ?? ''), 0, 60) ?: null,
                'subject_type' => $item?->getMorphClass(), 'subject_id' => $item?->id,
                'position' => ++$position, 'is_active' => false, 'approved_for_ai' => false,
            ]);
            $existing[$q] = true;
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }
}
