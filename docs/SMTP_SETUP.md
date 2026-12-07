# Email (SMTP) setup

PPS sends email for password resets, approvals, rejected changes and staff suggestions.
Without SMTP it uses the server's PHP `mail()`, which often lands in spam. With SMTP it sends through a real mailbox.

## 1. Make the mailbox (cPanel)
1. cPanel > **Email Accounts** > **Create**: e.g. `no-reply@<your-domain>`, a strong password (keep it in your password manager).
2. Open the new account > **Connect Devices**. Note the **Outgoing Server** values:
   - server name (often `mail.<your-domain>`),
   - SMTP port: **465** (SSL/TLS) or **587** (STARTTLS),
   - username = the full email address.

## 2. Enter the settings (no code or file edits)
1. Sign in as the developer account. Only emails listed in `SETTINGS_DEV_EMAILS` in the server's `.env` see this.
2. **Settings > Email (SMTP)**:

   | Field | Value |
   |---|---|
   | Server | the outgoing server from step 1 |
   | Port | 465 or 587 |
   | Security | SSL for 465, TLS for 587 |
   | Username | the full mailbox address |
   | Password | the mailbox password (stored encrypted; leave empty later to keep it) |
   | From | `PPS <no-reply@<your-domain>>` |

3. **Save email settings**, then **Send a test email to me**. Check the inbox (and spam).

Values saved here win over `.env`; an empty field falls back to `.env`. Every change is in the Activity log (the password only as "changed").

## 3. Needed once per server in `.env`
- `APP_KEY`: 32 random bytes, base64. It encrypts the saved SMTP password. Make one with
  `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"` and never copy it between servers.
  If it changes, enter the SMTP password again on the Settings page.
- `SETTINGS_DEV_EMAILS`: the developer's sign-in email(s), comma-separated.
- `APP_URL`: the site address (e.g. `https://<your-domain>/pps`); links in emails start with it.

## If the test email does not arrive
- Look in `logs/error-<date>.log` for `smtp connect failed` or `smtp unexpected reply`.
- `connect failed`: wrong server name or port, or the host blocks the port (try the other one: 465 / 587).
- Reply `535`: wrong username or password.
- It arrives in spam: in cPanel > **Email Deliverability**, repair SPF and DKIM for the domain.
- Without a terminal you can also run the command-line test via a one-time cron job: `php database/test_mail.php you@<your-domain>`.
