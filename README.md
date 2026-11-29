<h1 align="center">SiteKeeper</h1>

<p align="center">
  Self-hosted monitoring for freelancers and small agencies who look after their clients' websites.<br>
  Uptime, SSL and domain expiry, WordPress versions, incidents, maintenance windows,<br>
  public status pages and monthly client reports. PHP + MySQL, no subscription.
</p>

<p align="center">
  <img alt="SiteKeeper: keep every client website in check" src="docs/hero.jpg" width="100%">
</p>

## Why

If you maintain twenty client sites, you end up paying for an uptime service, a status page service and a reporting tool, and you still check SSL and domain renewals by hand. SiteKeeper puts all of it in one small app that runs on the same cheap hosting your clients' sites already use.

- **Runs anywhere PHP runs.** PHP 8.1+ and MySQL/MariaDB. No Composer, no Node, no build step. Shared hosting with a cron job is enough. A Docker setup is included too.
- **Built around clients.** Group sites per client. Each client can get a public status page and an automatic monthly report.
- **Honest numbers.** Uptime is measured from outside every few minutes and confirmed before an alert goes out. Announced maintenance does not count as downtime.

## Features

**Monitoring**
- HTTP checks every 1 to 60 minutes, with response time and time to first byte
- Optional "must contain" text, so a page that loads but shows an error still counts as down
- Two failed checks in a row before a site is marked down, to avoid false alarms
- SSL certificate expiry and validity
- Domain expiry through RDAP, or entered by hand for registries that do not publish it (like .ro)
- WordPress version detection from the outside, compared with the latest release

**Incidents and maintenance**
- An incident opens automatically when a site goes down and closes when it recovers
- Timeline with private notes and public updates, root cause, acknowledgement
- Reminders while an incident stays open and unacknowledged
- Maintenance windows per site, per client or for everything: checks keep running, alerts stay quiet

**For clients**
- Public status page per client, with 90-day uptime bars, ongoing incidents and planned maintenance
- Monthly report sent automatically on the 1st: uptime, incidents, response times, certificates and domains, and the maintenance work you logged
- Reports open through a private link and print cleanly to PDF

**Alerts**
- Email (SMTP or PHP mail), Telegram and webhooks (Slack, Discord, n8n, Zapier, your own endpoint)

## Screenshots

<img alt="Monitors overview" src="docs/overview.jpg" width="100%">

| Site detail | Client |
|---|---|
| <img alt="Site detail" src="docs/site.jpg"> | <img alt="Client page with work log and reports" src="docs/client.jpg"> |

| Public status page | Monthly report |
|---|---|
| <img alt="Public status page" src="docs/status.jpg"> | <img alt="Monthly client report" src="docs/report.jpg"> |

<sub>Screenshots use demo data.</sub>

## Install on regular hosting

1. Create an empty MySQL or MariaDB database and a user for it.
2. Upload the files to a folder or subdomain, for example `monitor.yourdomain.com`.
3. Open `install.php` in your browser, enter the database details and create your account. The installer writes `config.php` for you (or shows you its content if the folder is not writable).
4. Add a cron job that runs every minute:

   ```
   * * * * * php /path/to/sitekeeper/cron.php
   ```

   No cron on your hosting? `config.php` contains a `cron_key`. Any external scheduler (cron-job.org, EasyCron, a server you already have) can call `https://monitor.yourdomain.com/cron.php?key=YOUR_KEY` every minute instead.
5. In **Settings**, configure SMTP so alerts and reports do not land in spam, and optionally Telegram or a webhook. Use "Save and send a test alert" to check.

The `.htaccess` files keep `config.php`, the schema and the `app/` folder away from the browser on Apache. On Nginx, deny access to `/app/`, `config.php` and `schema.sql` in your server block.

## Run with Docker

```bash
git clone https://github.com/CistelicanCatalin/sitekeeper.git
cd sitekeeper
docker compose up -d
```

Open http://localhost:8080 and create your account. Compose starts three containers: MariaDB, the web app and a scheduler that runs the checks every minute. Change the passwords in `docker-compose.yml` before exposing it, and set `SK_BASE_URL` to the address you will use, so links in alerts and reports point to the right place.

Configuration in Docker comes from environment variables: `SK_DB_HOST`, `SK_DB_PORT`, `SK_DB_NAME`, `SK_DB_USER`, `SK_DB_PASSWORD`, `SK_BASE_URL`, `SK_TIMEZONE`, `SK_APP_NAME`, `SK_CRON_KEY`.

## Telegram alerts

1. Talk to [@BotFather](https://t.me/BotFather) and create a bot. It gives you a token.
2. Send your new bot any message, so it is allowed to write to you.
3. Get your chat ID, for example from [@userinfobot](https://t.me/userinfobot). For a group, add the bot to the group.
4. Put the token and chat ID in **Settings → Telegram and webhook**, then send a test alert.

## Webhook format

Every alert is sent as a `POST` with a JSON body:

```json
{
  "subject": "DOWN · Bistro Verde shop",
  "message": "https://bistroverde.ro is not responding properly. ...",
  "site": { "id": 3, "name": "Bistro Verde shop", "url": "https://bistroverde.ro" },
  "sent_at": "2026-11-29T22:02:56+02:00"
}
```

## How checks work

| Check | How often | How |
|---|---|---|
| Uptime | every 1–60 min, per site | HTTP GET, redirects followed, 25 s timeout. A failure is re-checked a minute later before the site counts as down. |
| SSL | every 12 hours | Reads the certificate from the server, also when it is not trusted, and reports both. |
| Domain | every 24 hours | RDAP (the modern WHOIS). Registries without an expiry date in RDAP or WHOIS, like .ro, take a date you enter. |
| WordPress | every 12 hours | Generator tag or RSS feed, compared with the WordPress.org release API. |

Raw checks are kept for 90 days by default; daily summaries are kept for good, so status pages and reports stay fast.

## Upgrading

Replace the files, keep `config.php`. Database changes, when there are any, are listed in the release notes.

## Ideas and feedback

Missing a check, a notification channel or something for your clients? [Open an issue](https://github.com/CistelicanCatalin/sitekeeper/issues/new/choose): there is a short form for ideas and one for bugs. What gets built next follows what people ask for.

If SiteKeeper is useful to you, a star on the repo helps other people find it.

## Contributing

Pull requests are welcome. Keep it dependency-free: plain PHP, plain CSS, a little JavaScript.

## License

[MIT](LICENSE)
