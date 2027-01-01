<p align="center">
  <img src="public/brand/fairsnug-icon.svg" alt="FairSnug logo" width="96" height="96">
</p>

<h1 align="center">FairSnug</h1>

> **SplitNest is now FairSnug.** Same project, new name. New releases use `triopsi/fairsnug` and `ghcr.io/triopsi/fairsnug`. Existing users: follow the [rename and update instructions](doc/administration.md#moving-from-splitnest-to-fairsnug) and keep your database, volumes and application key.

<p align="center">
  <b>Shared expenses. Fair contributions.</b><br>
  Household budgeting, cost splitting and monthly PDF statements for shared homes.
</p>

<p align="center">
  <a href="LICENCE"><img src="https://img.shields.io/badge/License-MIT-3da639" alt="MIT License"></a>
  <a href="https://github.com/triopsi/FairSnug/actions/workflows/tests.yml"><img src="https://github.com/triopsi/FairSnug/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <a href="https://github.com/triopsi/FairSnug/actions/workflows/build.yml"><img src="https://github.com/triopsi/FairSnug/actions/workflows/build.yml/badge.svg" alt="Build"></a>
  <a href="https://github.com/triopsi/FairSnug/releases"><img src="https://img.shields.io/github/v/release/triopsi/FairSnug" alt="GitHub release (latest by date)"></a>
</p>

FairSnug helps shared households split expenses fairly, track their budget and create monthly statements. Available in English and German, with passwordless sign-in using passkeys.

[![FairSnug preview: monthly overview, shared cost breakdown, year planning, PDF statements and passkey sign-in](.github/assets/splitnest-preview.png)](.github/assets/splitnest-preview.png)

The screenshots show the previous SplitNest branding.

[Quick start](#quick-start) · [Features](#features) · [Documentation](doc/README.md) · [Releases](https://github.com/triopsi/FairSnug/releases)

## Features

- **Fair cost splitting:** equal, percentage-based, income-weighted or personal shares.
- **Household planning:** recurring costs, scheduled price changes, monthly distribution and annual forecasts.
- **Budgets and savings:** earmarked receipts, reimbursements, reserves and joint-account contributions.
- **Clear dashboards:** monthly/yearly overviews, account-balance forecasts and a customizable widget layout that works on phones and tablets.
- **Monthly statements:** PDF previews, saved closings, participant-specific e-mails, reminders and optional automatic closing.
- **CSV import/export:** move cost configurations with a reviewed import and a choice of import modes.
- **Household administration:** invitations, participant archiving, backups and console user management.
- **English and German**, plus passwordless sign-in with passkeys.

## Quick start

You need [Docker with Docker Compose](https://docs.docker.com/get-started/get-docker/).

**1. Create a folder for FairSnug and save this as `compose.yaml`:**

```yaml
services:
  app:
    image: triopsi/fairsnug:latest
    restart: unless-stopped
    ports:
      - "127.0.0.1:8080:8080"
    environment:
      APP_URL: http://localhost:8080
      DB_CONNECTION: sqlite
      DB_DATABASE: /var/www/html/storage/database.sqlite
      AUTO_MIGRATE: "true"
      QUEUE_CONNECTION: sync
      SESSION_SECURE_COOKIE: "false"
      LOG_CHANNEL: stderr
    volumes:
      - storage:/var/www/html/storage

volumes:
  storage:
```

**2. Start FairSnug in that folder:**

```sh
docker compose up -d
```

**3. Open [localhost:8080/admin](http://localhost:8080/admin) and create your administrator account.**

The container initializes its key and database, applies migrations and starts the scheduler automatically. Your data stays in the `storage` volume. No repository clone, local PHP, Node.js or manual key generation is needed.

This example is for local HTTP. For a server, another port or HTTPS/passkeys, follow the [installation guide](doc/installation.md). The same Compose file is available as [compose.production.yaml](compose.production.yaml).

## Documentation

The [documentation home](doc/README.md) links all guides:

| Guide | What you will find |
| --- | --- |
| [Installation](doc/installation.md) | Ports, HTTPS, reverse proxies and MariaDB. |
| [Configuration](doc/configuration.md) | E-mail, language and environment settings. |
| [Household planning](doc/household-planning.md) | Budgets, savings, reimbursements, joint accounts and forecasts. |
| [Monthly statements](doc/monthly-statements.md) | PDF previews, closings, reminders and optional automation. |
| [CSV import/export](doc/csv.md) | Formats, mapping and import modes. |
| [Administration](doc/administration.md) | Updates, backups, recovery commands and troubleshooting. |
| [Development](doc/development.md) | Devcontainer, tests, releases and translations. |

## Contributing

Bug reports, feature ideas, translations and pull requests are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md), use the [issue templates](https://github.com/triopsi/FairSnug/issues/new/choose), and report vulnerabilities through [SECURITY.md](SECURITY.md).

## License

[MIT](LICENCE).
