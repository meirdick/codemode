#!/usr/bin/env bash
# Demo tool. One MCP session with curl: initialize, tools/list, tools/call execute_code.
#
#   scripts/mcp-session.sh <base url> <bearer token> <program file>
#
# Prints one line per step. The last line is the execute_code answer text.
set -euo pipefail
url="$1/mcp/shop/staff"; token="$2"; program="$3"
version=2025-11-25
post() {
  curl -s "$url" -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
    -H 'Accept: application/json, text/event-stream' -H "MCP-Protocol-Version: $version" --data-binary @-
}
echo "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"initialize\",\"params\":{\"protocolVersion\":\"$version\",\"capabilities\":{},\"clientInfo\":{\"name\":\"curl\",\"version\":\"1\"}}}" \
  | post | jq -c '{initialize: {protocolVersion: .result.protocolVersion, server: .result.serverInfo.name}}'
echo '{"jsonrpc":"2.0","method":"notifications/initialized"}' | post > /dev/null
echo '{"jsonrpc":"2.0","id":2,"method":"tools/list"}' | post | jq -c '{"tools/list": [.result.tools[].name]}'
jq -n --rawfile code "$program" '{jsonrpc:"2.0",id:3,method:"tools/call",params:{name:"execute_code",arguments:{code:$code}}}' \
  | post | jq -r '"tools/call isError=\(.result.isError // false) " + .result.content[-1].text'
