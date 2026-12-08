# Production maintenance and reader development

Operation **#326** in unil-ops owns preparation and acceptance; **#179** owns
the reader redesign. These instructions cover local development only. They do
not authorize a production/staging rollout, data migration or legacy retirement.

## Two independent worktrees

The durable remote tracks are `maintenance/production` and
`refactor/laravel-reader-20261124`. The accepted December 8 maintenance hotfix
is recorded in `eaf48013879754bc71f880538fa235c0c6082a88`: Laravel 13.45.0,
HTTP Foundation/kernel 7.4.25 and routing/mailer/mime 7.4.24. The refactor retains
its separately qualified November dependency lock; it is not the production
baseline and must reconcile these fixes before a later release.
Commit source changes on the appropriate track and publish the branch explicitly.
Do not merge the refactor into production to deliver a hotfix. Existing `main`
and `development` references are historical integration/release lines with image
publishing workflows; branch publication alone does not authorize a deployment.


Paths below are relative to the canonical `variance-input` checkout.

| Purpose | Worktree | Branch | Local address |
| --- | --- | --- | --- |
| Current production hotfixes | `.worktrees/production-maintenance` | `maintenance/production` | `http://127.0.0.1:18181` |
| Laravel reader replacement | `.worktrees/reader-refactor` | `refactor/laravel-reader-20261124` | `http://127.0.0.1:18182` |

Maintenance combines the production Laravel source `230e09e`, Medite source
`a86564d`, and the captured production reader/public source and PageMarker
overlay. Its seven retained runtime images were verified through saved image
configuration digests and filesystem layers, rather than matching tag names.
The root historical Dockerfiles/Compose files are not a fresh production build
recipe. Use the local lane launcher and exact release artifacts.

The refactor worktree starts from development `6795960` with the source changes
from the separately tested November 24 #108 candidate, including PHP 8.3.37 and
the legacy upload-progress pool setting. This is a development baseline, not a
production-approved release or complete security clearance. The legacy reader
still runs in this lane for comparison; the Laravel replacement is implemented
locally and remains under development and qualification.

The two worktrees share Git object history only. Each has separate container
names, private application network, MariaDB volume, Redis, queue workers,
scheduler, credentials, session namespace, runtime files and upload trees.
Application containers have no external default route. Only a credential-free
relay joins an ingress network and publishes a localhost port. The explicit
subnets avoid the local Docker daemon's exhausted automatic address pool.

The maintenance lane selects the accepted December 8 Laravel hotfix image
(native configuration `9a25a023`, Docker Desktop OCI index `e513e7a9`). The index,
platform manifest and configuration digest were checked against the qualified
archive. PHP 8.3.36 and the captured production overlays remain unchanged.
The December 3 image is retained for recovery. Local configuration validation
passed without restarting containers; the next explicit maintenance-lane start
applies the new pin while preserving local data.

## Start, check and stop

Run from the chosen worktree:

```sh
python3 ops/local-lane/lane.py validate
python3 ops/local-lane/lane.py up
python3 ops/local-lane/lane.py check
python3 ops/local-lane/lane.py status
python3 ops/local-lane/lane.py stop
```

The launcher selects Docker context `desktop-linux`, the explicit local Compose
file and private image variables. It checks network, port and mount ownership
before lifecycle commands. Do not substitute the root `docker-compose.yml` or
combine this recipe with a VM Compose file.

`.lane/` is ignored and contains local-only generated credentials, fixture data,
frontend assets and writable caches. Preserve it alongside the named database
volume. Do not replace it with production environment files or NAS links.
There is no synthetic editor login account. The initial acceptance covers the
catalogue, login page and a small synthetic two-pane comparison.

For a genuinely new empty local lane, after loading the reviewed image artifacts
and providing the reviewed private legacy dependency archive:

```sh
python3 ops/local-lane/prepare.py
python3 ops/local-lane/lane.py init
python3 ops/local-lane/lane.py up
```

Preparation refuses to overwrite existing private state. Initialization verifies
the local database target and only migrates an empty database; a nonempty database
without its fixture receipt stops for review. This is not a production restore
procedure. Do not remove volumes or use `down -v` to resolve a startup problem.

## A production hotfix

1. Recheck the actual deployed revision, images, mounted files and private
   configuration against the captured baseline. Stop on unexplained drift.
2. Branch from the maintenance baseline, not the refactor branch. Make the
   smallest change and run its application tests in the maintenance lane.
3. Build from the exact production runtime artifact. For a code-only image
   patch, copy only reviewed code; do not implicitly reinstall dependencies,
   upgrade runtimes, migrate the database or change storage paths. Dependency
   changes belong to a separately qualified release.
4. Classify every changed path as image-delivered or host-mounted. Reader files,
   nginx/public assets and the PageMarker overlay require explicit host delivery
   or compatible mount reconciliation; an image replacement alone cannot update
   them. Preserve private settings and environment files on the host.
5. Keep old images and exact file preimages. Obtain fresh recovery evidence and
   an attended deployment window for a real rollout. Preserve later editorial
   changes; image rollback is not permission to restore SQL or media.
6. Incorporate the accepted fix into the refactor branch through a reviewed
   cherry-pick or equivalent adaptation, with tests on both implementations.

The maintenance-only `rehearse_hotfix.py` demonstrates an inert route added in
a new image, local container replacement, and return to the base image while
the refactor remains unchanged. It does not perform a VM deployment and must
never be treated as a production executor. Test image/source-overlay rehearsal
evidence is retained in the unil-ops #326 report.

## Storage and network migration contract

| Data group | Current consumer contract | Refactor requirement |
| --- | --- | --- |
| Editorial SQL, publication state and IDs | Laravel and reader; Laravel queue tables | Preserve IDs and publication meaning; use independent copied/synthetic SQL during development. Review schema compatibility before cutover. |
| Draft texts and comparison XHTML | Laravel storage public uploads; Medite `/app/storage_public` | Map producer and reader paths together; retain authorization for drafts/private material. |
| Published comparison mirror | Legacy `/var/www/uploads`, Laravel `/var/www/variance/uploads`, Medite `/app/uploads` | Introduce a storage abstraction first. Keep the legacy mirror until cutover and rollback compatibility are verified. |
| Facsimiles, cover images and PDFs | Upload tree, separate images tree, PDF path under uploads | Preserve stable URLs and manifests. A storage-path change must cover serving, publication, exports, permissions and backups. |
| Pagination sidecars, `_lignes`, exports and task data | Laravel private storage; shared `variance_data` for Medite | Keep private files private; map worker and web paths together. Do not expose them via a new static alias. |
| Sessions, caches, queue and scheduler state | Per-runtime mutable state | Keep namespaces and workers isolated. Never let a development worker consume production jobs. |

Replacing the reader does not require moving all files at once. Prefer an
adapter over existing paths for the first Laravel page. Validate publication,
draft preview, downloads, facsimiles, pagination, chapters and editor workflows
before removing legacy services, networks or mirrors. A later migration needs
an explicit old-to-new path map, copy/checksum process, handling of editorial
changes during preparation, and a reversible cutover. VM snapshots alone do
not cover external media storage.

## Evidence and limits

The November 24 preparation verified image identity, captured source overlays,
simultaneous local operation, database/write separation, real queue probes,
catalogue/login/reader content, image rollback and source-overlay restoration.
It did not import a production database, copy production credentials, validate
all real corpora, repair offsite backup metadata, deploy to a VM or implement
the new reader. Native deployment acceptance and migration acceptance remain
separate from this local infrastructure qualification.
