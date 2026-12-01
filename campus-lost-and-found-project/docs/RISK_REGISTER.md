# Risk register

Score = likelihood (1 to 5) x impact (1 to 5). Update this table at every sprint review.

| ID | Risk | L | I | Score | Mitigation | Owner role | Status |
|---|---|---|---|---|---|---|---|
| R1 | SMS provider account or sandbox not ready before the demo | 3 | 5 | 15 | Console provider as fallback; create the Arkesel account, approve the sender name and add credit in Sprint 2 (approval can take days); test one live message | Lead developer | Open |
| R2 | A team member does not contribute commits | 3 | 4 | 12 | Rotate roles every 3 weeks; weekly check of Git history; peer evaluation | Project manager | Open |
| R3 | Merge conflicts break `main` | 3 | 3 | 9 | Feature branches, pull requests with one reviewer, tests must pass | Lead developer | Open |
| R4 | Password or personal data leaks | 2 | 5 | 10 | Hashed passwords, minimal data, no phone numbers in API output; add rate limiting | Lead developer | Open |
| R5 | Brute-force login attempts | 3 | 3 | 9 | Add login rate limiting (backlog item); strong password hint | Lead developer | Open |
| R6 | MySQL server not running or wrong login settings on demo day | 3 | 4 | 12 | Write the setup steps in the README; test on the demo laptop early; export the database with `mysqldump` before the demo | Lead developer | Open |
| R7 | Scope grows beyond 5 core features | 3 | 3 | 9 | Keep extras in the "future work" list in the SRS | Project manager | Open |
| R8 | Demo fails because of poor internet | 3 | 4 | 12 | Run everything on one laptop with XAMPP; record a backup video | Tester | Open |
| R9 | Deadline mismatch (brief says Week 8 or Week 10) | 2 | 4 | 8 | Ask the lecturer to confirm; plan to the earlier date | Project manager | Open |
| R10 | Plagiarism flags from copied code | 2 | 5 | 10 | Every member must be able to explain every file; cite any outside code | Documentation lead | Open |
| R11 | `ADMIN_PASSWORD` sits in plain text in `.env` | 2 | 4 | 8 | Delete the line after the first run; keep `.env` out of Git (`.gitignore`); change the password with Forgot password | Lead developer | Open |
| R12 | Someone guesses or learns `ADMIN_SIGNUP_CODE` and creates an admin | 2 | 5 | 10 | Use a long random code; keep `.env` private and out of Git; empty the line once the admins exist; add login and sign-up rate limiting (backlog) | Lead developer | Open |
