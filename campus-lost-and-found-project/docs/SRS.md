# Software Requirements Specification: Campus Lost & Found

## 1. Introduction
**Purpose.** Describe what the Campus Lost & Found system must do. **Scope.** A web app where students and staff post lost
and found items, search them, and get an SMS when someone else posts a likely match. **Users.** Students and staff with a campus email and a mobile phone.

## 2. Overall description
- **Environment:** modern browser; server runs PHP 8.1+ with a MySQL 8 database. **External service:** SMS provider (Arkesel; Africa's Talking also supported).
- **Constraints (course brief):** 3 to 5 core features, at least one external service, a database, any language.
- **Assumptions:** users have a phone that can receive SMS; campus buildings are listed by the team in `LOCS`.

## 3. Functional requirements
| ID | Requirement | Priority |
|---|---|---|
| FR-01 | A visitor can create an account with name, email, phone and password (6+ characters). | Must |
| FR-02 | The system rejects a duplicate email or an invalid phone number. | Must |
| FR-03 | A user can sign in and sign out; a signed-out visitor cannot see items. | Must |
| FR-04 | A user can reset a forgotten password with a 6-digit code sent by SMS (valid 10 minutes, 5 tries). | Must |
| FR-05 | A user can post a lost or found item with name, category, place, date, contact and details. | Must |
| FR-06 | The system rejects a post with missing fields or a future date. | Must |
| FR-07 | A user can see all items and filter by lost, found, category, status and "My posts". | Must |
| FR-08 | A user can search by item name, place, category or details. | Must |
| FR-09 | Only the owner can mark an item returned, reopen it, or remove it. | Must |
| FR-10 | When a new item matches an open item of the opposite type from another user, the system sends an SMS to the other owner (max 3 per post). | Must |
| FR-11 | A match means same category and (same place or a shared word of 4+ letters in the title). | Must |
| FR-12 | The dashboard shows counts of open lost, open found and returned items. | Should |
| FR-14 | A signed-in user can claim another person's open item by sending a short message (at least 5 characters), once per item; the poster is texted. | Must |
| FR-15 | The poster, or an administrator, can approve or reject a claim. Approving marks the item returned, rejects the other waiting claims and texts the claimant. | Must |
| FR-16 | A claimant's email and phone are shown to the poster only after the claim is approved. | Must |
| FR-17 | An administrator account, created from the `.env` settings, signs in through a separate Admin login; normal accounts are refused there. | Must |
| FR-18 | An administrator can see all claims, items and users (with search), decide any claim, remove any item, and remove a normal user. | Must |
| FR-13 | An administrator can upload one campus logo (PNG, JPG or WebP) that everyone sees, change how strongly it shows, and remove it. A background picture is added by editing one CSS line. | Could |
| FR-21 | An administrator account can also be created on the website by someone who knows the secret ADMIN_SIGNUP_CODE (at least 8 characters, set in `.env`); with no code set this is switched off, and a wrong code is refused. | Should |
| FR-19 | An administrator is always taken to the admin dashboard and cannot use the student board or make claims; students cannot open the admin dashboard. | Must |
| FR-20 | An administrator can read the SMS log with reset codes hidden. | Should |

## 4. Non-functional requirements (measurable)
| ID | Requirement | How it is measured |
|---|---|---|
| NFR-01 Performance | The item list loads in under 2 s with 1,000 items on a typical laptop. | Time the GET /api/items call |
| NFR-02 Security | Passwords are stored only as bcrypt hashes (PHP `password_hash`); sessions expire after 7 days; reset codes are stored hashed. | TC-15, code review |
| NFR-03 Reliability | If SMS sending fails, posting still succeeds and the failure is logged. | TC-23 |
| NFR-04 Usability | A new user can register and post an item in under 2 minutes without help. | Usability test with 3 students |
| NFR-05 Portability | Runs on Windows, macOS and Linux with XAMPP (or PHP and MySQL installed separately). | Run on 2 team laptops |
| NFR-06 Maintainability | All automated tests pass before any merge to `main`. | `php tests/run.php` |
| NFR-07 Accessibility | All controls work with the keyboard; form fields have labels. | Manual keyboard walk-through |
| NFR-09 Access control | Admin routes answer 403 to normal users; an admin account cannot be removed through the dashboard. | TC-32, TC-34, TC-36 |
| NFR-08 Privacy | Only name, email and phone are stored; phone numbers are never shown to other users. | Review of API output |

## 5. Domain requirements
Ghana phone numbers entered as `0XXXXXXXXX` are converted to `+233XXXXXXXXX`. Personal data handling should follow the university's
policy and Ghana's Data Protection Act, 2012 (Act 843); the team should confirm details with the lecturer.

## 6. Use cases
| ID | Use case | Actor |
|---|---|---|
| UC-01 | Register and sign in | Student |
| UC-02 | Post a lost item | Student |
| UC-03 | Post a found item (triggers match check) | Student |
| UC-04 | Search and filter items | Student |
| UC-05 | Mark an item returned | Item owner |
| UC-06 | Reset password by SMS | Student, SMS provider |
| UC-07 | Receive match alert | Student, SMS provider |
| UC-08 | Claim an item | Student, SMS provider |
| UC-09 | Approve or reject a claim | Item owner, SMS provider |
| UC-10 | Manage claims, items and users | Administrator |

**Main flow, UC-03:** the student opens the found form, fills it in, submits; the system validates and saves it, looks for matches,
texts the other owner, and shows "Posted" with the match notice. **Alternative:** if validation fails, the form shows the error and keeps the data.

## 7. Out of scope (future work)
Photo upload, email alerts, claim verification beyond a free-text message, rate limiting on login, administrators creating other administrators from the dashboard.
