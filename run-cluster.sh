#!/usr/bin/env bash
# Linux/macOS. Pemasangan pertama: php scripts/setup.php
# Pemakaian: ./run-cluster.sh [node 1|2|3]    Mematikan: ./stop-cluster.sh
set -euo pipefail
cd "$(dirname "$0")"
ROOT="$PWD"
mkdir -p logs/pids

launch() { # nama, perintah...
  local name="$1"; shift
  nohup "$@" >"logs/$name.out" 2>&1 &
  echo $! >"logs/pids/$name.pid"
  echo "  $name (PID $!)"
}
node() { launch "node-$1" php services/transaction-service/artisan serve --env="node$1" --host=127.0.0.1 --port="800$1" --no-reload; }

if [ "${1:-}" = node ]; then node "$2"; exit; fi

echo "Menyalakan PlantCare:"
launch auth php services/auth-service/artisan serve --host=127.0.0.1 --port=8000 --no-reload
for n in 1 2 3; do node "$n"; done
launch worker-api php services/worker-service/artisan serve --host=127.0.0.1 --port=8004 --no-reload
launch queue-callback php services/transaction-service/artisan queue:work --queue=transactions-callback --sleep=1
launch queue-worker php services/worker-service/artisan queue:work --queue=transactions,notifications --sleep=1
launch scheduler php services/worker-service/artisan schedule:work
if [ -z "${PHP_GATEWAY:-}" ] && command -v nginx >/dev/null; then
  launch gateway nginx -p "$ROOT/" -c gateway/nginx.conf -g 'daemon off;'
else
  launch gateway php -S 0.0.0.0:8080 -t frontend gateway/router.php
fi
echo "Buka http://localhost:8080   Akun demo: admin / 123456"
