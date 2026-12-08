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
still runs in this lane for comparison. Laravel entry pages and the separately
routed reader preview are described in [the reader contract](public-reader-contract.md).
Canonical comparison URLs continue to use the legacy reader.

The two worktrees share Git object history only. Each has separate container
names, private application network, MariaDB volume, Redis, queue workers,
scheduler, credentials, session namespace, runtime files and upload trees.
Application containers have no external default route. Only a credential-free
relay joins an ingress network and publishes a localhost port. The explicit
subnets avoid the local Docker daemon's exhausted automatic address pool.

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

The refactor lane also supports an explicitly selected copy of published public
comparisons (`dataKind: isolated-demo`). This does not change network or mount
isolation. The maintenance lane retains its original synthetic-only boundary.
See [the copied public demo contract](public-reader-contract.md#copied-public-comparison-demo)
for selection, verification and scoped removal. The generated local index is at
`http://127.0.0.1:18182/variance-design/local-demo.html`; its menu link appears
only in the local environment when the import receipt is prepared.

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

The proposed complete retirement, storage map and implementation gates are in
[reader-storage-migration-design.md](reader-storage-migration-design.md), reviewed
against the November 27 local refactor. It is a design, not an applied migration.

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

## Public entry pages (November 25, 2026)

Current local refactor routes:

| Route | Implementation |
| --- | --- |
| `/` | New minimal Laravel landing page with supplied designer icons/fonts |
| `/catalogue` | New Laravel catalogue: authors → works → comparisons |
| `/index.php` | Preserved legacy catalogue |
| `/catalogue-preview` | Laravel parity baseline with legacy presentation |
| `/tutoriel`, `/a-propos`, `/contact` | Laravel information pages with retained reader help, project text and public mailbox |
| `/tutoriel.php`, `/apropos.php` | Preserved legacy information pages |
| `/partenaires.php`, `/direction-scientifique.php` | Laravel information pages at their preserved public URLs |
| `/admin/` | Existing editorial application and authentication |

The exact nginx root location maps to Laravel's internal `/public-entry` route,
leaving Laravel's existing internal `/` editorial route intact. Public entry
locations clear forwarded prefixes; the controller rejects admin-prefixed access
and non-local/non-testing environments. The local launcher checks the new root,
catalogue, legacy catalogue, login and synthetic reader. This is not a VM release
recipe: do not deploy the local-only routing guards to production.

The supplied November20 IS Citadel fonts, menu SVGs and favicon are self-hosted
under `public/variance-design`; provenance hashes accompany the imported assets.
The new entry pages use no external CSS, JavaScript or fonts. Existing work images,
PDFs, information pages and comparison URLs still depend on legacy serving.
No legacy service can be removed based on this entry-page milestone.

Catalogue expansion uses native keyboard-accessible details/summary controls;
icon hover/focus restores the selected category. The November25 presentation
placed work descriptions and notices in a side panel on wide screens; the
November27 content-page layout below keeps them inline at every size.
The mobile layout is an implementation adaptation, not a separately accepted
designer mobile specification. Reader transitions and the reader itself remain
legacy. Reverting the root nginx addition restores the legacy homepage without
restoring SQL/media or changing the maintenance lane.

### Landing-page scale trial (November 27, 2026)

The initial local trial centred a two-column menu/artwork composition with
navigation up to 44px and artwork up to 400px, followed by the two original
project-introduction paragraphs. Julien then requested matching the other pages
once the introduction was restored. The landing page now uses the shared
content-page layout below: navigation and artwork at left, introduction at right,
with the same 28–32px desktop navigation, 240px artwork and 22px body text.
“En savoir plus !” links to `/a-propos`. On narrow screens the same shared layout
places navigation/artwork above the introduction. The original text, Citadel,
colours and hover/focus artwork are preserved. Source-only rollback requires no
proxy, database, media or maintenance-lane change.

### Shared content-page layout (November 27, 2026)

Landing, Catalogue, Tutoriel, À propos, Contact, Partenaires and Direction scientifique share a left navigation
column and a right content column within the same 1600px desktop shell.
Navigation scales from 28 to 32px on desktop; content uses 22px text and a prose
measure capped at 65ch. The selected navigation link is underlined and brown. Admin and local demo
links remain secondary, with the current designer artwork below the menu.
Below 900px navigation sits above content and artwork moves alongside it.

The catalogue tree is a separate content region rather than nested in the menu.
All seven page headings are visually hidden for accessibility; the catalogue’s
two visible section headings use small caps. All seven desktop pages use the same
260px maximum navigation column and gap, keeping menu and content origins stable
when navigating. A stable scrollbar gutter prevents shifts between short and
long pages. Grid rows align at the start so short content does not introduce
extra space above the second row on tablet/mobile. Long comparison labels retain
the wider space; narrow screens wrap without clipping.
Author/work/comparison hierarchy and native keyboard disclosures are preserved;
on desktop, hovering/focusing/clicking a work with presentation metadata replaces
the left-column artwork with its existing vignette, description and notice PDF.
The selection persists while the pointer reaches the notice; a close control
restores the artwork. Closing the author or switching to a work without metadata
clears the preview. The original DOM nodes are moved, not copied. On narrow
screens or without JavaScript, descriptions and notices stay inline with the
comparisons. Existing copied works without presentation metadata keep the icon. Information pages now
scroll with the document instead of inside fixed-height panels. Tutorial section
headings use h2 beneath the page h1, with existing prose and illustrations
preserved. Contact is left aligned with a prominent public mailbox link. Reader drawer
styles, routes and data are independent of this presentation change.

Public-page navigation retains Variance/Catalogue, then À propos, Tutoriel,
Partenaires, Direction scientifique and Contact as full-size primary links.
Admin and the local demonstration link remain smaller secondary links. The
reader menu retains its compact presentation. Partenaires and Direction scientifique use
their existing `/partenaires.php` and `/direction-scientifique.php` destinations.
Since November 27, both destinations use the shared Laravel information layout,
with preserved partner credits and scientific contacts. Reader Catalogue/Tutoriel
links retain their existing drawer behavior; other links remain full-page links.

All seven public pages include a black UNIL vector signature at the foot of the
first navigation column, below the designer artwork. It is 100px wide. On desktop
it sits near the viewport bottom when space permits; on narrow screens it follows
the navigation in normal flow. The existing application white logotype supplies
the unchanged geometry; a black fill and source/output hashes are recorded in
`public/variance-design/unil-logo-provenance.json`. The signature links to the
university website and retains an accessible institution name. Reader panels and
controls do not use this full-page signature.

### Preserved parity baseline


The refactor lane exposes `http://127.0.0.1:18182/catalogue-preview` through
Laravel. `/index.php` remains the legacy catalogue for direct comparison. The exact nginx
preview location passes its query string to PHP-FPM and clears any incoming
forwarded prefix. The existing `/admin` rewrite/authentication is unchanged.
The controller rejects non-local/non-testing environments and requests forwarded
through `/admin`. The preview is excluded from editorial maintenance mode only;
editorial routes retain their existing maintenance/authentication controls.

`PublicCatalogue` performs catalogue queries and preserves author order, trailing
title-year order with ID ties, 40-work pagination, comparison labels/order and the
separate unpaginated allographic section. `PublicCatalogueStorage` reads the same
published mirror as legacy PHP. All six XHTML components must exist. Explicit
`dev` scope is additionally excluded even if stale files remain in that mirror;
imported legacy comparisons with null scope remain visible when complete.
Paths resolving outside the published root are rejected. Existing notices and
stable comparison links are retained. Empty cover names use the existing fallback
image directly, avoiding the legacy directory request that returned 403.

The Blade templates preserve legacy content and presentation for comparison.
CSS, JavaScript and image assets are still served by the legacy stack; Google
Fonts, jQuery and Font Awesome still involve external browser requests. This is
not a claim that the public page works with legacy containers or external assets
removed. The editorial database, media paths and networks have not migrated.

Qualification covers synthetic fixtures, desktop and 390-pixel phone navigation,
and the catalogue/admin regression suites. Run the tests in an isolated test
application with the locked development dependencies, a generated testing key,
SQLite `:memory:` and disposable filesystem roots, never in a lane with retained
editorial data. The base `Tests\TestCase` performs filesystem cleanup:

```sh
vendor/bin/phpunit --filter 'PublicCatalogueTest|AdminMaintenanceModeTest|SecurityRouteAccessTest|RoutesAndSchedulerConfigurationTest|LegacyCatalogRenderingTest'
```

Recovery is source-only: restore the preview additions to nginx/routes and reload
only the refactor proxy after `nginx -t`. The legacy catalogue remains immediately available at `/index.php`. No database/media restore, image rebuild or maintenance-lane change is
needed. The new preview has not been deployed to either VM.

### Expanded synthetic catalogue review

From the refactor worktree, after starting its lane:

```sh
python3 ops/local-lane/catalogue-fixtures.py --apply
```

This one-time guarded addition requires local environment, the isolated MariaDB
name/host, the refactor identity file, no users, and the original single-author,
single-work synthetic database. It adds four labelled demo authors, 47 works and
synthetic comparisons. Including the original fixture, 43 main works and two
allographic works are public; three draft/incomplete cases are deliberately
hidden. It supplies a synthetic cover and valid PDF notice. The existing reader
fixture remains unchanged. There are no real editorial records or new accounts.

A transaction rolls back failed SQL inserts; files written by a failed attempt
are removed. The successful receipt in private storage makes subsequent runs a
no-op, not a repair/resynchronization. Unexpected baseline or asset drift stops
for review. Do not remove volumes or reset the database to retry. These fixtures
remain local for visual review and must not be imported to a VM.

### Information pages

The local public routes `/tutoriel` and `/a-propos` reuse the same environment and
forwarded-admin-prefix guards as the catalogue. They remain accessible during
editorial maintenance; their `/admin/...` counterparts and production-environment
Laravel requests are rejected. Their legacy `.php` URLs remain unchanged.

The new menu selects each page’s supplied icon. Long information content scrolls
in a keyboard-focusable left panel on wide/tall windows and in document flow on
smaller windows. Original page text and seven tutorial illustrations are retained;
the illustrations now live under `public/variance-design/tutorial`, with source
hashes in its provenance file. The tutorial still describes the existing reader;
its content must evolve with the later reader interface. No legacy CSS/JavaScript
is required by these two pages. Contact opens a dedicated page with a short invitation to write, a prominent `mailto:variance@unil.ch` link and a link to Direction scientifique. It does not duplicate the team’s names and addresses or submit mail through the application.

To revert this phase, revert its source commit, validate nginx and reload only the
refactor proxy. Do not restore data or recreate services. The local lane checker
includes all information pages as well as catalogue, legacy and login checks.


Partenaires and Direction scientifique now use two exact nginx locations and
named Laravel information routes at their existing `.php` URLs. They reuse the
same local/testing-only and forwarded-admin-prefix guards, and stay available
during editorial maintenance. Original legacy PHP files remain in place for
recovery. Partner logos are copied unchanged to `public/variance-design/partners/`
with source hashes in `provenance.json`; these pages need no legacy scripts or
external assets. Partner credits, postal addresses and scientific contacts are
preserved. The malformed relative `www.s-a-v.org` link is normalized to an
absolute HTTPS URL; external destinations have not been audited. Scientific contacts are presented on Direction scientifique; Contact links there
instead of repeating those details.
Scientific direction retains the legacy grouping: two directors side by side,
coordinator to their right and committee below. Container queries stack the
coordinator and then the directors as the content column narrows, retaining the
shared typography and navigation.
The partner image/text grid stacks on narrow screens; both pages retain hidden
page headings, shared navigation geometry and the small UNIL signature.

Recovery for these two pages is a source revert followed by `nginx -t` and a
reload of only the isolated refactor `variance-proxy`, via the validated local
lane helper. No database, media or container recreation is required. Feature
checks must run in a disposable network-disabled copy, never against the
retained demo lane: the test harness deletes its fixture filesystem paths.


### Reader boundary

The [public comparison reader contract](public-reader-contract.md) specifies
identity resolution, publication checks, the isolated preview namespace,
XHTML/media boundaries and later storage/network recovery. Existing canonical
comparison URLs still reach the integrated legacy service; the separate local
preview below now renders qualified source/target text through Laravel.

### Local reader text preview

On the refactor lane only, open
`http://127.0.0.1:18182/reader-preview/lane_fixture/reader_fixture/comparaison/v1-v2`.
The first two-pane view includes keyboard-accessible marker correspondence,
catalogue return and an explicit link to the complete legacy reader. It uses the
supplied fonts/brown colour, with responsive text flow. The initial text-only
fixture has no media/chapter dataset; the additive navigation demo below covers
those features. The preview now includes the four variation inventories and
spelling/punctuation emphasis controls where tagged content is present. Canonical
URL replacement remains outside this preview.
Catalogue comparison links deliberately continue to open the complete reader.

The original lane initializer creates block-shaped placeholder XHTML that the
strict content loader rejects. Prepare the existing synthetic reader comparison:

```sh
python3 -B ops/local-lane/reader-fixture.py --apply
```

This checks lane/network/mount identity and a read-only database identity query
(local database, zero accounts, the exact synthetic comparison). It replaces only
six known published mirror files with representative inline markup and asymmetric
French text. It writes no database rows, editorial files or real corpus content.
Original bytes remain in private `.lane/reader-preview-fixture-backup`; the receipt
is `.lane/reader-preview-fixture.json`. Repeated preparation verifies the recovery
and expected bytes; unexpected/partial changes stop for review. Do not use it as a
general importer or run it with Python assertions disabled.

Source changes are bind mounted. Validate the current mounted proxy configuration
and reload only `variance-proxy` through the validated local lane helper. No image
build, container recreation, network or mount change is needed. `lane.py check`
adds the preview to its existing eight checks when the fixture receipt is prepared.
The local preview is restricted to local/testing and is inaccessible through
`/admin`; production deployment is not authorized by these instructions.

To recover this slice, first run the scoped fixture restoration while its script
is still present:

```sh
python3 -B ops/local-lane/reader-fixture.py --restore
```

It checks and restores only those six synthetic mirror files. Then revert the
preview source commit, validate nginx and reload only the local proxy. Keep the
fixture backup and `.lane/reader-preview-nginx-before.conf` for review; never copy
an old proxy preimage over later unrelated changes. There is no SQL or real media
restore. The independent maintenance worktree/branch remains the production
hotfix starting point; this preview is not a maintenance release dependency.

### Local facsimile and chapter demo

The additive demo is
`http://127.0.0.1:18182/reader-preview/lane_fixture/reader_fixture/comparaison/v1-v2-preview`.
It has distinct source/target images, two chapters and repeated printed page label
`1` in separate volumes, exercising zero-based occurrence selection. All images
are visibly labelled synthetic. The existing `v1-v2` fixture is preserved.

```sh
python3 -B ops/local-lane/reader-navigation-fixture.py apply
python3 -B ops/local-lane/reader-navigation-fixture.py verify
```

The helper verifies the isolated lane, zero accounts and exact existing fixture
relationships. Before adding data it captures the local database in private
`.lane/reader-navigation-recovery/`, checking its nonempty dump structure/footer.
This capture is retained; it is not a claimed full database restore rehearsal.
It creates one synthetic comparison and two chapter rows, plus twelve exact new
published files (six XHTML, four generated PNGs, two manifests). It never overwrites
pre-existing paths. The receipt records row/file hashes and created directories.
Unknown files, changed rows or an interrupted preparation stop for review.

For scoped recovery, while the helper/source is still present:

```sh
python3 -B ops/local-lane/reader-navigation-fixture.py restore
```

It verifies the exact recorded database rows and file hashes, deletes only its
three rows/twelve files and removes only its newly created directories when empty.
Other rows/files and the earlier fixture remain. Do not replay the full SQL capture
over later work as a routine rollback. Restore this demo before reverting the
navigation implementation; bind-mounted application source needs no proxy change,
container recreation or network/storage migration. If also recovering the earlier
text-only preview, follow its separate six-file recovery above afterwards.

The reader now offers image selection, full-image access and chapter navigation
only through fresh publication/manifest checks and unambiguous chapter ownership.
An invalid/missing image remains an explicit text-only case. The historical folder-
only chapter schema can be ambiguous across works; this preview withholds those
lists and does not migrate or repair their ownership. Full corpus, native Safari,
graphic-design and deployment acceptance remain separate.

### Local variation inventory preview

Both retained reader demos now expose their existing replacement inventory. Open
**Remplacements** and select its entry to navigate both text panes. The other
three inventories are empty in these synthetic demos and say so. No new fixture
files or database rows are needed. Orthographe/Ponctuation controls appear only
when those tags occur; they are intentionally absent in the retained demo.

Public-corpus validation uses temporary captures and a disposable SQLite replay,
not an import into this retained lane. See the [reader contract](public-reader-contract.md#variation-inventories-and-emphasis)
for paired-marker compatibility, unchanged text semantics and explicit gaps.
This slice changes bind-mounted view/script/style and tests only: revert its source
to recover the earlier interface. It requires no proxy reload, SQL restore or
fixture restoration. The separate recovery obligations for earlier text/navigation
fixtures still apply if reverting those earlier implementations.

### Switching between local reader comparisons

Open **Comparaisons** in either retained reader demo. The original `v1-v2` text
preview and `v1-v2-preview` image/chapter demo link to each other, with the current
choice identified. Native links also work without JavaScript. Each destination
rechecks publication and loads its own text, media and chapter data; the original
text fixture still has no images and its ambiguous chapter folder remains withheld.
The catalogue and complete-reader link retain their canonical legacy destinations.

The selector reads existing data only. No fixture preparation, SQL mutation,
proxy reload, image build or container recreation is required. Recover this slice
by reverting its source commit, preserving later unrelated work. Previous fixture
restoration commands apply only when reverting their earlier source/data slices.
See [comparison switching](public-reader-contract.md#switching-comparisons-within-a-work)
for identity, ordering, label and bounded-candidate rules. Operations #328 retains
the remaining reader work and acceptance scope.

### Direct passage navigation and reading settings

The reader highlights both ends of a paired text link. Published additions and
deletions can be selected by pointer or Enter/Space; the opposite pane shows a
verified neighbouring common passage when one exists, distinguished by a dashed
outline and a context status. It does not manufacture a counterpart for missing
replacement/displacement markers. Public-corpus and synthetic checks cover the
different cases; the retained demo has simple paired text and keeps its original
fixture bytes.

Open **Affichage** in either demo for text-size, line-spacing, typeface and contrast
radio controls. Standard preserves Citadel and the light palette. Text settings
affect the two text panes; contrast adapts the full reader interface. Settings
start at standard on a newly opened comparison. No JavaScript means standard
reading with the controls explicitly disabled. The retained demo, canonical reader,
editorial login and independent maintenance lane remain available.

Each facsimile offers **Zoom ×2** with native scrolling, arrow-key navigation when
focused and mouse dragging. The original-image link remains available. A different
image resets zoom; loading/failure disables it until a valid image loads. Source
and target retain independent state. Zoom uses the existing bounded image routes;
no new publication/file-access decision is made by this UI slice. Touch-device,
Safari and final design acceptance remain separate from local Firefox validation.

This slice changes bind-mounted source only; revert its source commit to recover
the preceding interface. No fixture restore, SQL write/restore, proxy reload or
container/network/storage change is required. Earlier fixture recovery rules remain
applicable when reverting their owning implementations. The technical limits are
in the [reader contract](public-reader-contract.md#direct-text-correspondence-and-one-sided-context).
