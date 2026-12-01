# Campus Lost & Found

A web app where students post lost and found items. When a new post matches an open post from someone else,
the other owner gets an SMS. Built for the ICT353 Software Engineering group project.

**Stack:** PHP 8.1+ (backend API with PDO), MySQL 8 (database), plain HTML, CSS and JavaScript (pages).

**Core features (brief asks for 3 to 5)**
1. Accounts: register, sign in, sign out, password reset by SMS code
2. Post lost and found items (owner can mark returned or remove)
3. Browse, search and filter, "My posts"
4. Match detection with SMS alerts to the other owner (external service)
5. Claims: anyone can claim an item; the poster (or an admin) approves or rejects
6. Administrator login and dashboard (claims, items, users)
7. Campus logo set once by the administrator and shown to everyone, plus an empty background-picture overlay

## Run it with XAMPP (Windows, macOS, Linux)
1. Install XAMPP. In the XAMPP control panel, **start Apache and MySQL**.
2. Copy this whole folder into XAMPP's `htdocs` folder, so you have `htdocs/campus-lost-and-found/`.
3. Copy `.env.example` to `.env` in the project folder. A fresh XAMPP uses user `root` with an empty password, so the defaults already work.
4. Open **http://localhost/campus-lost-and-found/public/** in your browser.

On the first request the app creates the `lostfound` database and its tables by itself. You can also import `db/schema.sql` yourself in phpMyAdmin.
Always open the page through `http://localhost/...`. Opening `index.html` by double-clicking will show "Can't reach the server".

## Run it without XAMPP
Install PHP 8.1+ (with pdo_mysql, curl and mbstring) and MySQL 8, then in the project folder:
```
php -S localhost:8000 -t public
```
and open http://localhost:8000. Put your MySQL login in `.env`, or set the `MYSQL_*` environment variables.

## Claiming an item
On the board, other people's open items have a button: **This is mine** (on found items) or **I found this** (on lost items).
The person writes a short message (for example something only the owner would know) and sends the claim. The poster gets an SMS.
The poster sees the claims on their own card and chooses **Approve** or **Reject**:
- Approving marks the item as returned, rejects the other waiting claims, texts the claimant, and shows the poster the claimant's email and phone.
- Contact details stay hidden until a claim is approved.
- One claim per person per item.

## Administrator login
Students and the administrator use different areas. A student only sees the board; an administrator is always sent to the admin dashboard and cannot use the student board (and cannot make claims).
There are two ways to create an administrator. Use either one.

**Way 1: from the website (easiest).**
1. In your `.env` file add a secret code of at least 8 characters, for example `ADMIN_SIGNUP_CODE=my-long-secret-2026`, and save.
2. On the login page click **Admin login**, then **Create admin account**.
3. Fill in your name, phone, email and password, type the admin code, and click **Create admin account**. You land on the admin dashboard.
4. Anyone who knows the code can create an admin, so keep it private. To switch this off, empty the line in `.env`.

**Way 2: from the `.env` file.** Put these lines in `.env`:
```
ADMIN_EMAIL=you@example.edu
ADMIN_PASSWORD=choose-a-strong-password
ADMIN_NAME=Your Name
ADMIN_PHONE=0244000000
```
Then open any page of the app. The account is created automatically (if that email already has an account, it becomes the administrator instead).
After the first run you can delete the `ADMIN_PASSWORD` line from `.env`. If you forget the password, use **Forgot password**, which texts a code to the admin's phone.

If you try **Admin login** before any administrator exists, the page tells you so.

On the login page click **Admin login**. Normal accounts are refused there. The admin dashboard has six tabs:
- **Overview:** totals, claims waiting for a decision, and the latest items.
- **Claims:** every claim, with Approve and Reject for waiting ones.
- **Items:** every post, with search and a status filter, and Mark returned, Reopen and Remove.
- **Users:** every account with phone number and number of posts, with Remove user. Administrator accounts cannot be removed here.
- **SMS log:** the last 100 text messages and whether each was sent. Reset codes are hidden, so an admin cannot read them.
- **Settings:** upload the **campus logo**. It is saved on the server, so students and visitors see it too (faintly over every page, and in the student header). You can set how strong it shows (3 to 40%) or remove it.

Upgrading from an earlier copy: keep your database. The app adds the new tables and the role column by itself the first time it runs.
The logo is stored in `public/uploads/`. Make sure that folder can be written to by Apache (it can in a normal XAMPP setup).

## Send real SMS with Arkesel
Until you do this, texts are only saved in the `sms_log` table and **nothing reaches a phone**.
The app can run on your own computer (no live website needed), but your computer must be online while Apache and MySQL are running.

1. Create an account at **arkesel.com** and open the SMS dashboard.
2. Copy your **API key** from the dashboard.
3. Register a **sender name** (the name shown on the phone, up to 11 characters, for example `CampusLF`). Arkesel may need to approve it before it works.
4. Make sure the account has **credit**. Check the dashboard for any free trial credit.
5. In your `.env` file set:
```
SMS_PROVIDER=arkesel
ARKESEL_API_KEY=your-key-here
SMS_SENDER_ID=CampusLF
```
6. Refresh the page, click **Forgot password**, and enter your email. The code should arrive on your phone.
7. Open the `sms_log` table in phpMyAdmin and look at the `status` column:
   - `sent`: Arkesel accepted the message.
   - `failed: Arkesel refused the message: ...`: the reason follows (for example no credit, or sender name not approved).
   - `failed: ARKESEL_API_KEY is not set in .env`: the `.env` file is not being read. It must be named exactly `.env` (not `.env.txt`) and sit in the project folder.
   - `console`: `SMS_PROVIDER` is still `console`.

Texts are sent only at the moment something happens (a reset request or a new match) and only while the app is running.
The Arkesel request follows the format on Arkesel's website and is tested against a local stand-in, but not against a live Arkesel account.
Africa's Talking is also supported (`SMS_PROVIDER=africastalking`) but its sandbox only reaches a simulator.

## Tests
```
php tests/run.php
```
MySQL must be running and the MySQL user must be allowed to create databases (`root` is). Each run uses a temporary database and deletes it afterwards.

## Folder map
```
public/          what the browser sees: index.html, styles.css, app.js, api/index.php (the only API entry point), uploads/ (the campus logo)
src/             PHP code: App.php (routes), Db.php, Matching.php, Sms.php, config.php, bootstrap.php
db/schema.sql    MySQL tables
tests/run.php    automated tests
docs/            SRS, UML, design, test plan, risk register, sprint plans, submission checklist
.env             your settings (not committed to Git)
```
`src/`, `db/` and `tests/` contain `.htaccess` files that block web access to them on Apache. If you host this online, point the web root at `public/` if you can.

## Pages
`#signin` login and create account (with **Admin login**), `#board` student dashboard, `#admin` administrator dashboard, `#signedout` signed-out page (all inside `public/index.html`).

## API
The page calls `api/index.php?route=<path>`.
| Method and route | Purpose | Needs sign in |
|---|---|---|
| POST /register, /login, /logout | accounts | no |
| GET /me | current user | yes |
| POST /reset/request, /reset/confirm | password reset by SMS code | no |
| POST /admin/register | create an admin account (needs ADMIN_SIGNUP_CODE) | no, but needs the code |
| GET /items | list items | yes |
| POST /items | post item, triggers match SMS | yes |
| PATCH /items/{id} | mark returned or reopen (owner or admin) | yes |
| DELETE /items/{id} | remove (owner or admin) | yes |
| POST /items/{id}/claims | claim an item (not your own) | yes |
| GET /claims | claims I made, and claims on my items | yes |
| PATCH /claims/{id} | approve or reject (owner or admin) | yes |
| GET /admin/users, /admin/claims, /admin/sms | lists for the dashboard | admin |
| GET /settings | campus logo address (public) | no |
| POST, PATCH, DELETE /admin/logo | set, change visibility of, or remove the logo | admin |
| DELETE /admin/users/{id} | remove a normal user | admin |

## Customize
Campus buildings: the `LOCS` list at the top of `public/app.js`. Categories: `CATS` (same file).
Background picture: put a file in `public/`, then uncomment the `#bgOverlay` line in `public/styles.css`.

## Common problems
| Message | Fix |
|---|---|
| "Can't reach the server" | Open the page at `http://localhost/...`, and check Apache is running |
| "MySQL is not running" | Start MySQL in the XAMPP control panel |
| "Could not log in to MySQL" | Check `MYSQL_USER` and `MYSQL_PASSWORD` in `.env` |
| "The server did not send data" | PHP is not running the API; use XAMPP or `php -S` |

## Git workflow for the team
`main` always runs. Work on branches named `feature/<short-name>` or `fix/<short-name>`, open a pull request,
get one teammate to review it, then merge. Commit messages: `type: what changed` (feat, fix, test, docs).
Every member must have commits in the history (the submission checks this).
