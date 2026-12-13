#!/usr/bin/env bash
# Demo tool. For each runner: start `php artisan serve` with CODEMODE_RUNNER=<runner>,
# run one MCP session with curl (scripts/mcp-session.sh), then time N sequential
# tools/call execute_code requests with curl (time_total, after 1 warm-up request),
# and stop the server. The server logs the runner name of each run
# (DEMO_CODEMODE_RUN_LOG), so the output proves which runner answered.
#
#   scripts/http-runners.sh [N] [N for cloudflare] [runners...]
#
# Needs: php artisan migrate --seed (user admin@example.com), the runners set up.
set -euo pipefail
cd "$(dirname "$0")/.."
n="${1:-30}"; ncf="${2:-20}"; shift 2 || true
runners=("${@:-interpreter process workerd cloudflare sandbox}")
[ "$#" -eq 0 ] && runners=(interpreter process workerd cloudflare sandbox)
token="$(php artisan shop:token admin@example.com)"
out=storage/app/http; mkdir -p "$out"
port=18911
for runner in "${runners[@]}"; do
  count="$n"; [ "$runner" = cloudflare ] && count="$ncf"
  : > "$out/runs-$runner.jsonl"
  DEMO_CODEMODE_RUN_LOG="$PWD/$out/runs-$runner.jsonl" CODEMODE_RUNNER="$runner" php artisan serve --no-reload --host=127.0.0.1 --port="$port" > "$out/serve-$runner.log" 2>&1 &
  pid=$!
  for _ in $(seq 50); do curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$port/up" | grep -q 200 && break; sleep 0.2; done
  echo "== $runner"
  scripts/mcp-session.sh "http://127.0.0.1:$port" "$token" resources/codemode/biggest-customers.js | tee "$out/session-$runner.txt"
  for program in trivial biggest-customers; do
    body="$(jq -n --rawfile code "resources/codemode/$program.js" '{jsonrpc:"2.0",id:1,method:"tools/call",params:{name:"execute_code",arguments:{code:$code}}}')"
    : > "$out/times-$runner-$program.txt"
    for i in $(seq 0 "$count"); do
      t="$(curl -s -o "$out/last.json" -w '%{time_total}' "http://127.0.0.1:$port/mcp/shop/staff" \
        -H "Authorization: Bearer $token" -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
        -H 'MCP-Protocol-Version: 2025-11-25' --data-binary "$body")"
      jq -e '.result.isError != true' "$out/last.json" > /dev/null || { echo "error answer: $(cat "$out/last.json")"; }
      [ "$i" -gt 0 ] && echo "$t" >> "$out/times-$runner-$program.txt"
    done
    python3 - "$out/times-$runner-$program.txt" "$runner" "$program" <<'PY'
import sys, statistics
xs = sorted(float(x) * 1000 for x in open(sys.argv[1]))
p95 = xs[max(0, -(-95 * len(xs) // 100) - 1)]
print(f"timing {sys.argv[2]} {sys.argv[3]}: n={len(xs)} median={statistics.median(xs):.1f} ms p95={p95:.1f} ms min={xs[0]:.1f} max={xs[-1]:.1f}")
PY
  done
  kill "$pid"; wait "$pid" 2>/dev/null || true
  echo "runs that the server logged: $(jq -sc 'group_by(.runner) | map({runner: .[0].runner, runs: length, faults: (map(select(.fault)) | length), dynamicWorkers: (map(.stats.dynamicWorkers // 0) | add)})' "$out/runs-$runner.jsonl")"
  port=$((port + 1))
done
