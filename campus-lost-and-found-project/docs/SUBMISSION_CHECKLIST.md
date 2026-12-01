# Final submission checklist

The brief in your notes says "Final submission (Week 8)" but the course outline PDF says Week 10. Ask your lecturer which is correct and plan to the earlier date.

| Item from the brief | Where it is | What your team still must do |
|---|---|---|
| GitHub repository with commit history from every member | whole project | Create the repo, push this code, and make sure every member commits real work (tests, docs, fixes) |
| Final SRS, UML diagrams, design document | `docs/SRS.md`, `docs/UML.md`, `docs/DESIGN.md` | Review them against the code; correct anything that differs; export diagrams if required |
| Test plan with results, at least one automated test | `docs/TEST_PLAN.md`, `test/` (needs MySQL running) | Run the manual cases and fill in results; the outline asks for at least 15 test cases (there are 59) |
| Risk register and sprint plans | `docs/RISK_REGISTER.md`, `docs/SPRINT_PLANS.md` | Update with your real dates, owners and what actually happened |
| 10-minute demo and presentation | demo script below | Rehearse; every member must be ready to answer questions |
| Individual one-page reflection linking the project to at least two units | prompts below | Each member writes their own |

## Demo script (10 minutes)
1. (1 min) Problem: things get lost on campus; no single place to look.
2. (1 min) Architecture slide: browser, PHP API, MySQL, SMS provider.
3. (4 min) Live demo: register, post a lost item, sign in as a second user, post a matching found item, show the SMS arriving, mark returned.
4. (1 min) Tests: run `php tests/run.php`.
5. (1 min) Process: sprints, risks, what changed from the plan.
6. (2 min) Questions. Each member should be able to explain one file.

## Reflection prompts (write in your own words)
Which two units did you apply (for example Unit 5 design patterns and Unit 7 testing)? Where did the project follow them, and where did it not?
What would you change in the design? What did you learn from a bug or a failed test? What was your own contribution?

## Course AI policy
The outline allows AI for explaining errors and learning, but you must review, test and be able to explain any code you submit.
Read every file, run the tests, and change something small yourself so you understand how it works.
