# Configuration

[Project README](../README.md) · [Documentation home](README.md)

Add settings under `services.app.environment` in your Compose file, then run:

```sh
docker compose up -d
```

For deployment examples, see [Installation](installation.md). Repository-based installations can also refer to [.env.production.example](../.env.production.example).

## E-mail

To send invitations, password resets and monthly statements, add your SMTP settings:

```yaml
      MAIL_MAILER: smtp
      MAIL_SCHEME: smtp
      MAIL_HOST: mail.example.org
      MAIL_PORT: "587"
      MAIL_USERNAME: no-reply@example.org
      MAIL_PASSWORD: "your-smtp-password"
      MAIL_FROM_ADDRESS: no-reply@example.org
      MAIL_FROM_NAME: SplitNest
```

Port `587` typically uses `smtp` with automatic STARTTLS; for implicit TLS on port `465`, use `smtps`. Without SMTP settings, messages are written to the container log instead of sent.

This setup also supplies the e-mail delivery used by [optional closing reminders](monthly-statements.md#optional-closing-reminders).

## Language

```yaml
      APP_LOCALE: de
```

English is the default. Signed-in users can switch languages in the topbar; their last selection is saved on their account and restored after login, including on another device. Guest selections last for the current session.

## Scheduling deployment options

The production Docker image starts the scheduler automatically. No host cronjob, separate scheduler container or queue worker is required. Remove any existing host cronjob for `schedule:run` when using this automatic setup.

For an externally managed scheduler or multiple web replicas, set `SCHEDULER_ENABLED: "false"` on the web containers and run one scheduler separately. One-off console commands do not start a background scheduler.

Native Laravel installations need `php artisan schedule:run` every minute, for example:

```cron
* * * * * cd /opt/splitnest && php artisan schedule:run >> /var/log/splitnest-scheduler.log 2>&1
```

For local development, use `php artisan schedule:work`. See [closing reminders](monthly-statements.md#optional-closing-reminders) for their settings and diagnostic commands.

## Environment reference

| Setting | Default / purpose |
|---|---|
| `APP_NAME` | `SplitNest`; branding and sender name |
| `APP_KEY` | Generated in `storage/app.key` when omitted; keep your existing value on upgrades |
| `APP_URL` | Set to the URL used in your browser; also used in e-mails and passkey configuration |
| `APP_TIMEZONE` | `Europe/Berlin`; IANA timezone used for calendar calculations and closing reminders |
| `APP_LOCALE` | `en`; use `de` for German |
| `TRUSTED_PROXIES` | Your reverse proxy IP address(es), comma-separated |
| `SCHEDULER_ENABLED` | `true`; automatically start the scheduler with Apache in the production image. Set `false` when scheduling is managed externally |
| `AUTO_MIGRATE` | `false`; the quick start enables it to migrate before starting the server |
| `SESSION_SECURE_COOKIE` | `false` for the local HTTP example, `true` with HTTPS |
| `SESSION_LIFETIME` | `120` minutes |
| `AUTH_PASSWORD_RESET_EXPIRE` | `1440` minutes |
| `HOUSEHOLD_INVITATION_TTL` | `24` hours |
| `CACHE_STORE` / `SESSION_DRIVER` | `database` |
| `QUEUE_CONNECTION` | `sync`; queued notifications and jobs run immediately, without a separate worker |
| `LOG_CHANNEL` | The Compose examples use `stderr` for `docker compose logs` |

Docker images already contain PHP dependencies and built frontend assets. Keep `APP_DEBUG` disabled on your server. For Compose's `.env` interpolation, escape literal dollar signs as `$$` in values written directly into the Compose file.

---

[Installation](installation.md) · [Monthly statements](monthly-statements.md) · [Troubleshooting](administration.md#troubleshooting)
