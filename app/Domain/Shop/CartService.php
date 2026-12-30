<?php

namespace App\Domain\Shop;

use App\Domain\Crm\LeadSubmission;
use App\Models\Shop\Cart;
use App\Models\Shop\CartItem;
use App\Models\Shop\Sku;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/** Coș anonim identificat printr-un token din cookie (în DB stă doar hash-ul). Fără date personale până la checkout. */
class CartService
{
    public const COOKIE = 'podreg_cart';

    public const AB_COOKIE = 'podreg_ab_t22';

    private ?Cart $resolved = null;

    public function current(Request $request): ?Cart
    {
        if ($this->resolved) {
            return $this->resolved;
        }
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || strlen($token) < 30) {
            return null;
        }

        return $this->resolved = Cart::where('token_hash', hash('sha256', $token))->whereIn('status', ['open', 'awaiting_logistics'])->first();
    }

    public function getOrCreate(Request $request): Cart
    {
        if ($cart = $this->current($request)) {
            return $cart;
        }
        $token = Str::random(48);
        $cart = Cart::create([
            'token_hash' => hash('sha256', $token), 'status' => 'open', 'locale' => app()->getLocale(),
            'ab_variant' => self::variant($request), 'utm' => self::utm($request) ?: null, 'last_activity_at' => now(),
        ]);
        $this->attachCookie($token);

        return $this->resolved = $cart;
    }

    public function add(Cart $cart, Sku $sku, int $qty, ?string $priceHash): CartItem
    {
        $qty = max(1, min($qty, (int) config('podreg.shop.max_qty', 1)));
        $item = CartItem::updateOrCreate(['cart_id' => $cart->id, 'sku_id' => $sku->id], ['qty' => $qty, 'price_hash' => $priceHash]);
        $cart->forceFill(['last_activity_at' => now()])->save();

        return $item;
    }

    public function clear(Cart $cart): void
    {
        $cart->items()->delete();
    }

    /** Token de reluare determinist (HMAC), valabil 30 de zile; în DB doar hash-ul. */
    public function issueResumeToken(Cart $cart): string
    {
        $expires = now()->addDays(30)->startOfMinute();
        $token = $this->resumeToken($cart->id, $expires->timestamp);
        $cart->forceFill(['resume_token_hash' => hash('sha256', $token), 'resume_expires_at' => $expires])->save();

        return $token;
    }

    public function resumeUrl(Cart $cart): ?string
    {
        if (! $cart->resume_token_hash || ! $cart->resume_expires_at) {
            return null;
        }
        $token = $this->resumeToken($cart->id, $cart->resume_expires_at->timestamp);

        return hash('sha256', $token) === $cart->resume_token_hash ? ShopUrl::abs('tiny-house-22/reluare/'.$token.'/', $cart->locale) : null;
    }

    /** Reia coșul pe dispozitivul curent: rotește tokenul din cookie. */
    public function resume(string $token): ?Cart
    {
        if (! preg_match('/^[A-Za-z0-9_-]{30,64}$/', $token)) {
            return null;
        }
        $cart = Cart::where('resume_token_hash', hash('sha256', $token))->where('resume_expires_at', '>', now())
            ->whereIn('status', ['open', 'awaiting_logistics', 'abandoned'])->first();
        if (! $cart) {
            return null;
        }
        $new = Str::random(48);
        $cart->forceFill(['token_hash' => hash('sha256', $new), 'status' => 'open', 'last_activity_at' => now()])->save();
        $this->attachCookie($new);

        return $this->resolved = $cart;
    }

    public static function variant(Request $request): ?string
    {
        $v = $request->cookie(self::AB_COOKIE) ?? ($_COOKIE[self::AB_COOKIE] ?? null);

        return in_array($v, ['popup', 'card'], true) ? $v : null;
    }

    public static function utm(Request $request): array
    {
        $raw = $request->cookie('podreg_utm') ?? ($_COOKIE['podreg_utm'] ?? null);
        $fromCookie = is_string($raw) ? (json_decode($raw, true) ?: []) : [];

        return LeadSubmission::cleanUtm(array_merge(is_array($fromCookie) ? $fromCookie : [], $request->query()));
    }

    private function resumeToken(int $cartId, int $expiresTs): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'cart|'.$cartId.'|'.$expiresTs, (string) config('app.key'), true)), '+/', '-_'), '=');
    }

    private function attachCookie(string $token): void
    {
        Cookie::queue(Cookie::make(self::COOKIE, $token, 60 * 24 * 30, '/', null, request()->isSecure(), true, false, 'lax'));
    }
}
