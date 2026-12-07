# argon

argon is a modified version of the [cobalt](https://github.com/imputnet/cobalt) web app,
served at https://argon.blackbeard.club/ and backed by a private cobalt API at https://argon-api.blackbeard.club/.
Both run on the Argon LXC and reach the internet through the Cloudflare tunnel.
It is not affiliated with or endorsed by imput or cobalt.

Based on cobalt web at commit listed in `UPSTREAM_COMMIT`.

## build

```
npm install
npm run build
```

`npm run build` writes the static site to `build/` (not committed).
`itschu.gg/argon` on GitHub Pages only redirects to the new address.
Build settings live in `.env` (`WEB_DEFAULT_API`, `WEB_HOST`); nothing secret goes there.
The API key is entered by each user under settings > instances and stays in their browser.

## deploy

The site is served by an nginx container on the Argon LXC (`deploy/compose.yml`,
`deploy/nginx.conf`, listening on port 9010). nginx sends the cross-origin isolation
headers that in-browser processing needs. To publish the latest `main`, run on the LXC:

```
sh /opt/argon-web/deploy.sh
```

It clones this repo, builds Argon in a `node:22-alpine` container, swaps in the new
`site/` folder and restarts nginx. Pass a branch name to deploy something else.

## changes from cobalt

- renamed to argon; cobalt's logo, mascot (meowbalt), update banners and icons removed
- uses the itschu.gg liquid glass look (`src/argon-theme.css`)
- removed the donate, updates, community, privacy and terms pages and the russian translation
- no sourcemaps
- installs with npm instead of the cobalt pnpm workspace (`.npmrc` sets `legacy-peer-deps`)

## license

Like cobalt's web app, this code is licensed under CC-BY-NC-SA-4.0 (see `LICENSE`).
cobalt branding is not covered by the license and must not be used here.
`version-info/` is cobalt's helper package, licensed under AGPL-3.0.
