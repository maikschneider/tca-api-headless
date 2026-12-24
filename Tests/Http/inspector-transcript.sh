#!/usr/bin/env bash
# Prints a Markdown transcript of the MCP Inspector CLI against an MCP
# endpoint: tools/list and one call of every tool.
# Usage: Tests/Http/inspector-transcript.sh <endpoint URL>
set -euo pipefail

url="$1"
inspector=(npx -y @modelcontextprotocol/inspector@2.20.0 --cli "$url" --transport http)

run() {
    local output
    output="$("${inspector[@]}" "$@")"
    echo "### \`$*\`"
    echo
    echo '```json'
    echo "${output:0:2000}"
    [ "${#output}" -le 2000 ] || echo "… (${#output} characters)"
    echo '```'
    echo
}

run --method tools/list
run --method tools/call --tool-name list_pages
run --method tools/call --tool-name get_page --tool-arg path=/about
run --method tools/call --tool-name search --tool-arg q=bicycle --tool-arg itemsPerPage=2
run --method tools/call --tool-name get_navigation --tool-arg depth=1
