# Dependency Update Process

This document defines the regular dependency maintenance process for Variance. Recurring work and release status are registered in unil-ops Operations.

## Scope

Variance currently has five dependency surfaces that need regular review:

- Laravel Composer dependencies in `laravel/composer.json`
- Laravel front-end dependencies in `laravel/package.json`
- Medite Python dependencies in `medite/app/variance/pyproject.toml`
- Legacy PHP dependencies in `variance/composer.json`
- Container and workflow dependencies in Dockerfiles, Compose files, and GitHub Actions workflows

Important nuance for Medite:

- most Python dependencies are locked in `medite/app/variance/poetry.lock`
- audit Flask, Celery and Redis in the deployed interpreter, whether the selected revision locks them in Poetry or installs them separately
- pip, isolated build tooling and packages inherited from the base image also require an installed-runtime audit; a lockfile audit alone is insufficient

## Repository Automation

The repository now uses `.github/dependabot.yml` to open **monthly** update pull requests against the `development` branch.

Two PR streams are defined:

- `application`: Laravel Composer, Laravel npm, Medite Python, and legacy PHP Composer dependencies
- `infrastructure`: Dockerfiles, Docker Compose image tags, and GitHub Actions versions

The configuration is intentionally conservative:

- Runs monthly at fixed Zurich times
- Groups updates so the team reviews at most one application PR and one infrastructure PR per cycle
- Ignores major-version updates in the regular monthly flow
- Leaves runtime constraints such as `php` and `python` unchanged

Major framework/runtime upgrades stay separate on purpose. For Variance, they should be handled as dedicated requests because they can affect Laravel, Medite, container images, and staging rollout together.

Current adopted Laravel runtime baseline:

- Laravel framework line: `13.x`; use the selected release manifest for its exact version
- Laravel minor/patch releases belong to the normal Composer maintenance cycle; future Laravel majors require a dedicated compatibility review

- PHP runtime line: `8.3`
- Node runtime line: `22`

Other current runtime baselines:

- Medite Python line: `3.12`
- Legacy PHP line: `7.4`

Runtime policy for future monthly updates:

- Keep monthly PRs on the currently adopted runtime lines and accept patch/minor updates within those lines
- Revisit the next PHP runtime line with a dedicated request once the current line is stable on staging and before it falls too far behind PHP active support
- For Variance specifically, the next PHP runtime target should be `8.4`, but not as part of the ordinary monthly dependency PRs

## Validation Gates

Regular update PRs should be validated in Docker-backed environments, not against host-installed tools.

Automated checks:

- `dependency-checks.yml` validates compose files, runs Laravel PHPUnit, builds Laravel front-end assets, runs Medite tests, validates the legacy Composer manifest, and builds the three application images:
  - `laravel`
  - `medite`
  - `variance-app`

Notes:

- The Medite pytest suite is intentionally kept as a real integration gate and can take several minutes on the larger XML fixtures
- The legacy Composer job validates the manifest only; the legacy runtime is still exercised primarily through Docker image builds and application smoke tests

Local validation commands:

```bash
docker compose config
docker compose -f docker-compose.vm.yml config
docker compose exec -T laravel sh -lc 'cd /var/www/html && composer install --no-interaction --prefer-dist && composer validate --no-check-publish && composer test'
docker compose exec -T laravel sh -lc 'cd /var/www/html && npm ci && npm run build'
docker compose exec -T medite sh -lc 'cd /app/variance && poetry install --with dev --no-interaction --no-ansi && pytest'
docker compose exec -T variance-app sh -lc 'cd /var/www && composer validate --no-check-publish'
curl -I http://localhost:8080/
curl -I http://localhost:8080/admin/
curl http://localhost:8080/health
```

If a PR changes Dockerfiles or image tags, also rebuild locally:

```bash
docker compose build laravel laravel-queue laravel-scheduler medite variance-app
docker compose up -d
```

## Recurring Operations review

The authoritative cadence is in unil-ops `data/operations/schedules.json`:

- `variance-dependency-triage-weekly`: briefly classify security alerts, new/stale Dependabot PRs, failed checks, paused updates and unresolved upstream advisories into no action, next routine batch, or urgent work. Escalate urgent security fixes when discovered rather than waiting for the quarterly cycle.
- `variance-dependency-maintenance-monthly` (legacy ID retained): quarterly review of accumulated compatible update batches, Laravel 13.x releases and runtime support windows; audit Composer, npm, Poetry and the complete installed Medite package set, including pip and any Flask/Celery/Redis or tooling packages outside the selected lock. Check container and GitHub Actions changes too.

Operator decision November 16, 2026: use March 1, June 1, September 1 and
December 1 review/preparation anchors, first December 1, 2026, staggered from
Lumières. See unil-ops `docs/runbooks/projects.md#application-dependency-cadence`.
These are planning anchors, not deployment appointments. Existing security work
under #108/#283 retains its urgency. Dependabot's monthly PR generation and its
runtime constraints remain unchanged; monthly generation is not a monthly
merge/deployment obligation.

These are attended review obligations displayed by Operations, not unattended merge/deployment jobs or notification subscriptions. Keep successful automated runs in their normal logs. Reuse the existing operation for unresolved work; create a later dated operation only for an actual attended release or exceptional finding. Record completion and advance the next due date only after the review is performed.

A routine review with no changes needs no rebuild or deployment. For a candidate, run CI and the relevant browser/editorial checks, deploy to staging, and promote its exact tested image digests through an agreed production window with recovery prepared. Preserve service identity when reviewing internal image references: Laravel and Medite use different artifacts in the same registry repository. Never treat a digest update as proof of compatibility.

<a id="monthly-operating-procedure"></a>

## Quarterly Operating Procedure

Use this sequence for the quarterly routine batch, or an earlier security batch:

1. Review the current `application` and `infrastructure` PRs generated monthly by Dependabot against `development`; reconcile superseded candidates before qualification.
2. Review release notes and lockfile changes before merging.
3. Merge the lower-risk PR first:
   `infrastructure` when it is limited to patch/minor base image or action bumps, otherwise `application` first.
4. Run the local validation commands if CI exposes any ambiguity, especially around Medite and container rebuilds.
5. After merge to `development`, let the existing stage image workflows publish fresh stage images.
6. Deploy staging from `development` using the standard VM procedure in `descr/deployment_notes.md`.
7. Validate staging health and representative workflows: login/editor save, facsimiles/pagination, Medite calculation, publication and comparison readers. Select tests according to the actual change, including different text lengths and panel sizes.
8. Promote the exact accepted images to production in an agreed window using the recovery and observation procedure; merge with preserved history and fast-forward `development` to `main` after promotion. A branch merge alone is not a server deployment.

## Manual Follow-up Items

Some updates remain intentionally outside the automated monthly flow:

- Laravel major upgrades
- PHP major upgrades for `laravel/Dockerfile` or `variance/docker/Dockerfile`
- Python major upgrades for Medite
- MariaDB/Redis/Nginx/Apache major tag changes in Compose
- Any dependency update that requires schema changes, data migration, or public output re-generation

Those should be opened as explicit Variance requests with their own validation and rollback plan.

## Reproducibility Note

Medite now needs a committed `poetry.lock`. Without it, the Python dependency set drifts every time Poetry resolves from `pyproject.toml`, which is not compatible with a stable monthly update process.

Laravel and legacy PHP should also keep their lockfiles committed:

- `laravel/composer.lock`
- `laravel/package-lock.json`
- `variance/composer.lock`

## What Dependabot Does Not Cover Cleanly

- Internal `unillett/*:*-latest` images in Compose are part of the Variance release pipeline, not third-party dependency management
- Packages installed or inherited outside the selected Poetry lock, including pip and isolated build tooling
- Host packages on the staging VM
- Manual Laravel environment changes in `laravel.env`
- Database engine upgrades that require dump/restore planning
