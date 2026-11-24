#!/usr/bin/env bash
set -euo pipefail

# Finish the current scheduled invocation, but start no new one after shutdown.
stopping=0
child=""
sleep_pid=""
request_stop() {
  stopping=1
  if [ -n "$sleep_pid" ]; then
    kill -TERM "$sleep_pid" 2>/dev/null || true
  fi
}
trap request_stop SIGTERM SIGINT

wait_for_child() {
  local pid="$1" status=0
  # A trapped signal interrupts wait even while the child is still running.
  while kill -0 "$pid" 2>/dev/null; do
    wait "$pid" || status=$?
  done
  return "$status"
}

while [ "$stopping" -eq 0 ]; do
  php artisan schedule:run --no-interaction &
  child=$!
  wait_for_child "$child" || true
  child=""
  [ "$stopping" -eq 0 ] || break
  sleep 60 &
  sleep_pid=$!
  wait_for_child "$sleep_pid" || true
  sleep_pid=""
done
exit 0
