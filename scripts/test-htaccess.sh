#!/usr/bin/env bash
# Verifică, pe un Apache real, că fișierele private NU sunt accesibile public și că site-ul răspunde.
#   scripts/test-htaccess.sh URL_DOCROOT_PUBLIC [URL_APLICATIE_SERVITA_DIRECT] [URL_PUBLIC_HTML]
#   1: document root = public/      2: directorul aplicației ajuns (greșit) sub rădăcina web      3: varianta public_html + podreg-path.php
set -u
PASS=0; FAIL=0
code() { curl -s -o /tmp/.podreg-htbody -w '%{http_code}' "$1"; }
deny() { local c; c=$(code "$1"); if [ "$c" = 403 ] || [ "$c" = 404 ] || [ "$c" = 400 ]; then PASS=$((PASS+1)); echo "  [OK]   $c  $1"; else FAIL=$((FAIL+1)); echo "  [EȘEC] $c  $1 (trebuia 400/403/404)"; fi
  if grep -q 'APP_KEY=\|jurnal privat\|SQLite format' /tmp/.podreg-htbody 2>/dev/null; then FAIL=$((FAIL+1)); echo "  [EȘEC] conținut privat în răspuns: $1"; fi; }
allow() { local c; c=$(code "$1"); if [ "$c" = "${2:-200}" ]; then PASS=$((PASS+1)); echo "  [OK]   $c  $1"; else FAIL=$((FAIL+1)); echo "  [EȘEC] $c  $1 (trebuia ${2:-200})"; fi; }
header() { if curl -sI "$1" | grep -qi "$2"; then PASS=$((PASS+1)); echo "  [OK]   antet „$2” la $1"; else FAIL=$((FAIL+1)); echo "  [EȘEC] lipsește antetul „$2” la $1"; fi; }

docroot_checks() { # $1 = URL-ul rădăcinii publice
  allow "$1/admin/login"; allow "$1/"; allow "$1/favicon.ico"; allow "$1/robots.txt"; allow "$1/install.php" 404
  header "$1/admin/login" 'X-Content-Type-Options: nosniff'; header "$1/admin/login" 'Content-Security-Policy'
  for p in .env .env.example .htaccess podreg-path.php podreg-path.php.example composer.json artisan ../.env storage/logs/laravel.log storage/installed.lock \
           storage/app/private/podreg.sqlite vendor/autoload.php build/x.php storage/x.php img/ css/ build/assets/ "storage/%2e%2e/%2e%2e/.env" x.sql backup.zip .git/config; do deny "$1/$p"; done
}
echo "== 1. document root = public/ ($1)"; docroot_checks "$1"
if [ -n "${2:-}" ]; then
  echo "== 2. directorul aplicației servit direct ($2) — tot ce nu e în public/ trebuie refuzat"
  for p in .env .env.example artisan VERSION composer.json composer.lock manifest.json manifest.json.sig CITESTE-MA.txt vendor/autoload.php vendor/composer/installed.json \
           storage/logs/laravel.log storage/installed.lock storage/app/private/podreg.sqlite storage/app/updates/last-good/db.jsonl.gz storage/app/updates/last-good/code.zip \
           config/app.php config/ database/migrations/ app/Models/User.php bootstrap/app.php bootstrap/cache/ resources/keys/update-signing.pub resources/views/ routes/web.php lang/ docs/; do deny "$2/$p"; done
  allow "$2/public/favicon.ico"
fi
if [ -n "${3:-}" ]; then echo "== 3. varianta public_html + podreg-path.php ($3)"; docroot_checks "$3"; fi
rm -f /tmp/.podreg-htbody
echo "REZULTAT .htaccess: $PASS trecute, $FAIL eșuate"; [ "$FAIL" = 0 ]
