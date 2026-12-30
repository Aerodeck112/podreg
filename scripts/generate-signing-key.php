<?php

/*
 | Generează perechea de chei Ed25519 pentru semnarea pachetelor (SE RULEAZĂ DOAR ÎN MEDIUL DE BUILD).
 |   php scripts/generate-signing-key.php [--force]
 | Cheia privată: build-keys/update-signing.key (ignorat de git; păstreaz-o offline, cu backup separat).
 | Cheia publică:  resources/keys/update-signing.pub (intră în aplicație; serverele acceptă doar pachete semnate cu perechea ei).
 | Rotirea cheii: se instalează MANUAL noua cheie publică pe server (File Manager); un pachet de update nu o poate înlocui.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
$keyFile = $root.'/build-keys/update-signing.key';
$pubFile = $root.'/resources/keys/update-signing.pub';
$force = in_array('--force', $argv, true);

if (is_file($keyFile) && ! $force) {
    fwrite(STDERR, "Există deja {$keyFile}. Folosește --force doar dacă vrei să ROTEȘTI cheia (serverele vechi vor respinge pachetele noi).\n");
    exit(1);
}
@mkdir(dirname($keyFile), 0700, true);
@mkdir(dirname($pubFile), 0755, true);
$kp = sodium_crypto_sign_keypair();
file_put_contents($keyFile, base64_encode(sodium_crypto_sign_secretkey($kp))."\n");
chmod($keyFile, 0600);
file_put_contents($pubFile, base64_encode(sodium_crypto_sign_publickey($kp))."\n");
echo "Cheie privată: {$keyFile} (NU o urca în git, NU o pune pe server)\n";
echo "Cheie publică: {$pubFile}\n";
echo 'Amprentă (sha256 cheie publică): '.hash('sha256', sodium_crypto_sign_publickey($kp))."\n";
