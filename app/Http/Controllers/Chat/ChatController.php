<?php

namespace App\Http\Controllers\Chat;

use App\Domain\Chat\ChatEngine;
use App\Domain\Chat\ChatSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/** Endpointul public al asistentului. Întoarce doar text, surse publice și starea transferului — nimic intern. */
class ChatController extends Controller
{
    public function message(Request $request, ChatEngine $engine): JsonResponse
    {
        $data = $request->validate([
            'token' => ['nullable', 'string', 'max:100'],
            'locale' => ['required', Rule::in(array_keys((array) config('podreg.locales')))],
            'page' => ['nullable', 'string', 'max:600'],
            'text' => ['nullable', 'string', 'max:2000'],
            'action' => ['nullable', Rule::in(['handoff_submit', 'handoff_cancel'])],
            'fields' => ['nullable', 'array'],
            'fields.name' => ['nullable', 'string', 'max:120'],
            'fields.phone' => ['nullable', 'string', 'max:40'],
            'fields.email' => ['nullable', 'string', 'max:190'],
            'fields.consent' => ['nullable', 'boolean'],
        ]);
        $locale = $data['locale'];
        $contact = ['phone' => config('podreg.company.phone'), 'phone_display' => config('podreg.company.phone_display')];

        if (! ChatSettings::enabled()) {
            return $this->json(['text' => trans('chat.error', ['phone' => $contact['phone_display']], $locale), 'sources' => [], 'answered' => false, 'handoff' => null, 'contact' => $contact], 503);
        }
        if (blank($data['text'] ?? null) && blank($data['action'] ?? null)) {
            return $this->json(['text' => trans('chat.empty', [], $locale), 'sources' => [], 'answered' => true, 'handoff' => null, 'contact' => $contact], 422);
        }

        try {
            [$conversation, $token] = $engine->conversation($data['token'] ?? null, $locale, $data['page'] ?? null);
            $fields = (array) ($data['fields'] ?? []);
            $fields['consent'] = $request->boolean('fields.consent');
            $reply = $engine->handle($conversation, (string) ($data['text'] ?? ''), $data['action'] ?? null, $fields);
        } catch (\Throwable $e) {
            Log::error('chat: '.$e->getMessage(), ['at' => $e->getFile().':'.$e->getLine()]);

            // contactul rămâne funcțional chiar dacă asistentul nu poate răspunde
            return $this->json(['token' => $data['token'] ?? null, 'text' => trans('chat.error', ['phone' => $contact['phone_display']], $locale), 'sources' => [], 'answered' => false, 'handoff' => null, 'contact' => $contact, 'error' => true]);
        }

        return $this->json([
            'token' => $token,
            'text' => $reply['text'],
            'sources' => $reply['sources'],
            'answered' => $reply['answered'],
            'handoff' => $reply['handoff'],
            'handoff_open' => $reply['handoff_open'] ?? null, // ofertă de transfer încă deschisă (răspunsul curent e unul normal)
            'lead_reference' => $reply['lead_reference'],
            'context' => $conversation->item && $conversation->item->isPublishedIn($locale) ? (string) $conversation->item->t('title', $locale) : null,
            'contact' => $contact,
        ]);
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
    }
}
