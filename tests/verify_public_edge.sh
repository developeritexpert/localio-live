#!/usr/bin/env bash
# Operator-only. Never include real cookies or credentials. Run from one PoP.
set -euo pipefail
umask 077
path=${1:?supply one enabled canonical path}
ttl=${2:-60}
[[ $path =~ ^/[a-z]{2}-[a-z]{2}(/[a-z0-9-]+){0,2}$ && $ttl =~ ^[1-9][0-9]{0,2}$ && $ttl -le 300 ]] || exit 2
tmp=$(mktemp -d)
trap 'rm -f "$tmp/h" "$tmp/b"; rmdir "$tmp"' EXIT
check() {
  local expected=$1 suffix=$2 status cf
  shift 2
  status=$(curl -q -sS --max-time 25 -H 'Accept: text/html' -D "$tmp/h" -o "$tmp/b" -w '%{http_code}' "$@" "https://localio.com$path$suffix")
  cf=$(awk 'tolower($1)=="cf-cache-status:" {print $2}' "$tmp/h" | tr -d '\r')
  printf '%s %s %s %s\n' "$(date -u +%T)" "$expected" "$status" "$cf"
  [[ $status == 200 ]] || exit 1
  ! grep -Eiq '^x-proxy-cache:[[:space:]]*hit' "$tmp/h" || exit 1
  grep -Eiq '^cache-control:.*no-store' "$tmp/h"
  ! grep -Eiq '^cache-control:.*max-age=[1-9]' "$tmp/h" || exit 1
  if [[ $expected == private ]]; then
    [[ $cf == BYPASS || $cf == DYNAMIC ]] || exit 1
    return
  fi
  [[ $cf == "$expected" || ( $expected == EXPIRED && $cf == MISS ) ]] || exit 1
  ! grep -Eiq '^set-cookie:' "$tmp/h" || exit 1
  grep -q 'name="csrf-token" content=""' "$tmp/b"
  grep -q 'window.userTrackToken = null;' "$tmp/b"
  ! grep -Eq '(data-csrf|name="_token" value)="[^"]' "$tmp/b" || exit 1
  local digest
  digest=$(sha256sum "$tmp/b" | cut -d' ' -f1)
  if [[ $expected == HIT ]]; then [[ $digest == "$marker" ]] || exit 1; else marker=$digest; fi
}
private_cases() {
  check private '' -H 'Cookie: laravel_session=synthetic'
  check private '' -H 'Cookie: remember_web_test=synthetic'
  check private '' -H 'Cookie: test=1'
  check private '' -H 'Authorization: Bearer synthetic'
  check private '?utm_source=edgecheck'
}
read -rp 'Purge this single URL in Cloudflare then press Enter. '
private_cases
check MISS ''
check HIT ''
private_cases
check HIT ''
sleep "$((ttl+2))"
# Either a new MISS or an expired object refetched from origin.
check EXPIRED ''
check HIT ''
read -rp 'Purge this single URL again then press Enter immediately. '
check MISS ''
check HIT ''
start=$SECONDS
read -rp 'Save an approved relevant editorial change now and press Enter immediately after commit. '
check MISS ''
(( SECONDS-start < ttl )) || { echo 'Inconclusive, exceeded TTL'; exit 1; }
echo "Observed MISS within $((SECONDS-start))s of warm HIT. Verify changed text independently."
check HIT ''
