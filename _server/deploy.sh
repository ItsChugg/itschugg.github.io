#!/bin/sh
# Brings /srv/itschu.gg/site up to date with GitHub. Run every 2 minutes by itschu-deploy.timer.
# Branch to publish: /etc/itschu-deploy-branch (default: main).
set -eu
BRANCH=$(cat /etc/itschu-deploy-branch 2>/dev/null || echo main)
cd /srv/itschu.gg/site
git fetch --quiet --depth 1 origin "$BRANCH"
if [ "$(git rev-parse HEAD)" != "$(git rev-parse FETCH_HEAD)" ]; then
    git reset --quiet --hard FETCH_HEAD
    git clean --quiet -fdx
    echo "Updated to $(git log -1 --format='%h %s')"
fi
