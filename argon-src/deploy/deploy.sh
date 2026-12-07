#!/bin/sh
# Builds argon from GitHub and publishes it to /opt/argon-web/site.
# Run on the Argon LXC as root:  sh /opt/argon-web/deploy.sh [branch]
set -eu
BRANCH="${1:-main}"
WEB=/opt/argon-web
SRC="$WEB/src"

if [ -d "$SRC/.git" ]; then
    git -C "$SRC" fetch --depth 1 origin "$BRANCH"
    git -C "$SRC" checkout -q -B "$BRANCH" FETCH_HEAD
else
    git clone -q --depth 1 --branch "$BRANCH" https://github.com/ItsChugg/itschugg.github.io "$SRC"
fi

docker run --rm -v "$SRC/argon-src:/app" -w /app node:22-alpine \
    sh -c "npm ci --no-audit --no-fund && npm run build"

rm -rf "$WEB/site.new"
cp -r "$SRC/argon-src/build" "$WEB/site.new"
rm -rf "$WEB/site.old"
[ -d "$WEB/site" ] && mv "$WEB/site" "$WEB/site.old"
mv "$WEB/site.new" "$WEB/site"
cp "$SRC/argon-src/deploy/nginx.conf" "$SRC/argon-src/deploy/compose.yml" "$WEB/"
# recreate so the bind mount picks up the new site folder
cd "$WEB" && docker compose up -d --force-recreate
echo "argon web deployed from $BRANCH ($(git -C "$SRC" rev-parse --short HEAD))"
