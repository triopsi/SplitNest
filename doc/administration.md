# Administration

[Project README](../README.md) · [Documentation home](README.md)

These commands apply to the released Docker Compose installation. Keep your volumes and application key when managing or updating it.

## Updates

In your installation folder, run:

```sh
docker compose pull
docker compose up -d --remove-orphans
```

Your data and generated key stay in the volume. Database migrations run automatically. Back up before updating.

To use a specific release, replace `:latest` in the image name with the version number from [Releases](https://github.com/triopsi/FairSnug/releases). Use a release that includes automatic container initialization for the quick-start example.

**Already running SplitNest or FairSnug with MariaDB and an `APP_KEY`?** Keep your existing database, volume mounts and key. You can update the image without switching to the SQLite example. An explicitly configured `APP_KEY` always takes priority over automatic key generation. Existing installations with a separate `migrate` service can keep using it; automatic migrations are enabled only when `AUTO_MIGRATE: "true"` is set.

## Moving from SplitNest to FairSnug

FairSnug continues the same project and release history. Back up your database, storage and application key before updating, then:

1. In your existing Compose file, replace `triopsi/splitnest` with `triopsi/fairsnug`, or `ghcr.io/triopsi/splitnest` with `ghcr.io/triopsi/fairsnug`. Choose an available FairSnug release tag or `latest`.
2. Set `APP_NAME: FairSnug` and, if explicitly configured, `MAIL_FROM_NAME: FairSnug`. For installations using an application `.env` file, update those values there instead. Saved custom e-mail templates remain unchanged; update their signature in Settings if it still says SplitNest.
3. Keep the existing Compose project/stack name, installation folder, database settings, volume names and mounts. Changing the project name can create new empty volumes. Keep your existing `APP_KEY`, or `storage/app.key` when using automatic key generation. Do not run `docker compose down -v`.
4. Run the update commands above from the existing installation folder. If you cache Laravel configuration, rebuild that cache after changing the environment.

The rename does not require a new database or an `APP_URL` change. If you also move the installation to another domain, configure DNS, HTTPS and the reverse proxy, update `APP_URL` and any explicit cookie domain, then sign in with a password and register new passkeys. Existing passkeys are bound to their original domain.

Console commands now use `fairsnug:*`. Their old `splitnest:*` names remain available as aliases for existing scripts. SplitNest ZIP backups remain importable; their internal `splitnest` format identifier is retained for compatibility. Historical screenshots, release notes and license attribution may still use the former name.

## Demo data for screenshots

As an administrator, open **Settings → Load demo data**, choose a reference month and type `DEMO` in the confirmation dialog. Back up your household first: this replaces participants, incomes, costs, budgets, saved monthly statements and invitations, and resets personal dashboard layouts. Login accounts, passwords and passkeys are kept. Other preferences remain, but closing reminders and automatic closing are disabled. The importer sends no e-mails and gives the fictional participants no e-mail addresses.

The examples include three fictional participants, different salaries, all four split modes, private and joint-account payments, one-off and recurring bills, price changes, reimbursements, savings contributions, budget withdrawals, balance forecasts and two historical monthly statements. The selected month stays open for previewing PDFs and taking screenshots. Labels use the current application language.

The same importer is available from the console. First find an existing administrator ID with `fairsnug:users`, then run:

```sh
docker compose exec app php artisan fairsnug:demo 1 --month=2027-01
```

The command asks for confirmation. Unattended execution requires an explicit `--force`; without it, no data is replaced. Repeating the import replaces the demo household instead of adding duplicates.

## User management from the console

Run these commands from the folder containing your Compose file. Inside an app container or devcontainer, use `php artisan ...` directly without `docker compose exec app`.

**Find your login account:**

```sh
docker compose exec app php artisan fairsnug:users
```

The list shows user IDs, names, e-mail addresses and administrator status. Add `--admins` to show only administrators. Sign in using the account's e-mail address.

**Forgot your password?** Replace `1` with your user ID from the list:

```sh
docker compose exec app php artisan fairsnug:user-edit 1 --password
```

Enter the new password twice when prompted. Input is hidden and passwords must contain at least 12 characters. The old password cannot be displayed because only its hash is stored. Existing password-reset links for the account are invalidated when its password or e-mail changes.

**Edit an existing account interactively:**

```sh
docker compose exec app php artisan fairsnug:user-edit 1
```

The command asks for the name, e-mail, optional new password and administrator access. Press Enter to keep the current name or e-mail, and leave the password empty to keep it. You can use the current e-mail address instead of the ID.

For specific changes, use options:

```sh
# Change the display name and e-mail; keep the existing password
docker compose exec app php artisan fairsnug:user-edit 1 --name="Alex" --email="alex@example.org"

# Grant administrator access
docker compose exec app php artisan fairsnug:user-edit 1 --admin

# Remove administrator access
docker compose exec app php artisan fairsnug:user-edit 1 --no-admin
```

Only administrators can access the app. The command prevents removing administrator access from the last administrator.

**Create another administrator:**

```sh
docker compose exec app php artisan fairsnug:user admin@example.org --name="Administrator"
```

The password is requested privately. To see all editing options, run `docker compose exec app php artisan fairsnug:user-edit --help`.

## Backups

Open **Backup** in the app to download a ZIP containing all durable application data: participants and their recorded account balances, budgets and savings contributions, incomes, expenses, monthly closing snapshots, user accounts and password hashes, passkeys, invitations, system settings (including processed automatic closing deadlines) and personal dashboard layouts. Checksums detect damaged datasets before import. Validation runs before replacement, and a database failure rolls back the restore.

To restore into another instance, prepare a compatible FairSnug installation with migrations applied, sign in as its administrator and upload the ZIP under **Backup**. Import replaces its application data, including accounts. You are signed out afterward; sign in with an account and password from the backup. Restore into the same application version when possible. Older household-only backups remain importable, but cannot recover accounts or settings they never contained; those remain unchanged on the target instance. Download a new ZIP after upgrading to include the additional datasets.

The application ZIP excludes server configuration, `.env`, the encryption key, sessions, password-reset links, caches, queues, installation-specific reminder delivery history, pending automatic-closing retry attempts and temporary uploads. Configure the target's database, SMTP and public URL separately. Existing sessions and reset links are cleared after a complete restore. Passkeys remain bound to their original domain; after a domain change, sign in with a password and register new passkeys. Keep ZIPs private because they contain sensitive account and household data.

For a backup of the SQLite quick-start installation's storage, including its database and generated encryption key, stop the app briefly and archive its storage volume:

```sh
docker compose stop app
docker compose run --rm --no-deps --entrypoint tar app -czf - -C /var/www/html storage > fairsnug-backup.tar.gz
docker compose start app
```

Keep this archive together with your Compose file. It includes the SQLite database, uploads and generated encryption key. If you set `APP_KEY` yourself, back up that value too. For MariaDB, also back up the database separately, for example:

```sh
docker compose exec -T db sh -c 'exec mariadb-dump --single-transaction -u "$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' > fairsnug-database.sql
```

`docker compose down` keeps named volumes. **`docker compose down --volumes` deletes them**, including your database and generated key.

## Troubleshooting

- **Container won't start?** Run `docker compose logs --tail=100 app` and check for a migration or storage-permission error.
- **Can't reach the app from another machine?** The example listens on localhost only. Use a reverse proxy or adjust the port mapping in [Installation](installation.md#https--reverse-proxy).
- **Passkey button does nothing?** Use HTTPS or localhost, update to the current image, and reload the page. Check the browser console for failed asset requests.
- **Invitations don't arrive?** Configure [SMTP](configuration.md#e-mail); the default mail driver only writes messages to the log.
- **Closing reminders do not arrive?** Check [reminder settings](monthly-statements.md#optional-closing-reminders), SMTP and `docker compose logs app`. The production image enables scheduling automatically unless `SCHEDULER_ENABLED=false`.

---

[Configuration](configuration.md) · [Installation](installation.md) · [Security policy](../SECURITY.md)
