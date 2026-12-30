# Development

[Project README](../README.md) · [Documentation home](README.md)

The root [compose.yaml](../compose.yaml) is the development stack. For running a released image, use the [quick start](../README.md#quick-start).

With Docker, VS Code and the Dev Containers extension installed:

1. Clone the repository and open it in VS Code.
2. Run **Dev Containers: Reopen in Container**. `scripts/dev-setup.sh` installs PHP and npm dependencies, builds frontend assets, generates the development key and runs migrations.
3. Open [localhost:8080/admin](http://localhost:8080/admin) and register the first administrator.

Development uses PostgreSQL by default. [compose.mariadb.yaml](../compose.mariadb.yaml) provides a MariaDB development variant.

The development image includes Node.js 22, npm and npx. Rebuild an existing devcontainer after updating its Dockerfile. To use Vite with live updates, run `npm run dev -- --host 0.0.0.0` inside the container; port `5173` is forwarded. Otherwise, rebuild assets with `npm run build` after frontend changes.

```sh
php artisan test                   # in-memory SQLite, independent of development data
php artisan test --group=critical  # money, authentication and other critical behaviour
vendor/bin/pint                     # fix PHP code style
npm run build                      # rebuild frontend assets
```

## Code standards

- [Laravel Pint](https://laravel.com/docs/pint) (Laravel preset) for code style
- Every class and method in `app/` and `database/factories` must carry a PHPDoc block — checked by `php scripts/check-phpdocs.php`
- Feature tests with PHPUnit for behaviour changes
- **Conventional Commits** (`feat:`, `fix:`, …) so releases can be generated automatically

Git hooks via [pre-commit](https://pre-commit.com) run gitleaks, Pint, the PHPDoc check and the test suite on every commit (`pre-commit install` happens in `dev-setup.sh`).

## CI/CD

- **Tests** workflow: Pint, PHPDoc coverage, PHPUnit and gitleaks on pushes/PRs
- **Build** workflow: frontend assets plus a production Docker test build
- **Release** workflow: [semantic-release](https://semantic-release.gitbook.io/) creates tags, GitHub releases and the changelog (attached as a release asset), then publishes the Docker image to [Docker Hub](https://hub.docker.com/r/triopsi/splitnest) and [GHCR](https://github.com/triopsi/SplitNest/pkgs/container/splitnest) with the version baked in as `APP_VERSION` (shown in the panel footer). Images support `linux/amd64` and `linux/arm64` and are tagged with the release version and `latest`.

## Translations

The UI base language is **English**; German is included as a complete translation. Users switch the language in the topbar dropdown next to the user menu. For signed-in users, the last choice is stored on their account and restored on future logins; guests use a session preference. Accounts without a saved choice use the session preference or `APP_LOCALE` (e.g. `APP_LOCALE=de` in your `.env`). Panel chrome (buttons, pagination, login form) is translated by Filament itself.

Missing your language? **Contributions are very welcome!** Translations live in `lang/<locale>/` as plain PHP array files, grouped by area (`settlement.php`, `yearplan.php`, `expenses.php`, `incomes.php`, `funding.php`, `participants.php`, `schedule.php`, `users.php`, `backup.php`, `settings.php`, `mail.php`, `pdf.php`, `nav.php`). Displayed calendar months use full localized names and years; stored schedule values remain in `YYYY-MM` format. To add your language:

1. Copy the English files: `cp -r lang/en lang/<your-locale>` (e.g. `lang/fr`)
2. Translate the values — keep the keys and `:placeholder`/`{placeholder}` names untouched
3. Open a pull request

New locales appear in the switcher automatically (add the native name to `App\Support\Locales`). The test suite compares every locale against the English keys, so a PR with gaps fails fast and translations stay maintained.

---

[Contribution guidelines](../CONTRIBUTING.md) · [Installation](installation.md)
