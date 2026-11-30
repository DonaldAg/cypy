# Cypy Martins Workspace

The project finance and site workspace for the Cypy Martins drainage and road works at **Embakasi Village** and **Umoja**.
It runs at `nexsms.africa/cypy` on cPanel. Plain PHP 8.1+ and MySQL/MariaDB, with no framework, no Composer and no external requests.

## How the money works

```
Pool balance  =  partner injections (verified)  −  expenses (not void)
```

- **Partners own capital, not expenses.** Each partner's statement lists the money they put in, plus their share of what has been spent and what is left. Expenses come out of the one pool and are shared between partners in proportion to capital (a partner with 60% of the capital has 60% of the spending counted against them).
- **Injection:** money a partner puts into the project. The administrator records it. A partner can also submit one, which shows as *to verify* and counts only after the administrator confirms it.
- **Partner paid a supplier directly:** record the expense and, under *Who paid*, choose that partner. The expense and an equal injection for that partner are saved together, so the pool balance doesn't change. Use this to catch up the roughly KSh 200,000 of spending that was never recorded.
- **Requisition:** the site agent asks. A partner or the administrator adjusts quantities and prices, then clicks *Approve and pay*. Each approved line becomes an expense from the pool. Sending it to the store gives the storeman a price-free copy. Receiving goods never creates a second expense.
- **Void, never delete:** the administrator can void an expense or injection with a reason, reverse a requisition approval (the money returns to the pool), or void single requisition lines after delivery. Voided entries stay visible and appear in the audit trail.
- **Spending rule (Settings):** when this is on, nobody can spend more than the pool holds. The administrator can override it for a single entry.

## Who can do what

| Role | Can |
| --- | --- |
| Administrator | Everything: injections, voids, reversals, users, settings, audit trail |
| Partner | Overview, pool account, expenses, requisition approval, sending to the store, reports, **own** capital statement, submitting own injections |
| Finance staff | Record expenses and requisitions, see reports and all statements |
| Viewer | Read-only finance and reports |
| Site agent | Raise requisitions and file site diaries (no money figures) |
| Storeman | See what was sent to the store, without prices, and record deliveries |

## Upgrading the live site (first time)

1. **Back up.** In cPanel, open phpMyAdmin, select `nexstlrg_cypy`, choose *Export*, then *Go*. Also download a copy of `public_html/cypy`.
2. **Upload the files** into `public_html/cypy` (or use the cPanel Git deployment below). Keep the existing `config.php` and the `storage/receipts/` folder. The new code reads the same `config.php`.
3. **Sign in as the administrator.** You'll see *Upgrade the database*. Click it. The upgrade only adds columns and tables; nothing is deleted.
4. **Settings → Opening position.** Review the figures and type YES. The earlier partner-funded spending becomes brought-forward capital: Banice KSh 4,436,573 and Jacob KSh 4,747,353 on the current data. The pool then starts at zero.
   - The old system also had money set aside but not spent: Banice's 2,000,000 advance to Jacob (1,996,000 unspent) and Jacob's 1,000,000 "available" (913,960 unspent). Tick one only if that money really exists in the pool.
5. **Record real injections** (or partner-paid expenses for anything unrecorded) so the pool shows what is actually available.
6. Later, delete the old files listed in `docs/remove-after-upgrade.txt`.

## Fresh install (new database)

1. Create a database and user in cPanel, then import `database/schema.sql` in phpMyAdmin.
2. Copy `config.example.php` to `config.php` and fill in the database details and a long random `setup_key`.
3. Open the site. While there are no users it shows a setup form that creates the administrator.

## Deploying from GitHub with cPanel

`.cpanel.yml` copies the repository into `/home/nexstlrg/public_html/cypy/` with `rsync -rlt`. That only adds and updates files: it never deletes anything and never touches `config.php` or uploaded receipts. In cPanel, open *Git Version Control*, clone this repository, then use *Pull or Deploy* → *Deploy HEAD Commit*.

## Layout

```
index.php            front controller (every page and form goes through it)
app/bootstrap.php    config, session, database, input and output helpers
app/auth.php         sign-in, roles and the permission table
app/ledger.php       pool balance, expenses, injections, voids, brought-forward history
app/requisitions.php requisition approval, reversal, store dispatch and delivery
app/reports.php      report builders (screen, CSV)
app/pdf.php          dependency-free PDF writer
app/upgrade.php      database upgrade and opening position
app/actions.php      every form submission
app/ui.php           layout and components
pages/               one file per screen
assets/              app.css, app.js and the Archivo font (SIL Open Font License)
database/schema.sql  empty schema for new installs
```

Security: CSRF tokens on every form, prepared statements, a role check on every page and action, login throttling, session regeneration on sign-in, a strict Content-Security-Policy, receipts served only to signed-in finance users, and `.htaccess` blocking `app/`, `pages/`, `storage/` and `database/`.
