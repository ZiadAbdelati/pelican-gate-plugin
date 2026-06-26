# Gate Sync — Pelican Panel plugin

A [Pelican Panel](https://pelican.dev) plugin that gives each game server a
**subdomain** and keeps a [Minekube Gate](https://github.com/minekube/gate)
reverse proxy's `config.yml` in sync automatically — so players connect to
`survival.mc.example.com` instead of an `ip:port`.

It writes Gate's config file directly (on a shared volume) and lets Gate
hot-reload it. No webhook, no custom Gate image, no per-egg variables.

> Successor to the `gate-pelican-sync` custom image + Flask webhook. Everything
> that setup did now lives in this plugin, and you run the **vanilla**
> `ghcr.io/minekube/gate` image.

---

## Features

- **Per-server subdomain field**, editable by admins on the server page and by
  server owners in their client panel — no egg editing, works on every egg.
- **Automatic Gate Lite route sync** on every relevant change: subdomain
  added/edited/removed, server deleted, or a server's allocation (IP/port)
  changing.
- **Non-destructive config writes** — only the `config.lite.routes` block is
  managed. Your `bind`, `onlineMode`, `api`, and any other Gate keys are left
  exactly as you wrote them.
- **Atomic writes** (temp file + rename) so Gate never reads a half-written file.
- **One subdomain per server**, validated (`a–z`, `0–9`) and globally unique so
  two servers can't claim the same hostname.

## How it works

```
Set/clear a subdomain (admin or client UI)
        │
        ▼
 plugin regenerates the FULL routes list from every stored
 subdomain + each server's primary allocation
        │
        ▼
 writes config.yml atomically to the shared volume
        │
        ▼
 Gate watches the file and hot-reloads — players route instantly
```

Each route is `{ host: <subdomain><suffix>, backend: <allocation ip>:<port> }`,
e.g. `survival.mc.example.com → 10.0.0.10:25568`.

## Requirements

- Pelican Panel (Filament v4 era).
- A running Minekube Gate instance with **Lite mode** and config hot-reload
  (the default). See `examples/docker-compose.gate.yml`.
- A filesystem path to Gate's `config.yml` that **the panel container can write
  to** — i.e. mount Gate's config directory into the panel container too.

## Installation

### Via the Pelican Hub (recommended)

If/when listed on the Hub, install it from **Admin → Plugins** with one click,
then run migrations if prompted.

### Manual

1. Copy this plugin into your panel so the path is `<panel>/plugins/gate-sync`
   (the folder name **must** be `gate-sync`, matching the plugin id).
2. The panel installs the declared composer dependency (`symfony/yaml`) and
   auto-discovers the plugin. Run migrations:
   ```bash
   php artisan migrate
   ```
3. Mount Gate's config directory into the **panel** container, read-write, so
   the plugin can write `config.yml`. Example (panel compose service):
   ```yaml
   volumes:
     - /var/lib/gate:/var/lib/gate
   ```

## Configuration

In the panel: **Admin → Plugins → Gate Sync → Settings**.

| Setting | Env var | Example | Meaning |
| --- | --- | --- | --- |
| Domain suffix | `GATESYNC_DOMAIN_SUFFIX` | `.mc.example.com` | Appended to every subdomain to form the route host. |
| Gate config path | `GATESYNC_CONFIG_PATH` | `/var/lib/gate/config.yml` | Absolute path to Gate's `config.yml` **as the panel container sees it**. |

Saving settings immediately rewrites the config (and reports any write failure),
so it doubles as a "resync now" button.

## Usage

- **Admin:** open a server in the admin area → the **Gate Subdomain** panel →
  create/edit. The full hostname (`<subdomain><suffix>`) is shown.
- **Server owner:** in the client panel, open **Gate Subdomain**, enter a
  subdomain (lowercase letters/numbers), and save. The address preview shows the
  full hostname. Available only while the server has a valid (non-wildcard)
  allocation.

A server with no subdomain set simply has no route. Wildcard allocation IPs
(`0.0.0.0` / `::`) are skipped.

## Example Gate base config

You own this file; the plugin only manages `config.lite.routes`.

```yaml
config:
  bind: 0.0.0.0:25565
  onlineMode: true
  lite:
    enabled: true
    routes: []        # managed by the plugin
  api:
    bind: localhost:8080
    enabled: true
```

If the file doesn't exist yet, the plugin creates a minimal valid one.

## Migrating from gate-pelican-sync

1. Install this plugin and set the two settings above.
2. Swap your `gate` service to vanilla `ghcr.io/minekube/gate`
   (see `examples/docker-compose.gate.yml`), keeping the same volume + base
   `config.yml`.
3. Mount the Gate config directory into the panel container (read-write).
4. Remove the old webhook port and the Pelican webhook configuration.
5. Re-enter each server's subdomain in the new UI (existing values are not
   imported).

## Development

The route-building and config-writing logic is covered by unit tests that run
without a panel:

```bash
composer install
vendor/bin/phpunit
```

The Filament UI, migration, and Eloquent event wiring require a live Pelican
panel to exercise.

## License

MIT — see [LICENSE](LICENSE).
