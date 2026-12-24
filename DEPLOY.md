# Hostinger VPS Deployment Guide (`theo.clevawave.com`)

This project is pre-configured to deploy as a Docker Compose stack under `/docker/theogratia` behind your existing **Traefik** reverse proxy and **PostgreSQL 16 (`postgres-age-pgvector`)** container.

---

## 1. Point DNS for `theo.clevawave.com`
In your DNS zone for `clevawave.com`, add an **A** record:
- **Type:** `A`
- **Name:** `theo`
- **Value:** `187.124.47.214`

---

## 2. Check Exact Docker Network, Postgres Container & Traefik Resolver on VPS
Run these commands on your VPS (or ask your Hostinger VPS AI assistant to run them):

```bash
docker network ls
docker ps --format "table {{.Names}}\t{{.Image}}\t{{.Networks}}"
grep -E "entrypoints|certificatesresolvers|certresolver" /docker/traefik/docker-compose.yml /docker/traefik/*.yml 2>/dev/null
```

Note down:
- **`TRAEFIK_NETWORK`** (the network attached to `traefik`, e.g. `traefik_default`)
- **`TRAEFIK_CERT_RESOLVER`** (the resolver name in Traefik, e.g. `letsencrypt` or `mytlschallenge`)
- **`POSTGRES_NETWORK`** (the network attached to `postgres-age-pgvector`)
- **`DB_HOST`** (the container name of `postgres-age-pgvector`)

---

## 3. Create the App Database on `postgres-age-pgvector`
```bash
docker exec -it <postgres-container-name> psql -U postgres -c "CREATE DATABASE theogratia;"
docker exec -it <postgres-container-name> psql -U postgres -d theogratia -c "CREATE EXTENSION IF NOT EXISTS vector; CREATE EXTENSION IF NOT EXISTS age;"
```

---

## 4. Clone & Configure `/docker/theogratia`
```bash
mkdir -p /docker/theogratia
cd /docker/theogratia
git clone <YOUR_GIT_REPO_URL> .

cp .env.production.example .env
```

Edit `.env` and fill in:
- `TRAEFIK_NETWORK`, `TRAEFIK_CERT_RESOLVER`, `POSTGRES_NETWORK`
- `DB_HOST`, `DB_DATABASE=theogratia`, `DB_USERNAME`, `DB_PASSWORD`
- `REVERB_APP_KEY` and `REVERB_APP_SECRET` (any random 32-char strings)

---

## 5. Build & Start on VPS (Required if Docker Manager skips `build:`)
If Hostinger Docker Manager does not run `docker compose build`, build the `app` and `nginx` images once on the VPS before clicking Deploy/Redeploy:

```bash
cd /docker/theogratia
bash scripts/vps-build-and-deploy.sh
```

Or manually:
```bash
docker compose build app nginx
docker compose up -d
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --force
docker compose exec app php artisan optimize
```

*(Alternatively, set `APP_IMAGE` and `NGINX_IMAGE` in `.env` to the prebuilt GHCR images produced by `.github/workflows/docker-images.yml`.)*

---

## 6. Post-Deploy Checks
1. Open **`https://theo.clevawave.com`** and log in.
2. In **Settings → Integrations → External PostgreSQL Connection**, enter your internal Docker Postgres details (`Host: <postgres-container-name>`, `Port: 5432`, `Database: theogratia`, `SSL Mode: disable`) and test connection.
3. In **AI Management → Knowledge Base**, confirm **PostgreSQL**, **pgvector**, and **Apache AGE** all show **Active**.
4. For **Telegram** on a live HTTPS domain, you can either keep using the Telegram webhook (`https://theo.clevawave.com/webhooks/telegram`) or add a `telegram-poller` service running `php artisan telegram:poll`.
