# Database migrations

Once a gym uses the app, its database must never be rebuilt: changes are made
with small migration files instead, and `php database/migrate.php` applies them
(once each, in name order, keeping all data).

## Adding one

1. Create a file named `YYYYMMDD_NN_what_it_does.sql`, e.g. `20270115_01_add_member_height.sql`.
2. End every statement with `;` at the end of a line.
3. Make it safe to run twice, because MySQL commits table changes immediately
   and a half-finished migration may be run again after a fix:
   use `CREATE TABLE IF NOT EXISTS`, and put all `ADD COLUMN`/`ADD KEY` changes of one
   table in a single `ALTER TABLE` (it then happens completely or not at all). If the
   columns are already there, that statement is passed over.
   Add the same change to `schema.sql` too, so new installs match.
4. Give every new gym table a `gym_id`, link it with `(gym_id, …)` foreign keys like
   the other tables, and add CHECK rules for its values.
5. Run `php database/migrate.php` locally, then `php database/check.php --selftest`.

## Rules

- Never edit a migration after it has run anywhere: add a new one.
  `migrate.php --status` warns when an applied file was changed.
- Never delete data in a migration without a backup taken just before.
- Prefer adding columns as `NULL` (or with a default) so the running site keeps working
  while the new code is uploaded.
