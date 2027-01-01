# Gate Sync

A [Pelican Panel](https://pelican.dev) plugin that assigns each game server a subdomain and syncs it to a [Minekube Gate](https://github.com/minekube/gate) reverse proxy's `config.yml`. Players connect to `survival.mc.example.com` instead of an `ip:port`.

The plugin writes Gate's config directly on a shared volume so Gate hot-reloads it. It replaces the old `gate-pelican-sync` custom image and Flask webhook, letting you run the stock `ghcr.io/minekube/gate` image without per-egg variables.

## Features

- Per-server subdomain field in both the admin server page and the client panel, shown only on servers whose egg matches the configured tags (`minecraft` or `gate` by default).
- Automatic Gate Lite route sync when a subdomain is changed, a server is deleted, or a server's primary allocation IP or port changes.
- Syncs the server's primary allocation display address (`ip_alias` and `show_port`) so Pelican's Console and Server List show the Gate subdomain without a port suffix, and restores the original alias if the subdomain, primary allocation, or server is removed.
- Only `config.lite.routes` is touched; `bind`, `onlineMode`, `api`, and all other Gate keys stay intact.
- Locked atomic writes (unique temp file and rename) so Gate never reads a partial file.
- One globally unique subdomain per server (`a–z`, `0–9`, max 63 characters).

## How it works

Whenever a subdomain, primary allocation, or server changes, the plugin rebuilds the full routes list from the database and writes `config.yml`. Gate watches the file and hot-reloads.

Each route maps `{ host: <subdomain><suffix>, backend: <allocation ip>:<port> }` (for example, `survival.mc.example.com` to `10.0.0.10:25568`, with IPv6 backends bracketed).

## Requirements

- Pelican Panel (Filament v4).
- Minekube Gate running in Lite mode with config hot-reload enabled (the default). See `examples/docker-compose.gate.yml`.
- Gate's config directory mounted read-write into the panel container so the plugin can write `config.yml`.

> Networked or multi-node storage (Docker Swarm + CephFS/NFS): Gate relies on inotify for hot-reloading and has no reload API or signal. Because CephFS and NFS do not deliver inotify events across nodes, a write from the panel's node will not wake Gate on another node. Run a small stock-image relay on each node to copy the shared config to a node-local file that Gate watches instead. See `examples/swarm-gate-relay.yml`.

## Installation

### Pelican Hub (recommended)

Once listed on the Hub, install it from Admin → Plugins and run migrations if prompted.

### Manual

Pelican requires the plugin folder to be named `gate-sync` (matching `id` in `plugin.json`). Do not install from the raw GitHub archive URL: GitHub extracts to `<repo>-<branch>` (such as `pelican-gate-plugin-gate-sync-plugin`), which Pelican rejects with *"Plugin id mismatch for folder name"*.

1. Clone the repository into a folder named `gate-sync` inside your panel's `plugins` directory:
   ```bash
   cd /var/www/pelican/plugins   # your panel's plugins dir
   git clone -b gate-sync-plugin \
     https://github.com/ZiadAbdelati/pelican-gate-plugin.git gate-sync
   ```
   If the panel runs in Docker, clone into the host directory mounted to `plugins/` and run the next command with `docker compose exec <panel-service> ...`.
2. Install the plugin to pull `symfony/yaml` and run the migrations:
   ```bash
   php artisan p:plugin:install   # select "gate-sync"
   ```
3. Mount Gate's config directory read-write into the panel container:
   ```yaml
   volumes:
     - /var/lib/gate:/var/lib/gate
   ```

## Configuration

Open Admin → Plugins → Gate Sync → Settings.

| Setting | Env var | Example | Meaning |
| --- | --- | --- | --- |
| Domain suffix | `GATESYNC_DOMAIN_SUFFIX` | `.mc.example.com` | Appended to each subdomain to form the route host. |
| Gate config path | `GATESYNC_CONFIG_PATH` | `/var/lib/gate/config.yml` | Path to Gate's `config.yml` inside the panel container. |
| Allowed egg tags | `GATESYNC_ALLOWED_EGG_TAGS` | `minecraft,gate` | Only show Gate Subdomain on servers whose egg has at least one matching tag. Leave empty to show on all servers. |

Saving settings rewrites the config immediately and reports any write errors, so you can also use it to force a resync.

## Usage

- Admin: open a server in the admin area, then create or edit the entry in the Gate Subdomain panel.
- Server owner / subuser: open Gate Subdomain in the client panel, enter a subdomain (lowercase letters and numbers, up to 63 characters), and save. Subusers need `allocation.read` to view the address and `allocation.update` to change it.

Servers without a subdomain have no route. By default, Gate Subdomain only appears on servers whose egg is tagged `minecraft` or `gate` (configurable in plugin settings). Wildcard allocation IPs (`0.0.0.0` and `::`) are skipped, though owners and admins can still view and remove an existing subdomain if a server's egg or allocation later changes.

## Example Gate base config

You manage this file; the plugin only updates `config.lite.routes`.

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

If the file does not exist yet, the plugin creates a minimal valid one.

## Development

Route building and config writing have standalone unit tests:

```bash
composer install
vendor/bin/phpunit
```

The Filament UI, migrations, and Eloquent event hooks require a live Pelican panel to test.

## License

MIT. See [LICENSE](LICENSE).
