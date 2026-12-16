#!/bin/sh
# Sets up a fresh Debian 13 container to serve itschu.gg. Safe to run again.
# Usage (as root, inside the container):  sh setup.sh [branch]
set -eu
BRANCH=${1:-main}
REPO=https://github.com/ItsChugg/itschugg.github.io.git
HERE=$(cd "$(dirname "$0")" && pwd)

apt-get update -q
DEBIAN_FRONTEND=noninteractive apt-get install -yq apache2 libapache2-mod-php php-mbstring git ca-certificates

id deploy >/dev/null 2>&1 || useradd --system --home /srv/itschu.gg --shell /usr/sbin/nologin deploy
mkdir -p /srv/itschu.gg
chown deploy:deploy /srv/itschu.gg
if [ ! -d /srv/itschu.gg/site/.git ]; then
    runuser -u deploy -- git clone --quiet --depth 1 --branch "$BRANCH" "$REPO" /srv/itschu.gg/site
fi
echo "$BRANCH" > /etc/itschu-deploy-branch

install -m 755 "$HERE/deploy.sh" /usr/local/bin/itschu-deploy
install -m 644 "$HERE/itschu-deploy.service" "$HERE/itschu-deploy.timer" /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now itschu-deploy.timer

# Omniverse: settings outside the website, data folder for the map and logins
mkdir -p /etc/omniverse /var/lib/omniverse
[ -f /etc/omniverse/config.php ] || install -m 640 -o root -g www-data /srv/itschu.gg/site/omniverse/config.example.php /etc/omniverse/config.php
chown www-data:www-data /var/lib/omniverse
chmod 750 /var/lib/omniverse

# PHP: hide version, allow the 5 MB map
for d in /etc/php/*/apache2/conf.d; do
    printf '%s\n' 'expose_php = Off' 'post_max_size = 8M' 'session.upload_progress.enabled = Off' > "$d/90-itschu.ini"
done

install -m 644 "$HERE/itschu.gg.conf" /etc/apache2/sites-available/itschu.gg.conf
a2enmod -q rewrite headers
a2dissite -q 000-default || true
a2ensite -q itschu.gg
sed -i 's/^ServerTokens .*/ServerTokens Prod/; s/^ServerSignature .*/ServerSignature Off/' /etc/apache2/conf-available/security.conf
apache2ctl configtest
systemctl reload apache2 || systemctl restart apache2
echo "Done. Edit /etc/omniverse/config.php to set the catchphrase and usernames."
