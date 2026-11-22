# AquaFish development context

- Project: IS207 fish store for Molly Dong Thap, using CodeIgniter 4 MVC.
- Read README.md for the team environment and workflow. Docker is the shared runtime; do not depend on host XAMPP PHP.
- TD reviewed schema was supplied on 2026-11-22: database/schema.sql (17 tables, 29 foreign keys). Preserve this design; use the immutable baseline migration for new databases and incremental migrations for later changes. Do not invent replacement business tables.
- Keep composer.lock and image digests committed. Use composer install for setup, not composer update.
- Run scripts/test.ps1 after changes. Tests use the separate db-test service and a database ending in _test.
- Do not reset dev volumes or re-import a baseline into an existing database. DemoSeeder only supports an empty catalog. See database/README.md for test-only demo and reset commands.
- Work on feature branches and open PRs to main. Record actual checks and limitations; do not claim Rulesets/review protections are enforced without verification.
- TD owns data design; BD owns architecture/use cases/business flows; XQ owns UI. B2B is a transaction type, independent of Customer membership.
