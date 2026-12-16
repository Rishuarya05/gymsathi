# GymSathi — gym management SaaS

Multi-tenant gym management in plain PHP 8.2 + MySQL. No Composer, no build step.
"GymSathi" is a placeholder name; change `app_name` in `config/config.php`.

What a gym gets: members and plans, renewals with offers and free days, UPI payments confirmed from the bank SMS,
receipts that can't be deleted (only cancelled with a reason), dues with a promised date, reminders (phone
notification, email, or one tap on WhatsApp), attendance from members' phones on the gym Wi-Fi (no scanning),
expenses, cash count, a small shop, a monthly report with GST, daily Excel backup, enquiries, holidays, classes
with seat booking, lockers, machine problem stickers, workout and diet plans, posters, a free gym website, a TV
screen for the gym, staff roles with an activity log, and each member's own page. Light and dark for each person;
English, Hinglish and Hindi for the main words (`app/lang/`).

## Run it locally (XAMPP)

1. **Database password.** Copy `config/config.local.example.php` to `config/config.local.php`
   and put your MySQL root password in `db.pass`. This file stays on your machine.
2. **Install.** From this folder:

   ```
   C:\xampp\php\php.exe database\install.php --admin-email=you@example.com --admin-pass=ChooseAPassword --admin-name="Your Name" --demo
   ```

   - `--demo` adds a sample gym ("Iron Paradise Fitness", Bhagalpur) with 48 members and payments.
   - `--fresh` **deletes** all existing tables first. Use it only to start over. It refuses if
     the database holds real gyms (add `--force` to override) or tables from another project.
   - Needs MySQL 8.0.16+ or MariaDB 10.4+ (XAMPP's MariaDB is fine). See [The database](#the-database).
   Always set up the database with this installer, not by running `schema.sql` in
   MySQL Workbench. Workbench would skip the tamper guards, the admin login and the demo data.
3. **Open it**, either way:
   - **Double-click `start.bat`.** It checks the database, starts PHP's own server and opens
     http://localhost:8005/. Keep its window open; close it to stop.
   - Or with Apache running, open http://localhost/gymownership/

   The manual command for PHP's server is
   `C:\xampp\php\php.exe -S localhost:8005 -t public public\index.php`.
   If it is started without `-t public …`, pages still work, but phone notifications don't.

   If something is set up wrong, the error page says what to fix: wrong password, MySQL not
   running, database not installed. It does this only while `'debug' => true`. Or run
   `C:\xampp\php\php.exe database\check.php --quick`.

| Who | Login | Password |
|---|---|---|
| Demo gym owner | `9999900001` | `demo1234` |
| You (platform admin) | the email you passed | the password you passed |

The demo gym has no UPI ID. Add one under **Settings** to see the payment QR codes.
Demo phone numbers are fake (`900001xxxx`).

## Reminders (all free)

Every morning the app lines up each gym's reminders: plan ending soon, ending today,
ended, dues, welcome, birthday. Gym owners choose which ones, the days, the time and the
language (English, Hinglish, Hindi) under **Reminder settings**.

| How a member is reached | What staff do |
|---|---|
| **Phone notification.** The member tapped 🔔 on their personal page once. | Nothing. It goes out automatically from the set time until 9 PM. |
| **WhatsApp.** Everyone else. | One tap per member on **Reminders**; WhatsApp opens with the message ready. |

- Every message carries the member's **personal page** (`/m/…`): membership card, UPI
  pay button with the amount filled in, QR, payment history, and the 🔔 button.
- After paying by UPI the member taps **I've paid**. Staff get an alert and confirm in one
  tap. That records the payment, extends the plan and sends the member a receipt
  notification. No UTR to type.
- If WhatsApp reminders are still waiting at the set evening time, staff get a phone alert.
- There is no free way to send WhatsApp messages with nobody tapping: that needs the
  paid WhatsApp Business API. Each member who taps 🔔 moves from the tap list to automatic.

### Before going live

1. **HTTPS is required** for phone notifications (browsers block them on plain `http://`,
   except on `localhost`). Most hosts give a free Let's Encrypt certificate.
2. In `config/config.local.php` set:
   - `app_url`: your public address, e.g. `https://yourdomain.in`. This is used in links
     sent on WhatsApp.
   - `push_subject`: `mailto:` with your support email, or your website. Push services
     use it to contact the sender.
3. **Run the reminder job every 15 minutes.** On cPanel, under *Cron Jobs*:

   ```
   0,15,30,45 * * * *  php /home/USER/gymownership/cron/run.php >/dev/null 2>&1
   ```

   On Windows, use Task Scheduler to run `C:\xampp\php\php.exe C:\xampp\htdocs\gymownership\cron\run.php`.
   Without cron, the job still runs in the background while someone has the app open.
   With cron, it also runs when nobody does.

4. **Give the website a limited database user** (see [below](#the-database)):

   ```
   php database/migrate.php --app-user=gymsathi_app
   ```

   Then put the two lines it prints into `config/config.local.php`, and run
   `php database/check.php`. Every line should be ✓.
5. **Back up the database every day.** On cPanel, turn on automatic backups. Elsewhere, a
   daily cron with `mysqldump --single-transaction --triggers DBNAME > backup.sql`
   works. Keep copies off the server too.

The notification keys are created on first use and stored in the `app_settings` table.
Back them up with the database: if they are lost, every member has to tap 🔔 again.

## The database

`database/schema.sql` has all tables. `database/triggers.sql` has the tamper guards.
The website checks every form, and the database checks everything again, so even a bug in
the code can't save wrong data:

| Protection | What it stops |
|---|---|
| **Value rules** (CHECK constraints) | zero or negative payments; bills whose total ≠ price + admission − discount; paying more than a bill; bad mobile numbers, PIN codes, UPI IDs or GSTINs; dates like `0000-00-00`; a void without a reason |
| **Links locked to one gym** (foreign keys on `gym_id` + id) | a bill, payment, check-in, reminder or claim in one gym pointing at another gym's member, plan or payment |
| **Unique keys** | repeated receipt numbers or member codes; two waiting "I've paid" claims for one member; two join requests for one phone. This holds even when someone taps twice at once |
| **Tamper guards** (triggers) | deleting or editing payments, bills or the activity log; un-voiding; reusing receipt numbers; deleting members, gyms or staff (archive or suspend instead) |
| **Strict mode** on every connection | too-long text or bad values being silently cut or changed; they are refused instead |
| **A limited user** for the website | the website can't drop or change tables, delete payments or members, create users or read server files |

Other protections:

- Two saves that collide are retried automatically.
- Every save is all-or-nothing.
- If the database is down, visitors see "Back in a moment" instead of an error page, and the reminder job waits for its next run.

| Command | When |
|---|---|
| `php database/install.php …` | once, to create a new database (see step 2 above) |
| `php database/migrate.php` | after every code update, and **after restoring a backup**. It applies new changes from `database/migrations/` and re-creates the tamper guards. Two runs at once are safe |
| `php database/migrate.php --app-user=NAME` | creates the website's limited user, or resets its password |
| `php database/check.php` | any time. A read-only health check: settings, tables, guards, rights, and whether bills, payments, dues and receipt numbers all add up. Exits with 1 if something is wrong |
| `php database/check.php --selftest` | builds a throwaway copy, attacks it (about 130 bad writes, cross-gym tricks, simultaneous payments, break-in attempts), then deletes it. Your data isn't touched. It needs an account that may create databases |

- **Two users.** In `config/config.local.php`, `db` is what the website uses (the limited
  user), and `db_admin` is what install, migrate and check use. Without `db_admin`, the tools use `db`.
- **Shared hosting.** If the host doesn't allow triggers, install still works and warns
  you; the other protections remain. If you can't create users from PHP, create the limited
  user in cPanel → *MySQL Databases*. Give it SELECT, INSERT and UPDATE on the database, and
  DELETE on `push_subscriptions`, `login_attempts`, `devices`, `pay_intents`, `class_bookings` and `member_coach_plans` only.
- **Moving to a new server.** Restore the backup, point the config at it, then run
  `php database/migrate.php` and `php database/check.php`.

## Where things are

| Folder | What's inside |
|---|---|
| `public/` | the only web-visible folder: `index.php` front controller, CSS, JS |
| `app/routes.php` | every URL in one file |
| `app/Controllers/`, `app/Views/` | pages |
| `app/Services/Billing.php` | renewals, payments, voids, dues (all money logic) |
| `app/Services/Reminders.php` | which reminders go out, their messages, sending, staff alerts |
| `app/Services/WebPush.php` | phone notifications, built in (no library, no fees) |
| `app/Services/Menu.php` | the menu: eight sections and every page in them, with one line on what each does. New pages go inside a section (or under Gym tools), so the menu never grows |
| `app/Services/Presence.php`, `app/data/wifi-helper.ps1` | attendance from phones on the gym Wi-Fi, and the small desk program |
| `app/Services/Money.php`, `Dashboard.php`, `Insights.php`, `Watch.php` | money in and out, the home page's "Needs you today" list and the charts in Reports (`/overview`), who is slipping away, what staff did |
| `app/static.php` | CSS, JS and pictures when PHP's own server is used: sent once, then kept by the browser until the file changes |
| `public/assets/speculation.json` | lets the browser fetch a page while the pointer is still on its link |
| `app/Services/Lang.php`, `app/lang/` | Hinglish and Hindi for the whole site. A new English sentence also needs a line in `hi.php` and `hinglish.php` (`#` = a number, date or amount, `@` = a name); one written by a script also goes in `scripts.php`. Without a line it stays in English |
| `public/assets/js/barbell.js` | the 3D barbell itself (Three.js, kept in `js/vendor`), shared by the landing page, the sign-in pages and Home |
| `public/assets/js/landing.js`, `css/landing.css` | the landing page: everything follows the scroll, so every scroll moves something |
| `public/assets/js/lift.js` | the live barbell on sign-in (each filled box loads a plate) and on Home (one plate for each thing to do) |
| `public/assets/img/3d/` | ready-made turning objects for the top of each section (40 pictures in one file), so those pages need no 3D drawing |
| `public/assets/css/flair.css`, `js/motion.js`, `js/vt.js` | how everything moves: page-to-page morphing, springs, rolling numbers, the Ctrl+K box |
| `public/assets/css/app.css`, `public.css` | signed-in pages; pages anyone can open (member page, join form, website, TV) |
| `cron/run.php` | the 15-minute reminder job |
| `app/Core/` | router, DB, auth, tenant scoping, validation, uploads |
| `database/schema.sql`, `triggers.sql` | all tables and their rules; the tamper guards |
| `database/install.php`, `migrate.php`, `check.php` | create, update, and health-check / stress-test the database |
| `database/migrations/` | table changes after the first install, one `.sql` file each |
| `storage/` | sessions, logs, uploaded photos (blocked from the web) |

## Rules the code relies on

- **Every gym's data is separate.** Tenant tables carry `gym_id`, and `TenantModel` adds it to
  every query from the logged-in session. Opening another gym's record gives a 404.
  New tenant tables must extend `TenantModel`.
- **Payments are never deleted**, only voided with a reason. Voiding reverses the payment exactly.
  The database enforces this too (see [The database](#the-database)).
- **Table changes go in a new file in `database/migrations/`.** Don't edit `schema.sql`:
  new installs run it and then every migration. Never edit a migration that has already run.
  For a new table, include `gym_id` and the gym-locked foreign keys and value rules.
  The README in that folder has the details.
- **Every POST needs the CSRF token.** Use `<?= csrf_field() ?>` in forms.
- **Gym owners pay you in cash.** Record it in `/admin` → gym → *Record payment*.
  An unpaid gym moves from grace (5 days) to read-only, then you can suspend it.
