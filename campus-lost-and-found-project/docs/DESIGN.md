# Architecture and design document

## 1. High-level design (HLD)
Three layers, one deployable app:

| Layer | Files | Job |
|---|---|---|
| Presentation | `public/` (HTML, CSS, JavaScript) | Pages for sign in, dashboard, signed out; calls the API |
| Application | `public/api/index.php`, `src/App.php`, `src/Matching.php` | PHP API: routes, validation, sessions, match rules |
| Data and services | `src/Db.php`, `db/schema.sql`, `src/Sms.php` | MySQL tables through PDO; SMS provider (console, Arkesel, Africa's Talking) |

```mermaid
flowchart LR
  Student[Student] -- item details and credentials --> P((Lost and Found system))
  P -- board and match notices --> Student
  P -- SMS text --> SMS[SMS provider]
  P <--> DB[(MySQL database)]
```
*Data flow diagram, level 0.*

## 2. Data model
Tables are defined in `db/schema.sql` (InnoDB, utf8mb4). Foreign keys delete a user's sessions and items when the user is deleted.
```mermaid
erDiagram
  USERS ||--o{ ITEMS : posts
  USERS ||--o{ SESSIONS : has
  USERS ||--o| RESET_CODES : requests
  USERS ||--o{ CLAIMS : makes
  ITEMS ||--o{ CLAIMS : receives
  USERS {
    int id PK
    string name
    string email UK
    string phone
    string hash
    string role
  }
  SETTINGS {
    string name PK
    string val
  }
  CLAIMS {
    int id PK
    int item_id FK
    int user_id FK
    string message
    string status
  }
  ITEMS {
    int id PK
    int user_id FK
    string type
    string title
    string cat
    string loc
    string date
    string contact
    int done
  }
  SESSIONS {
    string token PK
    int user_id FK
    int expires
  }
  RESET_CODES {
    string email PK
    string code_hash
    int expires
    int tries
  }
  SMS_LOG {
    int id PK
    string to_phone
    string message
    string status
  }
```

## 3. Low-level design (LLD)
- **Sessions:** random 32-byte token in an HttpOnly, SameSite=Lax cookie; the token is looked up in `sessions`.
- **Passwords:** PHP `password_hash` (bcrypt, with its own salt) and `password_verify`.
- **Reset codes:** 6 digits from `random_int`, stored as a SHA-256 hash compared with `hash_equals`, valid 10 minutes, 5 wrong tries, and a reset ends all sessions of that user.
- **Matching:** `isMatch(a, b)` is a pure function, so it is tested without a database.
- **Roles:** `users.role` is `user` or `admin`. Admin routes (`/admin/...`) check the role on every request. The administrator account is created from `.env` (`Db::ensureAdmin`), so no one can make themselves an admin through the website.
- **Claims:** one row per person per item (unique key). Approving runs in a database transaction: the claim is approved, the item is marked returned and the other waiting claims are rejected together or not at all. Contact details are returned to the poster only for approved claims.
- **Admin sign-up:** `POST /admin/register` is the only way to create an admin through the website. It needs `ADMIN_SIGNUP_CODE` from `.env` (at least 8 characters, compared with `hash_equals`; a wrong code waits 0.6 s before answering). With no code set the route is closed.
- **Campus logo:** an administrator uploads it as a data URL; the server checks it is really a PNG, JPG or WebP under 2 MB (SVG is refused because it can carry scripts), saves it under a fixed file name in `public/uploads/` and records the file name and visibility in the `settings` table. `GET /settings` is public so every page, including the login page, can show it. `public/uploads/.htaccess` blocks PHP files there.
- **Upgrades:** when the app connects and the `claims` table is missing, it runs `db/schema.sql` (which only creates what is missing) and adds the `role` column to an older `users` table.
- **SMS failures:** `sendSms` catches errors and writes them to `sms_log`; posting never fails because of SMS.

## 4. Design principles and patterns used
| Idea | Where |
|---|---|
| Single responsibility | one file per job: db, matching, sms, routes |
| Dependency injection | `createApp(db, sendSms)` lets tests use an in-memory database and a fake SMS sender |
| Adapter / strategy | the `Sms` class hides which provider (console, Arkesel or Africa's Talking) is used |
| Middleware chain | `auth` runs before every protected route |
| DRY | `ITEM_SQL`, `ownItem` and `str` are reused by several routes |
| KISS / YAGNI | one MySQL database, plain PHP with PDO, no framework on the front end, no features beyond the brief |

Architectural pattern: layered, client and server (the browser is the client, Apache or PHP serves the pages and the PHP API).

## 5. Security decisions and known gaps
Done: hashed passwords, `.htaccess` rules that block web access to `src/`, `db/`, `tests/` and `.env`, hashed reset codes, parameterized SQL with placeholders (no string-built queries), HTML escaping in the page, owner checks on edit and delete.
Not done yet (listed in the risk register): login rate limiting, HTTPS (needed when hosted), email verification, CSRF tokens beyond SameSite cookies.

## 6. Deployment
Run the app on any machine with PHP 8.1+ (extensions pdo_mysql, curl, mbstring) and a MySQL 8 server (set the `MYSQL_*` settings). XAMPP has all of this. For a campus demo, run everything on one laptop,
or use a PHP and MySQL web host, and use HTTPS. Use a MySQL user that has only the rights the app needs (not `root`) when hosted.
