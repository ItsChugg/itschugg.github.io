-- =====================================================================
-- Omniverse shared map: database setup for Supabase
-- Run this once in your Supabase project: SQL Editor > New query > paste > Run.
-- It is safe to run again later; it only creates what is missing and
-- replaces the functions with the latest version.
-- =====================================================================

-- Who may edit. One row per Discord account, by Discord user ID.
create table if not exists public.omniverse_editors (
  discord_id text primary key,
  note       text,                                   -- who this is, for your own reference
  added_at   timestamptz not null default now()
);

-- The shared map. The editor uses the row with id 'main'.
create table if not exists public.omniverse_maps (
  id         text primary key,
  data       jsonb not null,
  version    integer not null default 1,
  updated_at timestamptz not null default now(),
  updated_by text
);

-- Every saved version, so a bad edit can always be rolled back.
create table if not exists public.omniverse_history (
  id       bigint generated always as identity primary key,
  map_id   text not null,
  version  integer not null,
  data     jsonb not null,
  saved_at timestamptz not null default now(),
  saved_by text
);
create index if not exists omniverse_history_map_version on public.omniverse_history (map_id, version desc);

alter table public.omniverse_editors enable row level security;
alter table public.omniverse_maps    enable row level security;
alter table public.omniverse_history enable row level security;

-- ---------------------------------------------------------------------
-- Helpers. These run with the owner's rights so they can read the
-- signed-in person's Discord ID from auth.identities, which the website
-- itself is not allowed to read.
-- ---------------------------------------------------------------------
create or replace function public.omniverse_discord_id()
returns text
language sql stable security definer
set search_path = ''
as $$
  select i.provider_id
  from auth.identities i
  where i.user_id = auth.uid() and i.provider = 'discord'
  limit 1
$$;

create or replace function public.omniverse_is_editor()
returns boolean
language sql stable security definer
set search_path = ''
as $$
  select exists (
    select 1 from public.omniverse_editors e
    where e.discord_id = public.omniverse_discord_id()
  )
$$;

-- What the editor asks after you sign in: your Discord ID and whether you can edit.
create or replace function public.omniverse_whoami()
returns table (discord_id text, is_editor boolean)
language sql stable security definer
set search_path = ''
as $$
  select public.omniverse_discord_id(), public.omniverse_is_editor()
$$;

-- Saving. p_base is the version the editor started from.
-- If someone else saved in the meantime, nothing is written and ok = false,
-- so the editor can ask what to do. p_base = -1 means "overwrite anyway".
create or replace function public.omniverse_save(p_map text, p_data jsonb, p_base integer)
returns table (ok boolean, version integer, updated_at timestamptz, updated_by text)
language plpgsql volatile security definer
set search_path = ''
as $$
declare
  cur  public.omniverse_maps%rowtype;
  who  text;
  newv integer;
begin
  if auth.uid() is null or not public.omniverse_is_editor() then
    raise exception 'Only approved editors can save the shared map.' using errcode = '42501';
  end if;
  if p_data is null or jsonb_typeof(p_data) <> 'object' or p_data->>'format' is distinct from 'omniverse-map' then
    raise exception 'That is not an omniverse map.' using errcode = '22023';
  end if;
  if octet_length(p_data::text) > 5000000 then
    raise exception 'The map is too large to save (over 5 MB).' using errcode = '54000';
  end if;

  select coalesce(
           u.raw_user_meta_data->'custom_claims'->>'global_name',
           u.raw_user_meta_data->>'full_name',
           u.raw_user_meta_data->>'name',
           'Someone')
    into who
  from auth.users u where u.id = auth.uid();

  select * into cur from public.omniverse_maps m where m.id = p_map for update;

  if not found then
    newv := 1;
    insert into public.omniverse_maps (id, data, version, updated_at, updated_by)
    values (p_map, p_data, newv, now(), who);
  elsif p_base <> -1 and cur.version <> p_base then
    return query select false, cur.version, cur.updated_at, cur.updated_by;
    return;
  else
    newv := cur.version + 1;
    update public.omniverse_maps m
       set data = p_data, version = newv, updated_at = now(), updated_by = who
     where m.id = p_map;
  end if;

  insert into public.omniverse_history (map_id, version, data, saved_by)
  values (p_map, newv, p_data, who);

  -- Keep the newest 500 versions of each map.
  delete from public.omniverse_history h
   where h.map_id = p_map
     and h.version <= newv - 500;

  return query select true, newv, now(), who;
end
$$;

-- ---------------------------------------------------------------------
-- Who can do what
-- ---------------------------------------------------------------------
-- Anyone (even signed out) can view the shared map.
drop policy if exists "anyone can view the map" on public.omniverse_maps;
create policy "anyone can view the map" on public.omniverse_maps
  for select to anon, authenticated using (true);

-- Only editors can see the version history.
drop policy if exists "editors can view history" on public.omniverse_history;
create policy "editors can view history" on public.omniverse_history
  for select to authenticated using (public.omniverse_is_editor());

-- No policies on omniverse_editors: the website cannot read or change the list.
-- Nobody can write to the tables directly; saving only goes through omniverse_save().

-- Newer Supabase projects no longer expose tables and functions automatically,
-- so grant exactly what the editor needs.
revoke all on public.omniverse_editors from anon, authenticated;
revoke all on public.omniverse_maps    from anon, authenticated;
revoke all on public.omniverse_history from anon, authenticated;
grant select on public.omniverse_maps    to anon, authenticated;
grant select on public.omniverse_history to authenticated;

revoke all on function public.omniverse_discord_id()                 from public, anon, authenticated;
revoke all on function public.omniverse_is_editor()                  from public, anon, authenticated;
revoke all on function public.omniverse_whoami()                     from public, anon;
revoke all on function public.omniverse_save(text, jsonb, integer)   from public, anon;
grant execute on function public.omniverse_discord_id()               to authenticated;
grant execute on function public.omniverse_is_editor()                to authenticated;
grant execute on function public.omniverse_whoami()                   to authenticated;
grant execute on function public.omniverse_save(text, jsonb, integer) to authenticated;

-- ---------------------------------------------------------------------
-- Editors. Put your own Discord user ID here, plus anyone else's.
-- To add someone later, run another insert like this one.
-- To remove someone:  delete from public.omniverse_editors where discord_id = '...';
-- ---------------------------------------------------------------------
-- insert into public.omniverse_editors (discord_id, note) values
--   ('YOUR_DISCORD_ID', 'Russell')
-- on conflict (discord_id) do nothing;
