# Docker Dev Setup

This documents setting up an HMS2 fork using Docker Compose on Ubuntu.

## Prerequisites

- Docker and Docker Compose installed
- Node.js 20+ and npm installed (`curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash - && sudo apt-get install -y nodejs`)
- A FontAwesome Pro token (request from the software team or retrieve from a prod server's `~/.bashrc`)

## First-time setup

### 1. Clone and switch to branch

```bash
git clone --recurse-submodules https://github.com/NottingHack/hms2.git
cd hms2
git checkout somakeit-dev
```

### 2. Build the Docker image and start containers

```bash
sudo docker compose build
sudo docker compose up -d
```

The `hms-db-init` container will automatically:
- Copy `.env.docker` to `.env` (if no `.env` exists)
- Fix storage/cache/public directory permissions
- Run `composer install`
- Generate `APP_KEY`
- Run database migrations and seeders
- Install Passport keys
- Generate `resources/js/ziggy.js`

Wait for it to finish:

```bash
sudo docker compose logs -f hms-db-init
```

You'll see it exit once complete. The web container will be serving at `http://<host>:8080`.

### 3. Build frontend assets

FontAwesome Pro requires a token. Set it, then build:

```bash
export FONTAWESOME_TOKEN=your-token-here
npm install
npm run development
```

To persist the token across sessions:

```bash
echo "export FONTAWESOME_TOKEN=your-token-here" >> ~/.bashrc
```

### 4. Access the app

- URL: `http://<your-host>:8080`
- Default login: `admin` / `admin`

## Subsequent starts

After the first-time setup, just:

```bash
sudo docker compose up -d
```

`hms-db-init` will re-run but is safe to re-run — it skips `key:generate` if `APP_KEY` is already set, and `migrate` is idempotent.

## Customising `.env`

The init container copies `.env.docker` to `.env` only if `.env` does not already exist. To customise your environment (e.g. change `APP_URL`), edit `.env` directly after first run. `.env` is gitignored and will not be overwritten.

Key differences between `.env.docker` and `.env.example`:

| Setting | `.env.docker` value | Reason |
|---|---|---|
| `DB_HOST` | `hms-mysql` | Docker service name |
| `DB_USERNAME` | `root` | MariaDB container default |
| `DB_PASSWORD` | *(empty)* | MariaDB container has no root password |
| `REDIS_HOST` | `hms-redis` | Docker service name |
| `PASSWORDSTORE` | `doctrine` | No Kerberos in Docker dev setup |
| `MAIL_MAILER` | `log` | Emails written to `storage/logs/` instead of sent |
| `BROADCAST_CONNECTION` | `log` | No Pusher/Soketi in Docker dev setup |

## Viewing emails

With `MAIL_MAILER=log`, all emails are written to `storage/logs/laravel-YYYY-MM-DD.log`. Tail it to see what would have been sent:

```bash
tail -f storage/logs/laravel-$(date +%Y-%m-%d).log
```

## Troubleshooting

**Permission denied errors from the web container:**
```bash
sudo chmod -R 777 storage bootstrap/cache
```

**Ziggy route file missing:**
```bash
sudo docker compose exec -u root hms-web php /var/www/artisan ziggy:generate
```

**Reset and re-run database init:**
```bash
sudo docker compose rm -f hms-db-init
sudo docker compose up hms-db-init
```

---

## Production considerations

The Docker setup makes several dev-only compromises that must **not** be carried into production:

| Area | Dev shortcut | Prod requirement |
|---|---|---|
| DB password | Empty root password | Strong password; dedicated non-root DB user |
| `PASSWORDSTORE` | `doctrine` (local DB) | `kerberos` with valid keytab |
| `APP_DEBUG` | `true` | `false` — never expose stack traces |
| `DOCTRINE_PROXY_AUTOGENERATE` | `true` | `false` — pre-generate proxies at deploy time |
| `APP_ENV` | `local` | `production` |
| `MAIL_MAILER` | `log` | Real mailer (smtp/mailgun) |
| Directory permissions | `chmod 777` | Owned by the web process user with minimal permissions |
| `hms-db-init` user | `root` | Not applicable — prod uses a proper deploy process |
| Assets | Built locally with dev token | Built in CI with the FontAwesome token stored as a CI secret |

### Prod deploy checklist

- Run `composer install --no-dev --optimize-autoloader` (no dev dependencies, optimised autoloader)
- Run `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache`
- Run `php artisan doctrine:generate:proxies` and set `DOCTRINE_PROXY_AUTOGENERATE=false`
- Build assets via CI: `npm ci && npm run production`
- Set `APP_KEY` from a secure secret store — do not regenerate on each deploy
- Ensure `storage/` and `bootstrap/cache/` are writable only by the web process user, not world-writable
- Store the FontAwesome token as a CI/CD secret (GitHub Actions secret, etc.), not in any file committed to the repo
