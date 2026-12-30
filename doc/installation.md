# Installation

[Project README](../README.md) · [Documentation home](README.md)

Start with the [Docker Compose quick start](../README.md#quick-start) for a single-container SQLite installation. The same file is available as [compose.production.yaml](../compose.production.yaml). You only need Docker and Docker Compose; the image includes PHP dependencies and built assets.

## Persistent data and ports

The `storage` volume stores your SQLite database and generated application key across restarts and image updates. Keep the volume and key when upgrading. An explicit `APP_KEY` takes priority over automatic key generation.

The quick start binds port `8080` to localhost. If that host port is occupied, use a mapping such as `"127.0.0.1:8585:8080"` and set `APP_URL: http://localhost:8585`. The container's internal port remains `8080` and serves HTTP. Use a reverse proxy for HTTPS.

## HTTPS & reverse proxy

Point your reverse proxy at SplitNest's HTTP port `8080`. Add your public URL and proxy address to the app's `environment` section:

```yaml
      APP_URL: https://splitnest.example.org
      TRUSTED_PROXIES: "10.20.0.10"
      SESSION_SECURE_COOKIE: "true"
```

Replace the URL and IP with your own values. Configure the proxy to forward the original host and `X-Forwarded-Proto: https`, then apply the changes:

```sh
docker compose up -d
```

If your proxy runs on another machine, change the port mapping to `"8080:8080"` so it can reach SplitNest over the network. If it runs on the same host, keep `"127.0.0.1:8080:8080"`. With a proxy in Docker, you can instead connect both containers to a shared Docker network and target `app:8080`.

Open your HTTPS URL and create your administrator account if you haven't already. You can add passkeys on your profile page.

## Use MariaDB instead of SQLite

For a new MariaDB installation, use this Compose file instead of the [SQLite quick start](../README.md#quick-start). Set `DB_PASSWORD` and `MARIADB_ROOT_PASSWORD` in an `.env` file next to it; choose two different strong passwords. No manual application-key generation is needed.

```yaml
services:
  app:
    image: triopsi/splitnest:latest
    restart: unless-stopped
    ports:
      - "127.0.0.1:8080:8080"
    environment:
      APP_URL: http://localhost:8080
      DB_CONNECTION: mariadb
      DB_HOST: db
      DB_PORT: "3306"
      DB_DATABASE: household
      DB_USERNAME: household
      DB_PASSWORD: ${DB_PASSWORD:?Set DB_PASSWORD in .env}
      AUTO_MIGRATE: "true"
      QUEUE_CONNECTION: sync
      SESSION_SECURE_COOKIE: "false"
      LOG_CHANNEL: stderr
    volumes:
      - storage:/var/www/html/storage
    depends_on:
      db:
        condition: service_healthy
  db:
    image: mariadb:11
    restart: unless-stopped
    environment:
      MARIADB_DATABASE: household
      MARIADB_USER: household
      MARIADB_PASSWORD: ${DB_PASSWORD:?Set DB_PASSWORD in .env}
      MARIADB_ROOT_PASSWORD: ${MARIADB_ROOT_PASSWORD:?Set MARIADB_ROOT_PASSWORD in .env}
    volumes:
      - database:/var/lib/mysql
    healthcheck:
      test: ["CMD", "healthcheck.sh", "--connect", "--innodb_initialized"]
      interval: 5s
      timeout: 5s
      retries: 10
volumes:
  storage:
  database:
```

Run `docker compose up -d`, then open [localhost:8080/admin](http://localhost:8080/admin). Use the [HTTPS settings](#https--reverse-proxy) when hosting behind a reverse proxy. Switching an existing SQLite installation to MariaDB requires a separate data migration.

---

[Configuration](configuration.md) · [Updates and backups](administration.md)
