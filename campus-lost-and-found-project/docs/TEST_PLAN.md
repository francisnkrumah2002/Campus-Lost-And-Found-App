# Test plan and results

**Strategy.** Automated tests (a small PHP test script, `tests/run.php`) run against a real MySQL server, using a temporary database that is deleted after each run. They cover the API, the matching rules and the SMS provider. A short manual
checklist covers the pages. **Run:** `php tests/run.php` (MySQL must be running). **Last run:** 28 November 2026, PHP 8.3 and MySQL 8.0, all automated tests passed.

## Automated test cases (48)
| ID | Requirement | What is checked | Expected | Result |
|---|---|---|---|---|
| TC-01 | FR-01, FR-03 | Register, then GET /api/me | 201, user is signed in | Pass |
| TC-02 | FR-01 | Password of 3 characters | 400 | Pass |
| TC-03 | FR-02 | Register with an existing email | 409 | Pass |
| TC-04 | FR-02 | Phone number "abc" | 400 | Pass |
| TC-05 | FR-03 | Wrong password, then right password | 401, then 200 | Pass |
| TC-06 | FR-03 | GET /api/items without signing in | 401 | Pass |
| TC-07 | FR-05, FR-07 | Post an item, then list items | 201, item is in the list | Pass |
| TC-08 | FR-06 | Empty title; future date | 400 for both | Pass |
| TC-09 | FR-09 | Other user tries PATCH and DELETE; owner does both | 403, 403, 200, 200, then 404 | Pass |
| TC-10 | FR-10, FR-11 | Found item matches an open lost item | 1 match, 1 SMS to the lost item's owner at +233... | Pass |
| TC-11 | FR-11 | Same title, different category | 0 matches, no SMS | Pass |
| TC-12 | FR-04 | Reset with wrong code, then right code | 400, then 200; old password stops working | Pass |
| TC-13 | FR-04, NFR-08 | Reset request for unknown email | 200, no SMS | Pass |
| TC-14 | FR-03 | Logout, then GET /api/me | 401 | Pass |
| TC-15 | NFR-02 | Stored hash is not the password | hash differs and verifies with `password_verify` | Pass |
| TC-16 | FR-11 | isMatch, same category, shared word | true | Pass |
| TC-17 | FR-11 | isMatch, two lost items | false | Pass |
| TC-18 | FR-11 | isMatch with a returned item | false | Pass |
| TC-19 | FR-11 | isMatch, same place, different titles | true | Pass |
| TC-20 | FR-11 | findMatches filters a list | only matching ids | Pass |
| TC-21 | SMS | Console provider logs the message | returns true, status "console" | Pass |
| TC-22 | SMS | Africa's Talking provider request | sandbox URL, apiKey header, `to` field | Pass (mocked) |
| TC-23 | NFR-03 | Provider returns 401 | returns false, logged as failed, no exception | Pass |
| TC-24 | SMS | Arkesel provider request | Arkesel URL, `api-key` header, JSON with sender, message, recipients | Pass (mocked) |
| TC-25 | SMS, NFR-03 | Arkesel answers HTTP 200 with an error | returns false; reason (for example insufficient balance) saved in `sms_log` | Pass (mocked) |
| TC-26 | SMS | Arkesel without an API key | returns false; `sms_log` says the key is missing | Pass |
| TC-27 | FR-14 | Claim another person's item | 201, pending, poster is texted | Pass |
| TC-28 | FR-14 | Claim own post, a returned item, a too-short message, a missing item | 400, 400, 400, 404 | Pass |
| TC-29 | FR-14 | Claim the same item twice | 409 | Pass |
| TC-30 | FR-15, FR-16 | Third person decides; owner approves | 403; 200, item returned, claimant texted, contact hidden until approved then shown | Pass |
| TC-31 | FR-15 | Two claims, one approved | the other becomes rejected | Pass |
| TC-32 | NFR-09 | Normal user calls admin routes | 403 on each | Pass |
| TC-33 | FR-17 | Admin created from `.env` (run twice), admin login | one row, 200, role admin | Pass |
| TC-34 | FR-17, NFR-09 | Normal user at the admin login | 403 (normal login still 200) | Pass |
| TC-35 | FR-18 | Admin lists users and claims, decides a claim, removes an item and a normal user | all 200; the user's claims removed with them | Pass |
| TC-36 | NFR-09 | Admin tries to remove an admin account | 400 | Pass |
| TC-37 | FR-17 | Existing user whose email is `ADMIN_EMAIL` | becomes admin | Pass |
| TC-38 | Upgrade | Database from the older version | `role` column and `claims` table added, old users kept | Pass |
| TC-39 | FR-19 | An administrator tries to make a claim | 403 | Pass |
| TC-40 | FR-13 | Logo setting read signed out; changed by a normal user and by a visitor | 200 with no logo; 403; 401 | Pass |
| TC-41 | FR-13 | Admin uploads a PNG logo; visitor reads the setting | 200; file saved; visitor sees the address and visibility | Pass |
| TC-42 | FR-13, NFR-02 | Upload an SVG, a fake PNG, an HTML file, and nothing | 400 each; no stray files in the uploads folder | Pass |
| TC-43 | FR-13 | Visibility 99 and 0; remove the logo | clamped to 40 and 3; file deleted; setting empty | Pass |
| TC-44 | FR-20 | Admin reads the SMS log; normal user tries | reset codes shown as ******; 403 | Pass |
| TC-45 | FR-21 | Admin sign-up with no code set, and with a code under 8 characters | 403 both; message explains how to switch it on | Pass |
| TC-46 | FR-21 | Wrong code, then right code | 403; 201 with role admin; can open admin routes and sign in at the admin login | Pass |
| TC-47 | FR-21 | Admin sign-up with a short password; with an existing email | 400; 409 | Pass |
| TC-48 | FR-17 | Admin login when no administrator exists | 403 with a message saying so | Pass |

## Manual test cases (to run by the team)
| ID | Steps | Expected | Result |
|---|---|---|---|
| TC-M1 | Open `/` signed out | Login page with wine background shows | Not run |
| TC-M2 | Click Forgot password, enter email, enter the SMS code and a new password | Message "Password updated", new password works | Not run |
| TC-M3 | Post a lost item, then a matching found item from a second account | Notice says an SMS was sent; second phone receives it | Not run (needs an Arkesel account) |
| TC-M8 | Sign in as a second user, click This is mine, send a claim; sign in as the poster and approve | Card shows Pending, then the poster sees the claimant's contact; item moves to Returned | Pass (scripted browser run), not yet run by the team |
| TC-M11 | Admin login > Create admin account with the code from `.env`; then sign out and sign in again at Admin login | Lands on the admin dashboard both times | Pass (scripted browser run), not yet run by the team |
| TC-M9 | Admin login with the `.env` account, open Claims, Items and Users tabs; try a normal account at Admin login | Dashboard opens; normal account refused | Pass (scripted browser run), not yet run by the team |
| TC-M7 | Forgot password with `SMS_PROVIDER=arkesel` | Code arrives on the phone; `sms_log.status` is `sent` | Not run (needs an Arkesel account) |
| TC-M4 | Use Tab and Enter only to sign in and post an item | Every control reachable and visible focus | Not run |
| TC-M5 | As admin open Settings, upload a logo, change visibility, remove it; check as a student in another browser | Logo appears faintly for everyone, slider works, remove clears it | Pass (scripted browser run), not yet run by the team |
| TC-M10 | As a student at 1366x768, click every menu link (All items, Lost, Found, My posts) and both Report links | The list or the form comes into view each time | Pass (scripted browser run), not yet run by the team |
| TC-M6 | Sign out, press Back | Board does not show items | Not run |

The Arkesel sending code was also run once against a local stand-in server that checks the header and body (the real HTTP path, status `sent`). It has not been run against a live Arkesel account.

During the build, one scripted run in a real Chromium browser against MySQL (register, post lost item, sign out, register second user, post a matching found item,
check the match notice, "My posts" filter) passed. That script is not part of the repository.

**Gap:** no automated test yet for the page code in `public/app.js`; add one browser test (for example with Playwright) in a later sprint.
