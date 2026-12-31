<?php

namespace App\Enums;

enum Role: string
{
    case Superadmin = 'superadmin'; // VITIM
    case Admin = 'admin';           // administrator PODREG
    case Sales = 'sales';
    case Finance = 'finance';
    case Editor = 'editor';
    case Translator = 'translator';

    public function label(): string
    {
        return match ($this) {
            self::Superadmin => 'Superadmin VITIM',
            self::Admin => 'Administrator PODREG',
            self::Sales => 'Vânzări',
            self::Finance => 'Financiar',
            self::Editor => 'Editor',
            self::Translator => 'Traducător',
        };
    }

    /** Minimal-privilege ability map. Abilities are checked via Gate (see AppServiceProvider). */
    public function abilities(): array
    {
        return match ($this) {
            self::Superadmin => ['*'],
            self::Admin => ['cms.*', 'crm.*', 'offers.*', 'offers.view_cost', 'shop.*', 'finance.view', 'settings.manage', 'users.manage', 'pricing.approve', 'export.leads', 'ai.manage',
                'ops.update', 'ops.backup', 'ops.audit', 'ops.system'], // fără ops.backup_download: descărcarea copiilor rămâne la superadmin
            self::Sales => ['crm.*', 'offers.*', 'shop.view', 'export.leads'],
            self::Finance => ['crm.view', 'shop.view', 'finance.*', 'offers.view', 'offers.view_cost'],
            self::Editor => ['cms.*'],
            self::Translator => ['cms.view', 'cms.translate'],
        };
    }

    public function can(string $ability): bool
    {
        foreach ($this->abilities() as $a) {
            if ($a === '*' || $a === $ability) {
                return true;
            }
            if (str_ends_with($a, '.*') && str_starts_with($ability, substr($a, 0, -1))) {
                // "x.*" grants x.anything except explicitly sensitive abilities
                if (in_array($ability, ['offers.view_cost', 'finance.confirm_payment', 'finance.bank_accounts'], true) && ! in_array($this, [self::Finance, self::Admin], true)) {
                    continue;
                }

                return true;
            }
        }

        return false;
    }
}
