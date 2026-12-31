#!/usr/bin/env bash
#
# Demonstrație completă (mediul de build / staging, NU producție):
#   1. două builduri reale: A (complet) și B (complet + actualizare, cu o migrare nouă) + verificarea reproductibilității
#   2. instalare curată din pachetul complet A, prin wizardul public/install.php (HTTP real, server PHP local)
#   3. actualizări respinse: un octet modificat, fără semnătură, fișier neprevăzut, path traversal
#   4. eșecuri → rollback: defect simulat la comutare, defect simulat la migrare, migrare reală stricată
#   5. actualizare validă A → B; installerul rămâne blocat; .env și storage neatinse
#
# Folosire:  scripts/test-update.sh [sqlite|mysql]
#   mysql: variabilele DEMO_DB_HOST, DEMO_DB_PORT, DEMO_DB_NAME, DEMO_DB_USER, DEMO_DB_PASS (bază GOALĂ, utf8mb4)
#          opțional DEMO_DB_VERIFY_NAME = a doua bază goală pentru testul de restaurare
# Mediu:     DEMO_DIR (director de lucru), DEMO_PORT (implicit 8015)
set -uo pipefail

MODE="${1:-sqlite}"
REPO="$(cd "$(dirname "$0")/.." && pwd)"
WORK="${DEMO_DIR:-${TMPDIR:-/tmp}/podreg-demo}/$MODE"
PORT="${DEMO_PORT:-8015}"
BASE="http://127.0.0.1:$PORT"
A=0.1.0
B=0.2.0
export SOURCE_DATE_EPOCH=1798761600
PASS=0; FAIL=0
SECRET="demo-secret-$(head -c 18 /dev/urandom | od -An -tx1 | tr -d ' \n')"
ADMIN_PASS="Trei-Brazi-Verzi-$(head -c 4 /dev/urandom | od -An -tx1 | tr -d ' \n')7"

say()  { printf '\n=== %s\n' "$*"; }
ok()   { PASS=$((PASS+1)); printf '  [OK]   %s\n' "$*"; }
bad()  { FAIL=$((FAIL+1)); printf '  [EȘEC] %s\n' "$*"; }
check(){ local d="$1"; shift; if "$@" >/dev/null 2>&1; then ok "$d"; else bad "$d"; fi; }
expect_code() { local d="$1" want="$2" got="$3"; if [ "$want" = "$got" ]; then ok "$d (cod $got)"; else bad "$d (așteptat $want, primit $got)"; fi; }

rm -rf "$WORK"; mkdir -p "$WORK"/{snapshot,overlay-b,overlay-bad,dist-a,dist-a2,dist-b,dist-bad,site,cache}
SITE="$WORK/site"
cleanup() { [ -n "${SERVER_PID:-}" ] && kill "$SERVER_PID" 2>/dev/null; }
trap cleanup EXIT

# ---------------------------------------------------------------------------------------------------------------------
say "0. Instantaneu al surselor (ca buildurile A și B să pornească din același cod, chiar dacă se lucrează în repo)"
( cd "$REPO" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' f; do [ -f "$f" ] && [ ! -L "$f" ] && { mkdir -p "$WORK/snapshot/$(dirname "$f")"; cp -p "$f" "$WORK/snapshot/$f"; }; done )
echo "  $(find "$WORK/snapshot" -type f | wc -l) fișiere"
BUILD=(php "$REPO/scripts/build-package.php" --source="$WORK/snapshot" --node-modules="$REPO/node_modules")

# versiunea B = aceleași surse + o migrare nouă + un fișier public nou
mkdir -p "$WORK/overlay-b/database/migrations" "$WORK/overlay-b/public" "$WORK/overlay-bad/database/migrations" "$WORK/overlay-bad/public"
cat > "$WORK/overlay-b/database/migrations/2027_01_15_000000_create_ops_demo_markers.php" <<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ops_demo_markers', function (Blueprint $t) {
            $t->id();
            $t->string('note', 60);
        });
        DB::table('ops_demo_markers')->insert(['note' => 'adus de versiunea B']);
    }

    public function down(): void
    {
        Schema::dropIfExists('ops_demo_markers');
    }
};
PHP
echo "versiunea B" > "$WORK/overlay-b/public/ops-demo.txt"
# versiunea „stricată”: migrarea creează tabelul, apoi aruncă excepție (schimbare parțială de schemă)
sed 's/DB::table(.ops_demo_markers.)->insert.*/throw new \\RuntimeException("migrare stricată intenționat");/' \
  "$WORK/overlay-b/database/migrations/2027_01_15_000000_create_ops_demo_markers.php" > "$WORK/overlay-bad/database/migrations/2027_01_15_000000_create_ops_demo_markers.php"
echo "versiunea B stricată" > "$WORK/overlay-bad/public/ops-demo.txt"

# ---------------------------------------------------------------------------------------------------------------------
say "1. Builduri"
"${BUILD[@]}" --version=$A --type=full --out="$WORK/dist-a" 2>&1 | sed 's/^/  /' || { bad "build A"; exit 1; }
"${BUILD[@]}" --version=$A --type=full --out="$WORK/dist-a2" 2>&1 | sed 's/^/  /'
HA=$(sha256sum "$WORK/dist-a/podreg-$A-full.zip" | cut -d' ' -f1); HA2=$(sha256sum "$WORK/dist-a2/podreg-$A-full.zip" | cut -d' ' -f1)
if [ -n "$HA" ] && [ "$HA" = "$HA2" ]; then ok "build reproductibil: două rulări complete (inclusiv composer install + vite build) ⇒ același SHA-256 $HA"; else bad "build nereproductibil: $HA ≠ $HA2"; fi

"${BUILD[@]}" --version=$B --overlay="$WORK/overlay-b" --compatible-from="$A" --base-manifest="$WORK/dist-a/podreg-$A-full.manifest.json" --vendor-cache="$WORK/cache" --out="$WORK/dist-b" 2>&1 | sed 's/^/  /'
"${BUILD[@]}" --version=$B --overlay="$WORK/overlay-bad" --compatible-from="$A" --base-manifest="$WORK/dist-a/podreg-$A-full.manifest.json" --vendor-cache="$WORK/cache" --type=update --out="$WORK/dist-bad" 2>&1 | sed 's/^/  /'
UPDATE="$WORK/dist-b/podreg-$B-update.zip"; BADUPDATE="$WORK/dist-bad/podreg-$B-update.zip"
check "pachetele există (A complet, B complet, B actualizare, B stricat)" test -s "$WORK/dist-a/podreg-$A-full.zip" -a -s "$WORK/dist-b/podreg-$B-full.zip" -a -s "$UPDATE" -a -s "$BADUPDATE"
check "SHA256SUMS corespunde arhivelor" bash -c "cd '$WORK/dist-b' && sha256sum -c SHA256SUMS"
echo "  dist-b/SHA256SUMS:"; sed 's/^/    /' "$WORK/dist-b/SHA256SUMS"
LISTING=$(unzip -Z1 "$WORK/dist-a/podreg-$A-full.zip")
for forbidden in '^\.env$' '^_kit/' '^tests/' '^node_modules/' '^build-keys/' '\.sqlite$' '^Prompt-' '\.zip$' '^storage/logs/.*\.log$' '^vendor/phpunit/' '^vendor/laravel/pail/' '^vendor/fakerphp/' '^CLAUDE\.md$' '^scripts/'; do
  if grep -Eq "$forbidden" <<<"$LISTING"; then bad "pachetul complet conține ceva interzis: $forbidden"; fi
done
ok "pachetul complet nu conține .env, _kit, teste, node_modules, chei private, dump-uri, pachete de dezvoltare"
for needed in '^vendor/autoload\.php$' '^public/build/manifest\.json$' '^public/js/filament/' '^lang/' '^docs/INSTALARE-CPANEL\.md$' '^manifest\.json$' '^manifest\.json\.sig$' '^public/install\.php$' '^resources/keys/update-signing\.pub$'; do
  grep -Eq "$needed" <<<"$LISTING" || bad "lipsește din pachetul complet: $needed"
done
ok "pachetul complet conține vendor de producție, asseturi Vite și Filament, lang, ghiduri, manifest semnat"
if grep -q '^vendor/' <<<"$(unzip -Z1 "$UPDATE")"; then bad "pachetul de update include vendor deși composer.lock e neschimbat"; else ok "pachetul de update nu include vendor (composer.lock neschimbat): $(du -h "$UPDATE" | cut -f1)"; fi

# ---------------------------------------------------------------------------------------------------------------------
say "2. Instalare curată din pachetul complet $A ($MODE)"
( cd "$SITE" && unzip -q "$WORK/dist-a/podreg-$A-full.zip" )
check "arhiva s-a dezarhivat (artisan, vendor, public/install.php)" test -f "$SITE/artisan" -a -f "$SITE/vendor/autoload.php" -a -f "$SITE/public/install.php"
check "nu există .env înainte de instalare" test ! -e "$SITE/.env"

( cd "$SITE/public" && exec php -d display_errors=0 -S "127.0.0.1:$PORT" >"$WORK/server.log" 2>&1 ) &
SERVER_PID=$!
sleep 1.5
JAR="$WORK/cookies.txt"
http()  { curl -s -o "$WORK/body.html" -w '%{http_code}' -b "$JAR" -c "$JAR" "$@"; }
token() { grep -o 'name="_token" value="[^"]*"' "$WORK/body.html" | head -1 | sed 's/.*value="//; s/"$//'; }

expect_code "aplicația refuză cererile înainte de instalare (503)" 503 "$(http "$BASE/admin/login")"
expect_code "installer fără secret → refuz" 403 "$(http "$BASE/install.php")"
grep -q '<form' "$WORK/body.html" && bad "fără secret nu trebuie afișat niciun formular" || ok "fără secret: niciun formular, doar instrucțiuni"

printf '%s\n' "$SECRET" > "$SITE/storage/install.secret"   # proprietarul creează secretul din File Manager
expect_code "installer cu secret inițializat → formular de autentificare" 200 "$(http "$BASE/install.php")"
T=$(token)
expect_code "secret greșit → refuz" 403 "$(http -X POST "$BASE/install.php" --data-urlencode "_token=$T" -d action=login --data-urlencode "secret=gresit-gresit-gresit-gresit")"
expect_code "cerere fără token CSRF → 419" 419 "$(http -X POST "$BASE/install.php" -d action=login --data-urlencode "secret=$SECRET")"
http "$BASE/install.php" >/dev/null; T=$(token)
expect_code "secret corect → pasul de verificări/configurare" 200 "$(http -X POST "$BASE/install.php" --data-urlencode "_token=$T" -d action=login --data-urlencode "secret=$SECRET")"
T=$(token)

if [ "$MODE" = mysql ]; then
  DBARGS=(-d db_connection=mysql --data-urlencode "db_host=${DEMO_DB_HOST:-127.0.0.1}" -d "db_port=${DEMO_DB_PORT:-3306}" --data-urlencode "db_database=$DEMO_DB_NAME" --data-urlencode "db_username=$DEMO_DB_USER" --data-urlencode "db_password=$DEMO_DB_PASS")
else
  DBARGS=(-d db_connection=sqlite -d db_database=)
fi
expect_code "configurare (URL, bază de date, e-mail doar-jurnal) → .env scris" 200 "$(http -X POST "$BASE/install.php" --data-urlencode "_token=$T" -d action=configure --data-urlencode "app_url=$BASE" "${DBARGS[@]}" -d mail_mailer=log)"
T=$(token)
check ".env creat cu APP_KEY generat, APP_DEBUG=false, permisiuni 600" bash -c "grep -q '^APP_KEY=base64:' '$SITE/.env' && grep -q '^APP_DEBUG=false' '$SITE/.env' && [ \"\$(stat -c %a '$SITE/.env')\" = 600 ]"
KEY_BEFORE=$(grep '^APP_KEY=' "$SITE/.env")
expect_code "migrări rulate din wizard" 200 "$(http -X POST "$BASE/install.php" --data-urlencode "_token=$T" -d action=migrate)"
T=$(token)
expect_code "administrator cu parolă slabă → refuz" 422 "$(http -X POST "$BASE/install.php" --data-urlencode "_token=$T" -d action=admin -d admin_name=Demo --data-urlencode "admin_email=demo@example.test" -d admin_password=parola123456 -d admin_password_confirmation=parola123456)"
T=$(token)
expect_code "administrator creat cu parola aleasă" 200 "$(http -X POST "$BASE/install.php" --data-urlencode "_token=$T" -d action=admin --data-urlencode "admin_name=Administrator Demo" --data-urlencode "admin_email=demo@example.test" --data-urlencode "admin_password=$ADMIN_PASS" --data-urlencode "admin_password_confirmation=$ADMIN_PASS")"
grep -q 'schedule:run' "$WORK/body.html" && ok "wizardul afișează linia de cron: $(grep -o '\* \* \* \* \* [^<]*schedule:run' "$WORK/body.html" | head -1)" || bad "linia de cron lipsește"
grep -q 'Cron-ul nu a rulat încă' "$WORK/body.html" && ok "heartbeat: „cron-ul nu a rulat încă”" || bad "starea cron lipsește"
( cd "$SITE" && php artisan schedule:run >/dev/null 2>&1 )
http "$BASE/install.php" >/dev/null
grep -q 'Cron-ul a rulat' "$WORK/body.html" && ok "după un schedule:run, wizardul confirmă: „Cron-ul a rulat”" || bad "wizardul nu vede heartbeat-ul"
T=$(token)
expect_code "finalizare" 200 "$(http -X POST "$BASE/install.php" --data-urlencode "_token=$T" -d action=finish)"
check "installed.lock scris, secret șters" test -f "$SITE/storage/installed.lock" -a ! -e "$SITE/storage/install.secret"
for u in / /cabane-case-lemn/poiana-marului/ /tiny-house-23/ /tiny-house-22/ /termeni-si-conditii/; do
  expect_code "conținutul site-ului există după instalare: $u" 200 "$(http "$BASE$u")"
done
expect_code "installer blocat după instalare" 404 "$(http "$BASE/install.php")"
printf '%s\n' "$SECRET" > "$SITE/storage/install.secret"
expect_code "installer blocat chiar dacă cineva recreează secretul" 404 "$(http "$BASE/install.php")"
rm -f "$SITE/storage/install.secret"
expect_code "panoul răspunde" 200 "$(http "$BASE/admin/login")"
expect_code "prima pagină publică răspunde" 200 "$(http "$BASE/")"
check "un singur utilizator, superadmin, cu parola aleasă (hash), fără parolă implicită" bash -c "cd '$SITE' && php artisan tinker --execute='\$u=App\\Models\\User::sole(); echo (\$u->role->value===\"superadmin\" && Hash::check(\"$ADMIN_PASS\", \$u->password) && !Hash::check(\"password\", \$u->password)) ? \"DA\" : \"NU\";' | grep -q DA"
for p in /.env /.env.example /composer.json /vendor/autoload.php /storage/logs/laravel.log /storage/installed.lock /manifest.json /artisan /config/app.php "/storage/app/private/podreg.sqlite"; do
  c=$(http "$BASE$p"); if [ "$c" = 200 ]; then bad "fișier privat accesibil: $p"; fi
  grep -q 'APP_KEY=' "$WORK/body.html" && bad "conținut .env expus la $p"
done
ok "fișierele private (.env, vendor, loguri, lock, manifest, baza SQLite) nu sunt servite"

# de aici testăm injectarea de defecte, care este dezactivată în producție ⇒ mediul devine „staging”
sed -i 's/^APP_ENV=production/APP_ENV=staging/' "$SITE/.env"
ART() { ( cd "$SITE" && php artisan "$@" ); }
ver() { tr -d '\n' < "$SITE/VERSION"; }
has_marker() { ( cd "$SITE" && php artisan tinker --execute='echo Schema::hasTable("ops_demo_markers") ? "MARKER-DA" : "MARKER-NU";' 2>/dev/null | grep -q MARKER-DA ); }
ENV_SHA=$(sha256sum "$SITE/.env" | cut -d' ' -f1)
echo "document comandă" > "$SITE/storage/app/private/comanda-demo.pdf"
ART ops:health >/dev/null && ok "health check pe $A: fără erori critice" || bad "health check pe $A"

# ---------------------------------------------------------------------------------------------------------------------
say "3. Pachete respinse (nimic nu se modifică)"
python3 - "$UPDATE" "$WORK" <<'PY'
import sys, zipfile, shutil
src, work = sys.argv[1], sys.argv[2]
# (a) un singur octet schimbat în arhivă
data = bytearray(open(src, 'rb').read()); data[len(data)//2] ^= 0x01
open(f'{work}/t-byte.zip', 'wb').write(data)
def rebuild(dst, drop=(), add=(), patch=None):
    zin = zipfile.ZipFile(src); zout = zipfile.ZipFile(dst, 'w', zipfile.ZIP_DEFLATED)
    for item in zin.infolist():
        if item.filename in drop: continue
        content = zin.read(item.filename)
        if patch and item.filename == patch[0]: content = patch[1](content)
        zout.writestr(item, content)
    for name, content in add: zout.writestr(name, content)
    zout.close()
# (a2) un octet schimbat într-un fișier (arhivă validă ca ZIP)
rebuild(f'{work}/t-file.zip', patch=('VERSION', lambda c: c.replace(b'0.2.0', b'0.2.1')))
rebuild(f'{work}/t-nosig.zip', drop=('manifest.json.sig',))                      # (b) fără semnătură
rebuild(f'{work}/t-extra.zip', add=[('public/shell.php', '<?php echo 1;')])     # (c) fișier neprevăzut
rebuild(f'{work}/t-traversal.zip', add=[('../../evil.php', '<?php echo 1;')])   # (d) path traversal
rebuild(f'{work}/t-env.zip', add=[('.env', 'APP_KEY=furat')])                   # (e) zonă protejată
PY
for t in "t-byte:un octet modificat în arhivă" "t-file:un octet modificat într-un fișier" "t-nosig:fără semnătură" "t-extra:fișier neprevăzut (public/shell.php)" "t-traversal:path traversal (../../evil.php)" "t-env:încercare de a scrie .env"; do
  f="${t%%:*}"; d="${t#*:}"
  out=$(ART ops:update-apply "$WORK/$f.zip" 2>&1); code=$?
  expect_code "respins: $d — $(echo "$out" | grep -o 'PACHET RESPINS \[[a-z_]*\]' | head -1)" 2 "$code"
done
out=$(ART ops:update-apply "$WORK/dist-b/podreg-$B-full.zip" 2>&1); expect_code "respins: pachet complet folosit ca actualizare" 2 $?
check "după respingeri: tot versiunea $A, fără shell.php, .env neatins" bash -c "[ \"\$(cat '$SITE/VERSION')\" = '$A' ] && [ ! -e '$SITE/public/shell.php' ] && [ ! -e '$WORK/evil.php' ] && [ \"\$(sha256sum '$SITE/.env' | cut -d' ' -f1)\" = '$ENV_SHA' ]"
check "staging gol după respingeri" bash -c "[ -z \"\$(ls -A '$SITE/storage/app/updates/staging' 2>/dev/null)\" ]"

# ---------------------------------------------------------------------------------------------------------------------
say "4. Eșecuri în timpul actualizării → rollback automat"
out=$(ART ops:update-apply "$UPDATE" --simulate-failure=switch 2>&1); code=$?
echo "$out" | sed 's/^/    /'
expect_code "defect simulat la COMUTARE (jumătate din fișiere copiate) → rolled_back" 3 "$code"
check "aplicația e din nou pe $A, fără fișierele noi" bash -c "[ \"\$(cat '$SITE/VERSION')\" = '$A' ] && [ ! -e '$SITE/public/ops-demo.txt' ] && [ ! -e '$SITE/database/migrations/2027_01_15_000000_create_ops_demo_markers.php' ]"
expect_code "site-ul răspunde după rollback (nu a rămas în mentenanță)" 200 "$(http "$BASE/admin/login")"

out=$(ART ops:update-apply "$UPDATE" --simulate-failure=migrate 2>&1); code=$?
echo "$out" | sed 's/^/    /'
expect_code "defect simulat la MIGRARE → rolled_back" 3 "$code"
check "pe $A după eșecul de migrare" bash -c "[ \"\$(cat '$SITE/VERSION')\" = '$A' ]"

out=$(ART ops:update-apply "$BADUPDATE" 2>&1); code=$?
echo "$out" | sed 's/^/    /'
expect_code "migrare REALĂ stricată (tabel creat, apoi excepție) → rolled_back" 3 "$code"
echo "$out" | grep -q 'Baza de date a fost restaurată' && ok "baza de date restaurată din backupul verificat" || bad "baza nu a fost restaurată"
if has_marker; then bad "tabelul parțial ops_demo_markers a rămas în bază"; else ok "schimbarea parțială de schemă a dispărut (tabelul ops_demo_markers nu există)"; fi
check "pe $A, utilizatorul există în continuare" bash -c "[ \"\$(cat '$SITE/VERSION')\" = '$A' ] && cd '$SITE' && php artisan tinker --execute='echo App\\Models\\User::count();' | grep -q '^1'"
ART ops:health >/dev/null && ok "health check după rollback: fără erori critice" || bad "health check după rollback"
expect_code "site-ul răspunde după rollback" 200 "$(http "$BASE/admin/login")"

# „nu restaura peste încasări recente”: o cerere nouă apare între backup și eșec ⇒ baza se păstrează
ART tinker --execute='DB::table("leads")->insert(["reference"=>"POD-DEMO-1","name"=>"Client demo","created_at"=>now()->addMinutes(10),"updated_at"=>now()->addMinutes(10)]);' >/dev/null 2>&1
out=$(ART ops:update-apply "$BADUPDATE" 2>&1); code=$?
expect_code "eșec cu activitate comercială mai nouă decât backupul → rolled_back" 3 "$code"
echo "$out" | grep -q 'PĂSTRATĂ' && ok "baza de date NU a fost restaurată peste cererea nouă: $(echo "$out" | grep -o 'Baza de date a fost PĂSTRATĂ[^.]*' | head -1)" || bad "baza a fost restaurată peste date noi"
check "cererea nouă există în continuare" bash -c "cd '$SITE' && php artisan tinker --execute='echo DB::table(\"leads\")->where(\"reference\",\"POD-DEMO-1\")->count();' | grep -q '^1'"
# curățăm urmele acestui scenariu (tabelul parțial rămas, cererea din viitor), ca actualizarea validă să pornească curat
ART tinker --execute='Schema::dropIfExists("ops_demo_markers"); DB::table("migrations")->where("migration","like","%ops_demo_markers")->delete(); DB::table("leads")->where("reference","POD-DEMO-1")->delete();' >/dev/null 2>&1

# ---------------------------------------------------------------------------------------------------------------------
say "5. Actualizare validă $A → $B"
out=$(ART ops:update-apply "$UPDATE" --verify-only 2>&1); code=$?; expect_code "verificare fără aplicare: $(echo "$out" | tail -1)" 0 "$code"
out=$(ART ops:update-apply "$UPDATE" 2>&1); code=$?
echo "$out" | sed 's/^/    /'
expect_code "actualizare aplicată" 0 "$code"
check "VERSION = $B" bash -c "[ \"\$(cat '$SITE/VERSION')\" = '$B' ]"
if has_marker; then ok "migrarea nouă din $B a rulat (tabelul ops_demo_markers există)"; else bad "migrarea din $B nu a rulat"; fi
expect_code "fișierul public nou este servit" 200 "$(http "$BASE/ops-demo.txt")"
expect_code "panoul răspunde pe $B" 200 "$(http "$BASE/admin/login")"
expect_code "installerul rămâne blocat după update" 404 "$(http "$BASE/install.php")"
check ".env (APP_KEY) neschimbat, installed.lock și fișierele din storage păstrate" bash -c "[ \"\$(sha256sum '$SITE/.env' | cut -d' ' -f1)\" = '$ENV_SHA' ] && grep -qF '$KEY_BEFORE' '$SITE/.env' && [ -f '$SITE/storage/installed.lock' ] && [ -f '$SITE/storage/app/private/comanda-demo.pdf' ]"
check "last-good/ conține copia de siguranță (code.zip, db.jsonl.gz, CITESTE-MA.txt)" test -s "$SITE/storage/app/updates/last-good/code.zip" -a -s "$SITE/storage/app/updates/last-good/db.jsonl.gz" -a -s "$SITE/storage/app/updates/last-good/CITESTE-MA.txt"
ART ops:health >/dev/null && ok "health check pe $B: fără erori critice" || bad "health check pe $B"
out=$(ART ops:update-apply "$UPDATE" 2>&1); expect_code "aceeași actualizare a doua oară → respinsă (versiune)" 2 $?
check "jurnalul actualizărilor are toate rulările (update_runs)" bash -c "cd '$SITE' && php artisan tinker --execute='echo App\\Domain\\Ops\\Updater\\UpdateRun::where(\"status\",\"succeeded\")->count().\"/\".App\\Domain\\Ops\\Updater\\UpdateRun::count();' | grep -Eq '^1/[0-9]+'"

# ---------------------------------------------------------------------------------------------------------------------
say "6. Recuperare manuală (ca din File Manager) și backup/restaurare"
# simulăm „panoul nu pornește”: revenim manual la A folosind doar last-good/ (unzip + ștergerea fișierelor adăugate)
( cd "$SITE" && unzip -oq storage/app/updates/last-good/code.zip && while IFS= read -r f; do [ -n "$f" ] && rm -f "$f"; done < storage/app/updates/last-good/added-files.txt && rm -f bootstrap/cache/*.php )
check "revenire manuală din last-good: VERSION = $A" bash -c "[ \"\$(cat '$SITE/VERSION')\" = '$A' ]"
expect_code "site-ul pornește după revenirea manuală (schema nouă rămâne compatibilă)" 200 "$(http "$BASE/admin/login")"

out=$(ART ops:backup 2>&1); code=$?; expect_code "ops:backup: $(echo "$out" | head -1)" 0 "$code"
if [ "$MODE" = mysql ] && [ -n "${DEMO_DB_VERIFY_NAME:-}" ]; then
  out=$(ART ops:restore --verify --verify-database="$DEMO_DB_VERIFY_NAME" 2>&1); code=$?
else
  out=$(ART ops:restore --verify 2>&1); code=$?
fi
expect_code "ops:restore --verify: $(echo "$out" | grep -E 'Test de restaurare|verificare|Eșec' | head -1)" 0 "$code"
out=$(ART ops:restore --force 2>&1); code=$?; expect_code "ops:restore --force (restaurare efectivă peste baza curentă): $(echo "$out" | grep -E 'restaurată|Eșec|REFUZ' | tail -1)" 0 "$code"
expect_code "site-ul răspunde după restaurarea bazei" 200 "$(http "$BASE/admin/login")"

say "REZULTAT ($MODE): $PASS verificări trecute, $FAIL eșuate"
[ "$FAIL" = 0 ]
