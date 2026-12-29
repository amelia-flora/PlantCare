#!/usr/bin/env bash
cd "$(dirname "$0")"
for file in logs/pids/*.pid; do
  [ -f "$file" ] || continue
  pid="$(cat "$file")"
  pkill -TERM -P "$pid" 2>/dev/null
  kill "$pid" 2>/dev/null && echo "  $(basename "$file" .pid) dimatikan"
  rm -f "$file"
done
exit 0
