# AquaFish development context

- Project: IS207 fish store for Molly Dong Thap, using CodeIgniter 4 MVC.
- Read README.md for the team environment and workflow. Docker is the shared runtime; do not depend on host XAMPP PHP.
- Foundation only: use an empty MySQL database and /health until TD supplies the reviewed schema. Do not invent business tables or import a replacement schema.
- Keep composer.lock and image digests committed. Use composer install for setup, not composer update.
- Run scripts/test.ps1 after changes. Tests use the separate db-test service and a database ending in _test.
- Do not reset dev volumes or re-import a baseline into an existing database. Baseline/migrations/seed will be integrated after TD review.
- Work on feature branches and open PRs to main. Record actual checks and limitations; do not claim Rulesets/review protections are enforced without verification.
- TD owns data design; BD owns architecture/use cases/business flows; XQ owns UI. B2B is a transaction type, independent of Customer membership.
