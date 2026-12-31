#!/usr/bin/env bash
# Pregătește o sesiune nouă cu livrare verificată (Brașov) și produsul Tiny 22 în coș. Utilizare: tiny-cart.sh <fișier-stare.json>
set -e; cd "$(dirname "$0")"; export NODE_PATH=${NODE_PATH:-$(npm root -g)}; rm -f "$1"
STATE="$1" STEPS='[{"goto":"/tiny-house-22/livrare/"},{"fill":{"#dl-locality":"Brașov","#dl-postal":"500001"},"check":["input[name=access][value=ok]","input[name=ground][value=ready]"]},{"click":"main form button[type=submit]"},{"click":"button[name=intent][value=cart]"}]' node tiny-step.js | grep -E 'CLICK|ERRS'
