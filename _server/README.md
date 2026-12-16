# Server setup for itschu.gg

The site is served from the `itschu.gg` container (LXC 1026, 192.168.3.26) by Apache with PHP,
reached from the internet through the Cloudflare tunnel. GitHub is still where the site is edited:
the container pulls the newest commit every 2 minutes, so pushing to `main` publishes it.

* Website files: `/srv/itschu.gg/site` (a copy of this repo, owned by user `deploy`)
* Auto update: `itschu-deploy.timer` runs `/usr/local/bin/itschu-deploy`
  (branch to publish is in `/etc/itschu-deploy-branch`; see a run with `journalctl -u itschu-deploy`)
* Apache site: `/etc/apache2/sites-available/itschu.gg.conf`
* Omniverse settings (catchphrase, usernames): `/etc/omniverse/config.php`
* Omniverse map, history and logins: `/var/lib/omniverse`

To rebuild a container from scratch: copy this folder in and run `sh setup.sh`.

Back up `/var/lib/omniverse` (the shared map) and `/etc/omniverse/config.php`; everything else
comes from GitHub.
