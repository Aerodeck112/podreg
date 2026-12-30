<?php

namespace App\Http\Controllers\Crm;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Pricing\PricingService;
use App\Domain\Pricing\QuoteRecorder;
use App\Enums\ProjectStage;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Drop-in adapter for the legacy CRM endpoints used by the old WordPress plugins:
 *   POST /api/leads.php  {source,name,phone,email,location,sqm,project_stage,message,utm_*} → 201 {success,reference,lead_id}
 *   GET  /api/ping.php   → 200 {success,message,version}
 * Same fields, same JSON answers and status codes. Auth: `Authorization: Bearer <token>` or `X-Podreg-Token`,
 * compared in constant time against the SHA-256 kept in settings (the clear token is shown once, at generation).
 * Everything enters through LeadIntake; the configurator estimate comes from PricingService::quoteGeneric (rate stays private).
 */
class LegacyApiController extends Controller
{
    public const TOKEN_SETTING = 'crm.legacy_api_token_hash';

    private const WINDOW_SECONDS = 600; // identical payload within 10 minutes = same request (plugin retry / double submit)

    public function ping(Request $request): JsonResponse
    {
        if (! $this->authorized($request)) {
            return $this->out(401, ['success' => false, 'message' => 'Token API invalid sau lipsa.']);
        }
        try {
            DB::select('select 1');

            return $this->out(200, ['success' => true, 'message' => 'Conexiunea cu PODREG CRM functioneaza.', 'version' => config('podreg.version')]);
        } catch (Throwable $e) {
            Log::error('legacy_api.ping', ['error' => $e->getMessage()]);

            return $this->out(500, ['success' => false, 'message' => 'CRM sau baza de date nu raspunde.']);
        }
    }

    public function leads(Request $request, LeadIntake $intake, PricingService $pricing, QuoteRecorder $recorder): JsonResponse
    {
        try {
            if (! $request->isMethod('POST')) {
                return $this->out(405, ['success' => false, 'message' => 'Method not allowed']);
            }
            if (! $this->authorized($request)) {
                return $this->out(401, ['success' => false, 'message' => 'Token API invalid sau lipsa.']);
            }
            $data = json_decode($request->getContent(), true);
            if (! is_array($data)) {
                return $this->out(400, ['success' => false, 'message' => 'JSON invalid']);
            }

            $str = fn (string $k, int $max = 190) => mb_substr(trim(strip_tags((string) (is_scalar($data[$k] ?? null) ? $data[$k] : ''))), 0, $max);
            $source = preg_replace('/[^a-z0-9_-]/i', '', strtolower($str('source', 60))) ?: 'website';
            $name = $str('name');
            $phone = $str('phone', 80);
            $email = $str('email');
            $location = $str('location');
            $stage = $str('project_stage', 255);
            $message = $str('message', 5000);
            $sqmRaw = is_scalar($data['sqm'] ?? null) ? str_replace(',', '.', trim((string) $data['sqm'])) : '';
            $sqm = preg_match('/^\d{1,5}(\.\d{1,2})?$/', $sqmRaw) && (float) $sqmRaw > 0 ? $sqmRaw : null;

            if (mb_strlen($name) < 2 || strlen(preg_replace('/\D/', '', $phone)) < 7) {
                return $this->out(422, ['success' => false, 'message' => 'Nume sau telefon invalid']);
            }
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $this->out(422, ['success' => false, 'message' => 'Email invalid']);
            }

            $utm = array_filter(['utm_source' => $str('utm_source'), 'utm_medium' => $str('utm_medium'), 'utm_campaign' => $str('utm_campaign')]);
            $fingerprint = hash('sha256', json_encode([$source, mb_strtolower($name), preg_replace('/\D/', '', $phone), mb_strtolower($email), mb_strtolower($location), $sqm, $stage, $message, $utm]));
            $bucket = intdiv(now()->timestamp, self::WINDOW_SECONDS);
            $key = fn (int $b) => 'legacy:'.substr($fingerprint, 0, 48).':'.$b;
            // a retry that crosses the bucket boundary still maps to the first request
            $previous = Lead::where('idempotency_key', $key($bucket - 1))->where('created_at', '>=', now()->subSeconds(self::WINDOW_SECONDS))->first();
            if ($previous) {
                return $this->out(201, ['success' => true, 'reference' => $previous->reference, 'lead_id' => $previous->id]);
            }

            $quoteId = null;
            if ($source === 'configurator' && $sqm !== null) {
                try {
                    $quoteId = $recorder->record($pricing->quoteGeneric($sqm, 'ro'), null, 'ro')->id;
                } catch (ValidationException) {
                    $quoteId = null; // outside 10–300 m²: request is kept, no automatic estimate
                }
            }

            $lead = $intake->submit(new LeadSubmission(
                source: $source,
                name: $name,
                email: $email ?: null,
                phone: $phone,
                location: $location ?: null,
                message: $message ?: null,
                quoteId: $quoteId,
                sqm: $sqm,
                projectStage: $stage !== '' ? (ProjectStage::fromLegacyLabel($stage)?->value ?? (ProjectStage::tryFrom($stage)?->value ?? mb_substr($stage, 0, 40))) : null,
                locale: 'ro',
                pageUrl: $str('page_url', 1000) ?: null,
                utm: $utm,
                privacyAcknowledged: false, // the legacy plugin does not transmit the consent; nothing is assumed
                idempotencyKey: $key($bucket),
                notifyClient: $source === 'configurator', // legacy behaviour: only the configurator e-mailed the client
            ));

            return $this->out(201, ['success' => true, 'reference' => $lead->reference, 'lead_id' => $lead->id]);
        } catch (Throwable $e) {
            Log::error('legacy_api.leads', ['error' => $e->getMessage()]);

            return $this->out(500, ['success' => false, 'message' => 'Eroare interna CRM. Verifica error_log sau contacteaza administratorul.', 'error_code' => 'CRM_API_500']);
        }
    }

    private function authorized(Request $request): bool
    {
        $token = (string) $request->header('X-Podreg-Token', '');
        $auth = (string) $request->header('Authorization', '');
        if (str_starts_with($auth, 'Bearer ')) {
            $token = substr($auth, 7);
        }
        $expected = (string) Settings::get(self::TOKEN_SETTING, '');

        return $expected !== '' && $token !== '' && hash_equals($expected, hash('sha256', $token));
    }

    private function out(int $code, array $data): JsonResponse
    {
        return response()->json($data, $code, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Generate / rotate the token. Returns the clear token ONCE; only its hash is stored. */
    public static function rotateToken(): string
    {
        $token = bin2hex(random_bytes(32));
        Settings::set(self::TOKEN_SETTING, hash('sha256', $token), 'crm', true);

        return $token;
    }
}
