# Omniverse shared map setup

The editor lives at `https://itschu.gg/omniverse/`. Until `config.js` is filled in, it works on its own, saving to files and the browser like before. These steps turn on Discord login and the shared map. It takes about 15 minutes, and everything used here is free.

## 1. Make the Supabase project

1. Go to https://supabase.com, sign up (you can sign in with GitHub), and click **New project**.
2. Give it a name like `omniverse`, set a database password (save it somewhere, you won't need it day to day), pick the region closest to you, and create it.
3. Once it's ready, open **Project Settings > API Keys** and keep that tab open. You need the **Project URL** and the **publishable key** (starts with `sb_publishable_`). If you only see the older "anon" key, that one works too. Do not use the secret or service_role key anywhere on the site.

## 2. Make the Discord app

1. Go to https://discord.com/developers/applications and click **New Application**. Name it `Omniverse` (this is the name people see when they log in).
2. Open **OAuth2** in the left menu.
3. Under **Redirects**, click **Add Redirect** and paste:
   `https://YOUR-PROJECT-REF.supabase.co/auth/v1/callback`
   You can copy the exact address from Supabase in the next step, it's shown on the Discord provider page.
4. Click **Save Changes**, then copy the **Client ID** and the **Client Secret** (click Reset Secret if it's hidden).

## 3. Turn on Discord login in Supabase

1. In Supabase, go to **Authentication**, then **Providers** (under Configuration), and open **Discord**.
2. Switch it on, paste the Client ID and Client Secret, and save. This page also shows the Callback URL to put in Discord (step 2.3).
3. Go to **Authentication > URL Configuration**.
   * Set **Site URL** to `https://itschu.gg/omniverse/`
   * Under **Redirect URLs**, add `https://itschu.gg/omniverse/`
   Without this, Discord sends people back to the wrong page after they log in.

## 4. Create the tables

1. In Supabase, open the **SQL Editor**, click **New query**, paste everything from `supabase-setup.sql`, and click **Run**.
2. Add yourself (and anyone else) as an editor. Swap in the real Discord user IDs and run:

```sql
insert into public.omniverse_editors (discord_id, note) values
  ('123456789012345678', 'Russell')
on conflict (discord_id) do nothing;
```

To find a Discord user ID: Discord **Settings > Advanced > Developer Mode** on, then right-click someone's name and pick **Copy User ID**.

To remove an editor later:

```sql
delete from public.omniverse_editors where discord_id = '123456789012345678';
```

You can also manage this list in the **Table Editor** (table `omniverse_editors`).

## 5. Point the site at Supabase

Edit `omniverse/config.js` in this repo and fill in the two values from step 1:

```js
window.OMNIVERSE_CLOUD = {
  url: 'https://YOUR-PROJECT-REF.supabase.co',
  key: 'sb_publishable_...',
  map: 'main'
};
```

The publishable key is meant to be public, so it's fine in the repo. What people can do is decided by the database rules from step 4, not by the key.

Commit and push, wait a minute for GitHub Pages, then open `https://itschu.gg/omniverse/`, click **Sign in with Discord**, and use **Open** to upload your current `.omniverse.json` file. That becomes the shared map.

## How it behaves

* **Anyone** can open the page and look at the shared map without logging in. They can poke around, but nothing they change is saved.
* **Editors** (Discord IDs in `omniverse_editors`) save automatically about a second after each change. The badge next to your name shows Saved, Saving, Unsaved changes, or Offline.
* **Other people's changes** show up on their own within about 15 seconds.
* **Two editors at once:** if someone saved while you were editing, you're asked whether to load theirs (your version is downloaded as a file first) or keep yours.
* **History** (editors only) lists the last 500 saved versions. Restore puts an old one back as the newest version, so nothing is ever lost.
* If your internet drops, your changes stay in the browser and are saved when you come back, even after closing the tab.

## Things to know

* Free Supabase projects pause after about a week with almost no visits. Your data is kept. If that happens the page will say it can't reach the shared map; log in to Supabase and click **Resume project**.
* Logging in asks Discord for your username, avatar and email. Only the editor's display name is stored with each save.
