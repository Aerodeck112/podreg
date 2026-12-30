<?php

namespace App\Http\Controllers\Ops;

use App\Domain\Ops\Backup\BackupService;
use App\Domain\Ops\Security\Audit;
use App\Domain\Ops\Security\OpsAccess;
use App\Domain\Ops\Security\Reauth;
use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Descărcarea unui backup: doar superadmin, cu 2FA activ și parolă reconfirmată recent. Fiecare descărcare intră în audit. */
class BackupDownloadController extends Controller
{
    public function __invoke(string $id, string $file, BackupService $backups): BinaryFileResponse
    {
        abort_unless(OpsAccess::can('backup_download'), 403);
        abort_unless(OpsAccess::hasTwoFactor(), 403, 'Activează autentificarea în doi pași.');
        abort_unless(Reauth::isFresh(), 403, 'Confirmă din nou parola în pagina Backup.');
        abort_unless(in_array($file, ['db.jsonl.gz', 'storage.zip'], true), 404);

        $meta = $backups->find($id);
        $path = $meta ? $meta['path'].'/'.$file : null;
        abort_unless($path && is_file($path), 404);

        Audit::log('backup.downloaded', null, null, ['backup' => $id, 'file' => $file]);

        return response()->download($path, "podreg-backup-{$id}-{$file}", ['Cache-Control' => 'no-store, private']);
    }
}
