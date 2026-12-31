<?php

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/**
 * Avatar cu inițiale generat local (SVG într-un URI `data:`), fără nicio cerere către terți: providerul implicit al
 * Filament (ui-avatars.com) este blocat de CSP și ar trimite numele utilizatorilor unui serviciu extern.
 */
class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $name = trim((string) Filament::getNameForDefaultAvatar($record));
        $words = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = mb_strtoupper(implode('', array_map(fn (string $w) => mb_substr($w, 0, 1), array_slice($words, 0, 2)))) ?: '?';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#2D6548"/>'
            .'<text x="32" y="33" fill="#FFFFFF" font-family="system-ui,Segoe UI,Arial,sans-serif" font-size="26" font-weight="700" text-anchor="middle" dominant-baseline="central">'
            .htmlspecialchars($initials, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
