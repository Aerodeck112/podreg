<?php
/**
 * Șablonul installerului (PHP simplu: rulează înainte ca Laravel/Blade să poată porni).
 * Variabile: $page (locked|insecure|no-secret|csrf|login|wizard|done), $e (escape), restul din InstallerHttp.
 */
$labels = ['requirements' => 'Verificări', 'config' => 'Configurare', 'migrate' => 'Bază de date', 'admin' => 'Administrator', 'finish' => 'Finalizare'];
$old = $old ?? [];
$errors = $errors ?? [];
$field = function (string $name, string $label, string $type = 'text', string $default = '', string $hint = '', bool $required = true) use ($e, $old, $errors) {
    $value = $type === 'password' ? '' : ($old[$name] ?? $default);
    $err = $errors[$name] ?? null;
    echo '<label for="'.$e($name).'">'.$e($label).'</label>';
    echo '<input id="'.$e($name).'" name="'.$e($name).'" type="'.$e($type).'" value="'.$e($value).'"'.($required ? ' required' : '').($type === 'password' ? ' autocomplete="new-password"' : ' autocomplete="off"').($err ? ' aria-invalid="true" aria-describedby="'.$e($name).'-err"' : '').'>';
    if ($hint) {
        echo '<p class="hint">'.$e($hint).'</p>';
    }
    if ($err) {
        echo '<p class="err" id="'.$e($name).'-err">'.$e($err).'</p>';
    }
};
$token = fn () => '<input type="hidden" name="_token" value="'.$e($csrf ?? '').'">';
?>
<!doctype html>
<html lang="ro">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Instalare PODREG</title>
<style>
:root{color-scheme:light;--g:#2D6548;--bg:#f6f4ef;--b:#d9d4c7;--t:#1f2a24;--r:#a12622}
*{box-sizing:border-box}body{margin:0;font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--t)}
main{max-width:46rem;margin:0 auto;padding:1.5rem 1rem 4rem}h1{font-size:1.5rem;margin:.5rem 0 1rem}h2{font-size:1.15rem;margin:1.5rem 0 .5rem}
.card{background:#fff;border:1px solid var(--b);border-radius:.6rem;padding:1.1rem 1.2rem;margin:1rem 0}
ol.steps{display:flex;flex-wrap:wrap;gap:.4rem;list-style:none;padding:0;margin:0 0 1rem}ol.steps li{padding:.25rem .7rem;border-radius:2rem;border:1px solid var(--b);font-size:.85rem;background:#fff}
ol.steps li.done{background:#e3efe8;border-color:#9fc3ae}ol.steps li.now{background:var(--g);color:#fff;border-color:var(--g)}
label{display:block;font-weight:600;margin:.9rem 0 .25rem}input,select{width:100%;padding:.6rem .7rem;border:1px solid #8b8f8a;border-radius:.4rem;font:inherit;background:#fff;color:inherit}
input:focus,select:focus,button:focus{outline:3px solid #7fb39a;outline-offset:1px}.hint{font-size:.85rem;color:#4c5a52;margin:.2rem 0 0}.err{font-size:.9rem;color:var(--r);margin:.2rem 0 0;font-weight:600}
button{margin-top:1.1rem;padding:.7rem 1.2rem;border:0;border-radius:.4rem;background:var(--g);color:#fff;font:inherit;font-weight:600;cursor:pointer}button.secondary{background:#fff;color:var(--g);border:1px solid var(--g)}
.alert{padding:.8rem 1rem;border-radius:.4rem;margin:1rem 0;border:1px solid}.alert.bad{background:#fbeceb;border-color:#e2a6a3;color:#6d1714}.alert.good{background:#e3efe8;border-color:#9fc3ae}
table{width:100%;border-collapse:collapse}td{padding:.4rem .3rem;border-bottom:1px solid #eee;vertical-align:top}td.s{width:5.5rem;font-weight:700}.ok{color:#1d6b43}.no{color:var(--r)}.warn{color:#8a5a00}
code,pre{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:.85rem}pre{background:#1f2a24;color:#e8efe9;padding:.8rem;border-radius:.4rem;overflow:auto;white-space:pre-wrap;word-break:break-all}
.grid{display:grid;gap:0 1rem;grid-template-columns:1fr}@media(min-width:36rem){.grid{grid-template-columns:1fr 1fr}}
</style>
</head>
<body>
<main>
<p><strong>PODREG</strong> · instalare</p>

<?php if ($page === 'locked') { ?>
  <h1>Pagină inexistentă</h1>
  <p>Nu există nimic aici.</p>

<?php } elseif ($page === 'insecure') { ?>
  <h1>Conexiune nesigură</h1>
  <div class="alert bad" role="alert">Installerul funcționează doar prin <strong>HTTPS</strong>. Activează certificatul (cPanel → SSL/TLS Status → Run AutoSSL) și deschide din nou pagina cu <code>https://</code>.</div>

<?php } elseif ($page === 'no-secret') { ?>
  <h1>Installerul nu este inițializat</h1>
  <div class="card">
    <p>Din motive de siguranță, instalarea pornește doar după ce proprietarul creează <strong>privat</strong> un secret:</p>
    <ol>
      <li>În cPanel → <em>File Manager</em>, deschide directorul aplicației (cel care conține <code>artisan</code>), apoi <code>storage/</code>.</li>
      <li>Creează fișierul <code>install.secret</code>.</li>
      <li>Scrie în el un secret propriu, lung, de <strong>cel puțin <?= (int) $min ?> de caractere</strong> (litere și cifre la întâmplare) și salvează.</li>
      <li>Reîncarcă această pagină și introdu același secret.</li>
    </ol>
    <p class="hint">Secretul nu se transmite prin e-mail sau chat. După instalare se șterge automat, iar installerul rămâne blocat definitiv.</p>
  </div>

<?php } elseif ($page === 'csrf') { ?>
  <h1>Sesiune expirată</h1>
  <div class="alert bad" role="alert">Formularul a expirat sau cererea nu a venit din această pagină. <a href="">Reîncarcă pagina</a> și încearcă din nou.</div>

<?php } elseif ($page === 'login') { ?>
  <h1>Confirmă că ești proprietarul</h1>
  <?php if (! empty($error)) { ?><div class="alert bad" role="alert"><?= $e($error) ?></div><?php } ?>
  <?php if (($wait ?? 0) > 0) { ?>
    <div class="alert bad" role="alert">Installerul este blocat temporar după prea multe încercări greșite. Încearcă din nou peste <?= (int) ceil($wait / 60) ?> minute.</div>
  <?php } else { ?>
  <form method="post" class="card" autocomplete="off">
    <?= $token() ?><input type="hidden" name="action" value="login">
    <label for="secret">Secretul din <code>storage/install.secret</code></label>
    <input id="secret" name="secret" type="password" required autocomplete="off" autofocus>
    <button type="submit">Continuă</button>
  </form>
  <?php } ?>

<?php } elseif ($page === 'done') { ?>
  <h1>Instalare încheiată</h1>
  <div class="alert good" role="status">Aplicația este instalată, iar installerul este <strong>blocat definitiv</strong> (inclusiv după actualizări). Secretul a fost șters.</div>
  <div class="card">
    <p><a href="<?= $e(rtrim((string) ($app_url ?? ''), '/')) ?>/admin">Deschide panoul de administrare →</a></p>
    <p>La prima autentificare vei configura <strong>autentificarea în doi pași (2FA)</strong> — obligatorie pentru administratori.</p>
    <p class="hint">Poți șterge <code>install.php</code> din directorul public; chiar dacă rămâne, nu mai poate fi folosit.</p>
  </div>

<?php } else { /* wizard */ ?>
  <h1>Instalare PODREG</h1>
  <ol class="steps" aria-label="Pași">
    <?php foreach ($labels as $key => $label) {
        $cls = isset($state['done'][$key]) ? 'done' : ($key === $step ? 'now' : ''); ?>
      <li class="<?= $cls ?>"<?= $key === $step ? ' aria-current="step"' : '' ?>><?= $e($label) ?><?= isset($state['done'][$key]) ? ' ✓' : '' ?></li>
    <?php } ?>
  </ol>
  <?php if (! empty($error)) { ?><div class="alert bad" role="alert"><?= $e($error) ?></div><?php } ?>
  <?php if (! empty($notice)) { ?><div class="alert good" role="status"><?= $notice ?></div><?php } ?>
  <?php if (! empty($state['errors'][$step]) && empty($error)) { ?>
    <div class="alert bad" role="alert">Ultima încercare la acest pas a eșuat (<?= $e($state['errors'][$step]['at']) ?>): <?= $e($state['errors'][$step]['message']) ?><br>Poți relua pasul: ce s-a făcut deja se păstrează.</div>
  <?php } ?>

  <?php if ($step === 'requirements') { ?>
    <div class="card">
      <h2>1. Verificarea serverului</h2>
      <table>
        <?php foreach (($checks ?? []) as $c) { ?>
          <tr><td class="s <?= $c['ok'] ? 'ok' : ($c['critical'] ? 'no' : 'warn') ?>"><?= $c['ok'] ? 'OK' : ($c['critical'] ? 'EROARE' : 'ATENȚIE') ?></td><td><strong><?= $e($c['label']) ?></strong><br><?= $e($c['detail']) ?></td></tr>
        <?php } ?>
      </table>
      <form method="post"><?= $token() ?><input type="hidden" name="action" value="requirements"><button type="submit">Verifică din nou</button></form>
    </div>

  <?php } elseif ($step === 'config') { ?>
    <form method="post" class="card">
      <?= $token() ?><input type="hidden" name="action" value="configure">
      <h2>2. Adresa site-ului</h2>
      <?php $field('app_url', 'Adresa (URL)', 'url', $default_url ?? '', 'Exact cum o vede vizitatorul, cu https:// și fără bară la final.'); ?>

      <h2>Bază de date</h2>
      <p class="hint">Creează întâi baza și utilizatorul din cPanel → MySQL Databases (colaționare utf8mb4). Installerul nu șterge și nu resetează nicio bază.</p>
      <label for="db_connection">Tip</label>
      <select id="db_connection" name="db_connection">
        <option value="mysql"<?= ($old['db_connection'] ?? 'mysql') === 'mysql' ? ' selected' : '' ?>>MySQL / MariaDB (producție)</option>
        <option value="sqlite"<?= ($old['db_connection'] ?? '') === 'sqlite' ? ' selected' : '' ?>>SQLite (doar demonstrație)</option>
      </select>
      <div class="grid">
        <div><?php $field('db_host', 'Server', 'text', 'localhost', '', false); ?></div>
        <div><?php $field('db_port', 'Port', 'text', '3306', '', false); ?></div>
        <div><?php $field('db_database', 'Numele bazei', 'text', '', 'Pentru SQLite: lasă gol.', false); ?></div>
        <div><?php $field('db_username', 'Utilizator', 'text', '', '', false); ?></div>
      </div>
      <?php $field('db_password', 'Parola bazei de date', 'password', '', '', false); ?>

      <h2>E-mail (SMTP)</h2>
      <label for="mail_mailer">Trimitere</label>
      <select id="mail_mailer" name="mail_mailer">
        <option value="smtp"<?= ($old['mail_mailer'] ?? 'smtp') === 'smtp' ? ' selected' : '' ?>>SMTP (recomandat)</option>
        <option value="log"<?= ($old['mail_mailer'] ?? '') === 'log' ? ' selected' : '' ?>>Doar jurnal — configurez mai târziu (nu se trimite nimic)</option>
      </select>
      <div class="grid">
        <div><?php $field('mail_host', 'Server SMTP', 'text', '', 'ex. mail.domeniu.ro', false); ?></div>
        <div><?php $field('mail_port', 'Port', 'text', '465', '465 (SSL) sau 587 (STARTTLS)', false); ?></div>
        <div><?php $field('mail_username', 'Utilizator SMTP', 'text', '', '', false); ?></div>
        <div><?php $field('mail_password', 'Parola SMTP', 'password', '', '', false); ?></div>
      </div>
      <?php $field('mail_from_address', 'Adresa expeditorului', 'email', '', 'O adresă de pe domeniul site-ului.', false); ?>
      <button type="submit">Salvează configurarea</button>
    </form>

  <?php } elseif ($step === 'migrate') { ?>
    <div class="card">
      <h2>3. Pregătirea bazei de date</h2>
      <?php if (($state['db_state'] ?? '') === 'app') { ?>
        <div class="alert good">Baza conține deja datele aplicației. Se vor rula <strong>doar migrările lipsă</strong>; nimic nu se șterge.</div>
      <?php } else { ?>
        <p>Se creează tabelele aplicației în baza goală.</p>
      <?php } ?>
      <form method="post"><?= $token() ?><input type="hidden" name="action" value="migrate"><button type="submit">Rulează migrările</button></form>
      <form method="post"><?= $token() ?><input type="hidden" name="action" value="reconfigure"><button type="submit" class="secondary">Înapoi la configurare</button></form>
    </div>

  <?php } elseif ($step === 'admin') { ?>
    <?php if (! empty($output)) { ?><details class="card"><summary>Rezultatul migrărilor</summary><pre><?= $e($output) ?></pre></details><?php } ?>
    <?php if ($needs_admin) { ?>
    <form method="post" class="card">
      <?= $token() ?><input type="hidden" name="action" value="admin">
      <h2>4. Primul administrator</h2>
      <p class="hint">Nu există parolă implicită: o alegi acum. Minimum 12 caractere, cu litere și cifre.</p>
      <?php $field('admin_name', 'Nume', 'text'); ?>
      <?php $field('admin_email', 'E-mail', 'email'); ?>
      <?php $field('admin_password', 'Parolă', 'password'); ?>
      <?php $field('admin_password_confirmation', 'Repetă parola', 'password'); ?>
      <button type="submit">Creează administratorul</button>
    </form>
    <?php } else { ?>
    <form method="post" class="card">
      <?= $token() ?><input type="hidden" name="action" value="admin">
      <h2>4. Administrator</h2>
      <p>Baza de date are deja utilizatori. Installerul nu creează conturi noi.</p>
      <button type="submit">Continuă</button>
    </form>
    <?php } ?>

  <?php } else { /* finish */ ?>
    <div class="card">
      <h2>5. Cron (obligatoriu pentru e-mailuri și sarcini programate)</h2>
      <p>În cPanel → <em>Cron Jobs</em>, adaugă o sarcină „Once Per Minute” cu exact această comandă:</p>
      <pre><?= $e($cron['line']) ?></pre>
      <?php if (! $cron['detected']) { ?><p class="err">Nu am putut detecta automat PHP CLI; calea de mai sus este cea uzuală pe cPanel. Verific-o în cPanel → Select PHP Version.</p><?php } ?>
      <p>
        <?php if ($cron['last_run']) { ?><span class="ok"><strong>Cron-ul a rulat</strong></span> — ultima dată acum <?= (int) max(0, floor((time() - $cron['last_run']) / 60)) ?> minute.
        <?php } else { ?><span class="warn"><strong>Cron-ul nu a rulat încă.</strong></span> După ce îl adaugi, așteaptă un minut și reîncarcă pagina. Poți încheia instalarea și verifica ulterior în Admin → Stare sistem.<?php } ?>
      </p>
      <form method="get"><button type="submit" class="secondary">Verifică din nou</button></form>
    </div>
    <form method="post" class="card">
      <?= $token() ?><input type="hidden" name="action" value="smtp_test">
      <h2>Test SMTP (opțional)</h2>
      <p class="hint">Se trimite un singur mesaj, doar la cerere, către adresa pe care o scrii aici.</p>
      <?php $field('smtp_to', 'Trimite un mesaj de test către', 'email', '', '', true); ?>
      <button type="submit" class="secondary">Trimite testul</button>
    </form>
    <form method="post" class="card">
      <?= $token() ?><input type="hidden" name="action" value="finish">
      <h2>6. Încheierea instalării</h2>
      <p>După acest pas installerul se <strong>blochează definitiv</strong>, iar secretul se șterge.</p>
      <button type="submit">Încheie instalarea</button>
    </form>
  <?php } ?>
<?php } ?>
</main>
</body>
</html>
