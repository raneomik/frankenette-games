#!/usr/bin/env bash
# indexnow.sh — tells IndexNow engines (Bing, Seznam, Yandex, Naver...) about the URLs of the sitemap;
# Google does not take part (Search Console only). deploy.sh runs it after each deployment, with the
# INDEXNOW_KEY of app.env (the key the app serves as $APP_URL/<key>.txt). By hand, on the VPS:
#   APP_URL=https://minigames.raneomik.fr INDEXNOW_KEY=… bash indexnow.sh
# Needs curl and jq.
set -euo pipefail

: "${APP_URL:?APP_URL is missing}" "${INDEXNOW_KEY:?INDEXNOW_KEY is missing}"
host=${APP_URL#https://}; host=${host%%/*}

# <loc> only: the hreflang links repeat the same URLs
urls=$(curl -fsS --max-time 10 "$APP_URL/sitemap.xml" | grep -o '<loc>[^<]*' | sed 's/<loc>//' | jq -R . | jq -sc .) \
  || { echo "no <loc> read from $APP_URL/sitemap.xml" >&2; exit 1; }

payload=$(jq -nc --arg host "$host" --arg key "$INDEXNOW_KEY" --arg loc "$APP_URL/$INDEXNOW_KEY.txt" --argjson urls "$urls" \
  '{host: $host, key: $key, keyLocation: $loc, urlList: $urls}')

# 200: accepted, 202: accepted while the key is being verified (first submission)
status=$(curl -sS -o /dev/stderr -w '%{http_code}' --max-time 15 -X POST https://api.indexnow.org/IndexNow \
  -H 'Content-Type: application/json; charset=utf-8' -d "$payload")
echo "IndexNow: HTTP $status for $(jq length <<<"$urls") URLs"
[[ $status == 200 || $status == 202 ]]
