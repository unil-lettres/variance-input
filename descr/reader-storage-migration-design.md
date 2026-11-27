# Laravel reader retirement and storage migration design

Review dated 2026-11-27, source baseline `37ca75a` on the isolated reader-refactor
branch; independent production-maintenance baseline `1a82b24`. Coordination is
Operations **#179**, reader **#328**, public pages **#327**; existing **#136** owns
private-artifact relocation. This is a proposed design and implementation
sequence, not an implemented storage contract or a staging/production executor.

## Evidence and limits

Reviewed local application paths, proxy rules, tracked Compose definitions,
publication and Medite code, editorial/media consumers, export and backup
contracts. Read-only Docker inspection through the validated local lane helper
confirmed ten running services and their mounts/networks. No service, data,
network, image or external VM was changed; no credentials or corpus payloads
were collected.

The lexical reference index records 436 locations in 71 tracked files; it is a
review aid, not proof that dynamic path construction or every script is covered.
The local inspection verifies topology, not baked-image/source parity for every
service (notably Medite). Source/metadata review is not editorial acceptance, corpus migration validation,
a load test or a restore drill. VM Compose files are reference candidates, not
proof of deployed configuration. Before a VM rehearsal, inspect exact running
images, overlays, host paths, NAS mounts, owners and backup coverage afresh.
Dated evidence: unil-ops `docs/reports/variance-architecture-review-2026-11-27/`.

## Findings that determine the design

1. **Reader replacement is incomplete at the routing boundary.** Catalogue links
   still use canonical `/{author}/{work}/comparaison/{folder}` URLs; the proxy's
   default route goes to legacy Apache. Laravel is at `/reader-preview/...` and
   rejects environments other than local/testing. Removing that guard alone is
   not a release: raw URI checks, facsimile links, report session path, headers,
   maintenance rules, admin prefix handling and URL builders need one review.
2. **The new reader still reads the old published mirror.**
   `config/public_catalogue.php` points to `base_path('../variance/uploads')`.
   `PublicCatalogueStorage`, `PublicReaderFile` and `PublicReaderMedia` enforce
   file/identity/manifest restrictions which must survive the root change.
3. **There are real copies and mount aliases.** In the local lane, `.lane/uploads`
   is mounted as Laravel `public/uploads`, `/var/www/variance/uploads`, legacy
   `/var/www/uploads` and Medite `/app/uploads`. Those names are one source.
   `.lane/storage/app/public/uploads` is a different tree. Medite mirrors outputs
   from the former into the latter; publication copies back into the mirror.
   Renaming or deleting one alias is not evidence of reclaimable duplicate bytes.
4. **Private placement is unfinished (#136).** TXT/TEI versions, comparison drafts
   and Medite inputs remain under upload/public trees, with nginx deny rules.
   These restrictions are valuable but should become defence in depth, not the
   mechanism separating all drafts from public files.
5. **Publication is not an atomic bundle switch.** `PublishController` writes
   components individually, reports missing components, publishes manifests and
   media, then changes scope. Some media failures become warnings. A new design
   must not replace this with another partially visible directory copy.
6. **A dev site remains a functional dependency.** `ComparisonController` builds
   `/dev/{author}/{work}/comparaison/{id}` links; legacy `dev/display.php` reads
   draft output by numeric ID. The inspected PHP route has no Laravel session
   authorization. Its replacement must have an explicit preview-access contract,
   not silently convert dev publication into public publication or remove it.
7. **Neither local network belongs exclusively to legacy.** All services use the
   internal `lane` network; only the local relay also uses `ingress`. Removing
   `variance-web` and `variance-app` does not justify deleting either network.
8. **Names containing legacy do not imply obsolete functionality.** Imported data,
   read-only ownership rules, corpus-specific facsimile order, chapter contracts,
   encoding recovery and downloadable export format can outlive the PHP runtime.

## Implemented compatibility foundation (November 27)

The first stage-A slice introduces `ArtifactPaths::publishedRoot()` and
`PublicUrls`. Both catalogue file lookup and bounded reader-media reads now obtain
their root from the former, retaining `public_catalogue.published_root` and the
existing mirror backend. Root resolution is not cached; invalid/missing roots
fail closed. File policies remain in their consumers: catalogue containment and
the reader's stricter no-symlink rule are intentionally not conflated.

Outbound canonical comparison, preview, facsimile, report, notice and cover URLs
now use `PublicUrls` across the public services/templates. The provider formats
already-qualified identities; it grants no access and does not replace validation.
Catalogue destinations still use the legacy canonical URLs; preview links keep
`/reader-preview`. Request guards, proxy routes, report session/CSRF scope and
publication visibility rules have not changed. URL roots are deliberately not
made independently configurable while those request boundaries remain fixed.

The second stage-A slice extends `ArtifactPaths` over the existing editorial
layout. Version TXT/XML naming is shared by upload, editing, downloads, pagination,
reader cache fingerprints, deletion, import/backfill and synthetic testbed commands.
Draft comparison paths are shared by models, editors, comparison inspection,
publication, export lookup and pagination. Comparison cleanup uses the same
Medite input naming as launch, while retaining its existing deletion scope.

Laravel now obtains paired local/remote Medite input paths and Flask output names
from this provider. The existing `/app/uploads` protocol and Python's output
mirroring remain unchanged. XML fallback order stays editorial storage, public
alias, then legacy mirror; each consumer keeps its previous selection policy.
In particular, legacy launch eligibility still checks only the first two paths.
Publication/export keep their existing public-alias draft fallback. These are
compatibility rules, not a conflict-resolution policy for physical migration.

The new adapters neither resolve symlinks nor select files, validate untrusted
segments, authorize access, or make editorial roots independently configurable.
`public_catalogue.published_root` remains a read-side setting; changing it does
not relocate writers. Filesystem disk configuration, deployed mount aliases and
all writers must be reconciled together before a storage switch.

Validation uses disposable synthetic data with native Linux storage permissions:
the workflow suite covers import/editing, pagination, Medite request staging,
publication, exports and access boundaries. Added cases preserve conflicting-copy
precedence and source bytes, reject missing inputs, protect neighbouring staged
inputs during cleanup, and exercise publication/export from the public alias.
Flask HTTP is faked in these tests: they do not qualify an actual Medite job or
mounted-image parity. Dated evidence is in unil-ops
`docs/reports/variance-editorial-paths-2026-11-27/`.

The third compatibility slice centralizes facsimile series/queue names, recovery
directories and cancellation flags across upload/reset, restore/cancel, image and
manifest jobs, version deletion, publication, export and reader cache fingerprints.
Cover/PDF mirror paths, artifact health checks, database-backup default and legacy
import/testbed defaults also use the adapters. CLI overrides still take precedence.
The historical fixed `/var/www/variance` mount remains distinct from the
app-relative mirror. Queued image jobs retain their scalar disk/path payloads;
the provider is resolved when checking cancellation, not serialized into jobs.
Framework heartbeats, sessions, logs and rebuildable caches remain runtime paths.

Python's `artifact_paths.py` names the unchanged shared export locations, result
URLs and component mirror mapping. It deliberately preserves lexical path
mapping; this does not implement #135 canonical-path/authentication hardening.
One actual synthetic Medite task was run synchronously in a disposable container
using the pinned local image and reviewed Flask/provider overlays, first with the
previous Flask code and then with the new code. All 15 generated/mirrored files
matched by hash, including the six XHTML components; inputs and result URLs were
unchanged. This proves that bounded task body, not Celery/Redis dispatch, deployed
image parity, large-corpus behavior or a complete cross-service editorial journey.
The retained lane's Medite image was not rebuilt or replaced.

The full PHP workflow suite passes 242 tests/2,071 assertions. Added tests execute
real image processing after job serialization, reset/cancel/restore, late-job
cancellation, version cleanup preserving neighbouring recovery files, and work
media replacement/deletion. Four Python mapping tests also pass. Evidence:
unil-ops `docs/reports/variance-media-paths-2026-11-27/`.

The main compatibility adapters are in place; stage A still needs a final
path/disk/mount inventory reconciliation and a connected disposable editorial
journey before claiming closure. Filesystem disk definitions, public URLs,
manifest formats, import protocols and framework runtime paths must retain an
explicit disposition in that inventory. Configurable roots, private relocation
(#136), task ownership, atomic publication and service retirement are not
implemented by these adapters. The original sequence and recovery gates remain.

## Current to target storage map

All target paths below are **proposed**, relative to an environment-owned data
root mounted consistently as `/srv/variance`. IDs determine physical paths;
existing author/work/comparison slugs remain the public URL identity. Preserve
existing names inside imported payloads where markers/manifests depend on them.
Do not normalize text, rename image codes or regenerate scientific output during
file migration. The map must relate every ID, slug, original path and checksum.

| Data class / present locations | Writers and readers to adapt | Proposed authoritative target / exposure |
| --- | --- | --- |
| TXT/TEI: `storage/app/public/uploads/versions/{folder}.{txt,xml}`, plus `public/uploads/versions` and legacy import fallbacks | `VersionController`, `Version::getXMLFilePath`, `EditorController`, Medite staging, import/backfill commands, `VersionReaderService` | `private/versions/{id}/source.{txt,xml}`; authenticated, authorized downloads only |
| `_lignes`, pagination JSON: `storage/app/private/lignes`, `private/pagination` | `PageMarkerService`, `ApplyLignesJob`, version editor/readers, import/rebuild commands | `private/versions/{id}/pagination/`; retain raw input, offsets, hashes and revisions |
| Draft comparison XHTML: `storage/app/public/uploads/{a}/{w}/comparisons/{id}`, legacy mirror, flat `uploads/comparisons` fallback | Medite, comparison/editor controllers, `InjectComparisonPaginationJob`, `PageMarkerService`, exporters | `private/comparisons/{id}/draft/`; preserve six components and originals/restoration artifacts |
| Medite staged inputs `uploads/__medite_inputs/{id}`, `/app/uploads` output and `/app/storage_public` mirrors; `variance_data` | `MediteController`, `flask_app.py`, diff runner, polling/postprocessing | `private/medite/{task-id}/input/` and `output/`; validated task-owned workspace, then explicit promotion to comparison draft |
| Facsimiles and manifests in both `storage/app/public/uploads/{a}/{w}/{v}` and mirror | `FacsimileController`, `ProcessFacsimileImage`, manifest save, publish, version reader, exporter | Editorial series in `private/versions/{id}/facsimiles/`; curated comparison manifests in private drafts; only published generations referenced below are public |
| Facsimile upload queue, backups and cancellation flags under `private/facsimile_*` | upload/reset/cancel handlers and image jobs | `private/facsimile-jobs/` and `private/recovery/facsimiles/`; preserve cancellation and previous-series recovery |
| Published six-file comparisons in storage public and mirror | `PublishController`; new catalogue, resolver, content loader, media reader | `published/comparisons/{id}/releases/{revision}/`; immutable complete bundle and publication manifest |
| Published facsimiles, thumbnails and role manifests | publisher; new reader and compatibility media routes | `published/media/versions/{id}/{generation}/`; immutable shared media generation, explicit references from each release |
| Work cover `public/uploads_images/{name}` and mirror; notice `public/uploads/pdf/{name}` and mirror | `MediaController`, catalogue, reader notice, import ID map, deletes | editorial assets `private/works/{id}/`; published `published/works/{id}/{generation}/`; preserve `/uploads_images/{name}` and `/uploads/pdf/{name}` through checked URL mapping |
| ZIP exports/status under `private/exports/comparisons` | `LegacyExportService`, `GenerateLegacyExportJob`, download/status endpoints | `private/exports/`; authorized download, retain legacy-compatible ZIP format without PHP service |
| Reader cache, pager progress, locks, queue/scheduler heartbeats, sessions/cache/logs | Laravel web, workers, scheduler, health, report flow | Framework runtime remains `/var/www/html/storage` as one runtime volume; rebuildable data separated from durable source and recovery evidence |
| SQL, job/task ownership, publication state, chapters, permissions | Laravel/queue/scheduler, Medite task association | MariaDB volume retained; preserve IDs/permissions. Any publication-revision migration is additive and separately tested |
| SQL dumps, recovery inventories, imported ID mappings and archives | `BackupDatabase`, external backup automation, import tooling | Protected backup/recovery roots; include private+published payloads and SQL as a coherent set, not just framework storage |

A single `ArtifactPaths` contract (name proposed) should resolve logical IDs to
canonical local paths and safe client URLs. Configure disks/roots centrally;
controllers, models, jobs and Python must not derive roots with `../variance` or
replace container path prefixes by string substitution. The first implementation
can map to existing roots without moving bytes, exposing every consumer before
switching the backend. Keep the old publication adapter/mirror functional through the private-storage
transition until generation publishing and public reading are qualified together.
A compatibility adapter is temporary and explicit; it
must not silently pick whichever conflicting copy exists first.

Physical placement remains environment-specific. The logical root is not an
instruction to move NAS data onto VM disk. Private and published roots may have
different backing mounts. Never assume cross-filesystem rename is atomic. Avoid
nested mounts which hide an earlier PDF directory: production reference Compose
has a separate `var/uploads_pdf` overlay, unlike the local lane's nested alias.
Determine real paths, mount IDs, file inventories and checksums before mapping it.

## Publication and access contract

Proposed publication transaction:

1. Resolve a comparison and lock publication for that ID. Verify current rights,
   version revisions, complete six components, valid XHTML and manifest targets.
2. Stage a new immutable release and any new media generations without modifying
   the current release. Verify copied bytes and all required image/PDF references.
   Optional absent media may remain explicitly absent; missing referenced media
   must not silently pass as a complete successful publication.
3. Install the finished generation on the destination filesystem, then activate
   its revision in one database transaction. Readers resolve one revision for the
   whole response; concurrent reads see the previous or next complete bundle.
4. On failure, keep the previous active revision. On DB activation failure, retain
   an unreferenced generation for reviewed cleanup. On unpublish, revoke active
   public resolution immediately; keep bytes for recovery/retention. Test old
   facsimile URLs and browser/proxy caches, not only catalogue disappearance.
5. Retire unreferenced generations only after a reference/retention audit across
   all comparisons sharing those facsimiles. Never delete a version's shared
   images merely because one comparison is unpublished.

An explicit publication-revision record/pointer will need an additive schema
proposal and compatible recovery testing. Do not change `publication_scope`
semantics incidentally: the current resolver accepts `prod` **and null** when a
complete published bundle exists, while unpublish sets null and removes files.
Historical imported publications must be classified from DB identity plus files;
new inactive records must not become public merely because recovery bytes exist.

Retain `is_legacy` provenance and current editing restrictions. Importing source
files into the new physical layout does not authorize editing previously
read-only works. Do not infer equivalence of duplicate slugs across works or
relax the new resolver's ambiguity and same-work checks.

Serve private files via policies and authorized endpoints, never a generic
`/storage` alias. Public compatibility routes resolve only active published
objects, with exact component/image/type allowlists. They must not expose source
TEI, `_lignes`, sidecars, temporary inputs, archives or arbitrary filenames.
Existing `PublicReaderFile` rejects symlinks: use a validated revision directory
selected by the publication record, not an unreviewed `current` symlink.

## URL and legacy dependency disposition

| Current entry point/dependency | Target and proof required |
| --- | --- |
| `/`, `/catalogue`, seven information pages | Laravel shared pages; replace local/testing gate with reviewed deployment enablement. Preserve canonical titles/links and required robots behavior |
| `/{author}` and `/{author}/{work}`, `index.php`, `index_filtered.php` | Laravel catalogue filtering or a preserving redirect with explicit parameters. Do not redirect every old deep link to an unfiltered homepage |
| `/{a}/{w}/comparaison/{folder}` and numeric chapter suffix | Laravel reader at the same URL; chapter identity/selection and old fragments need legacy-versus-new tests |
| `display.php?...` and old `.php` information links | Strict compatibility mapping to canonical Laravel routes; audit observed links/corpus before eliminating aliases |
| `/reader-preview/...` and its facsimile/report URLs | Central route builders during transition; preserve local preview until canonical route acceptance, then explicit compatibility/retirement disposition |
| `/dev/...` catalogue and numeric-ID comparisons | Recommended: authenticated Laravel editorial preview with existing work/comparison policies. Whether external reviewers need controlled share links is a product decision before this route is switched; no new public draft exposure by default |
| `/uploads/...`, `/uploads_images/...`, notices and embedded manifest URLs | Checked mapping to active published assets. Manifest parser currently expects `/uploads/{a}/{w}/{v}/...`; keep that input compatibility while physical files move |
| `/admin`, API, editors, downloads, health, queue monitor | Preserve prefix/session/authentication boundary and role-specific behavior. Keep root landing distinct from internal editorial `/` |
| Reader error report | Update raw URI guards, cookie name/path, CSRF/rate limit and routes together; local tests do not establish real-mail delivery readiness |
| Tutorial images, fonts/icons, favicons and old static assets | Copy only used assets into maintained public assets with provenance; verify actual browser requests, not just HTML rendering |
| Legacy exports/importers/corpus corrections | Keep required data-format features and historical mapping evidence; refactor their path providers. Remove runtime dependencies, not necessary interoperability |
| Legacy PHP files, vendor, Apache config, builds, CI and health targets | Remove from refactor only once replacement journeys pass with no fallback. Update Compose dependencies, local launcher/fixtures, probes and CI matrices |

The public-root/admin split should retain the existing prefix handling initially;
introducing a new admin routing scheme at the same time would add an unrelated
migration. Centralize public URL construction before changing canonical routing.
Do not rely on removing Admin from navigation as an access-control change.

## Target service and mount topology

Keep seven long-running application services: nginx proxy, Laravel web/FPM,
Laravel queue, Laravel scheduler, Medite, MariaDB and Redis. Remove the integrated
`variance-web` Apache and `variance-app` PHP-FPM services once proven unnecessary.
The local relay is an isolation convenience, not an eighth required VM service.
Keep any asset-init job needed for immutable frontend builds. Do not combine web,
queue and scheduler lifecycles just to reduce the service count.

```mermaid
flowchart LR
    Browser --> Edge[HTTP frontend / local relay]
    Edge --> Proxy[nginx: code assets + Laravel routing]
    Proxy --> Web[Laravel public + admin]
    Web --> DB[(MariaDB)]
    Queue[Laravel queue] --> DB
    Scheduler[Laravel scheduler] --> DB
    Web --> Medite[Medite + Celery]
    Medite --> Redis[(Redis)]
    Web --> Private[Private editorial files]
    Queue --> Private
    Scheduler --> Private
    Medite --> Workspace[Private Medite workspaces only]
    Web --> Published[Published generations]
    Queue --> Published
```

- Web/queue have the necessary private and published read/write mounts; application
  policies remain the public/private boundary within the single Laravel process.
  This is not OS isolation between public and admin PHP. Separate FPM roles would
  be another design if that stronger boundary is required.
- Medite mounts only its task workspace, using the same absolute path convention;
  Laravel stages validated inputs there and promotes outputs. It must not write
  directly into published storage. Preserve one-task concurrency/input limits;
  memory containment remains #140, not implicitly solved here.
- nginx serves immutable application assets. If large media needs acceleration,
  use an internal-only location after Laravel authorization, mounted read-only;
  no broad private-tree mount. Never expose Medite, Redis or MariaDB to host ports.
- Scheduler retains runtime, backup and any actual scheduled-job mounts; inventory
  scheduled writers before narrowing access. Runtime storage is shared where
  queue/web/scheduler coordination requires it; it is not duplicated per worker.
- Keep the local `lane`/`ingress` isolation and maintenance/refactor independence.
  On VM, retain the existing internal service network initially; delete only
  proven-unused networks. Network segmentation can be evaluated separately.
- Move database configuration away from `variance/.env` before removing that
  directory (production reference Compose uses it for MariaDB too). Never print,
  commit or regenerate credentials as part of this move.

## Ordered implementation and acceptance gates

Each step is a reviewable local change; this document grants no VM execution.

| Stage | Change | Evidence before proceeding |
| --- | --- | --- |
| A — contracts | Implement configurable path and public-URL providers over current roots; route tests; enumerate call-site migration and complete fixture metadata | Same reading/editing/publishing paths and bytes; no file move; existing negative access tests retained |
| B — complete Laravel journeys | Canonical public routes/aliases, catalogue to reader, chapter deep links, media/notices and editorial preview contract | End-to-end navigation, browser history and admin isolation; Word/native accessibility acceptance; all required asset origins accounted for |
| C — private storage | Move ID-based editorial paths and Medite workspaces in a disposable dataset; adapt all producers, consumers, cleanup/cancel/export and health/backup paths | Import → XML edit/save/reopen → pagination → Medite → edit comparison → facsimiles/manifests → preview → export; restricted-user negatives and retry/cancel/failure cases |
| D — publication generations | Implement release/pointer schema, checksum copy and activation, shared media references, unpublish and republish | Missing component/image, copy interruption, DB failure, concurrent request, stale URL/cache, shared-image retention and previous-generation rollback tests |
| E — isolated legacy removal | Start a disposable candidate without either legacy service or legacy source mount; deny fallback; replace CI/build/probe/tooling dependencies | Fresh process/cache runs of public AND editorial journeys; network/backend evidence; no surviving PHP/static fallback dependency; source scan findings explicitly disposed |
| F — corpus rehearsal | Dry-run against a separately restored representative/full authorized dataset, then rehearse copy and rollback | Per-file inventory, conflicts/missing bundles, hashes/counts/ownership, complete comparison eligibility, backup restore, disk/duration estimates and performance measurements |
| G — staged release | Prepare exact images/config and current deployment inventory; rehearse on staging before production | Agreed window, fresh coherent recovery, writer drain/freeze, observed postflight, native/editor acceptance and tested rollback boundary |

Stages can contain smaller commits, but do not remove services before C/D prove
publication and E proves independence. First useful implementation: stage A,
starting with a storage-path provider and tests that keep the current backend.
No further visual redesign is a prerequisite.

Existing tests under `laravel/tests/Feature/Workflow`, reader local browser tools
and public-denial probes should be reused. Run destructive test fixtures only in
disposable copies, never the retained demo database/files. The five copied public
comparisons validate reading; they do not substitute for a writable synthetic
editorial chain or whole-corpus compatibility. Cover empty/large comparisons,
all four transformation types, manifest ordering and corpus-specific corrections.

## Migration and recovery procedure contract

Before copying, enumerate all physical sources by mount identity and checksums.
Map SQL IDs/slugs, facsimile manifests, imported work/PDF ID maps and each fallback.
Classify same-file aliases, identical copies, differing copies, unreferenced files
and missing required files. A conflict is not resolved by timestamp or by choosing
the mirror; keep both and require a documented decision. Inventory disk/inodes,
NAS snapshot capability, permissions and copy/checksum duration.

Seed a new destination without altering the old layout. Use an idempotent manifest
of source hash, destination, completion and verification; interrupted runs must
resume without overwriting a later editorial revision. Final cutover must freeze
all relevant writers: admin submissions, Laravel queues, scheduler writers,
Medite/Celery and imports/CLI tools. Record in-flight task disposition; do not
replay jobs with stale absolute paths or lose queued work. Recheck the final delta,
then capture coherent SQL, private data, published data and exact configuration.
VM snapshots alone do not protect external NAS data.

The old and new runtimes must not concurrently edit the same corpus. During the
initial acceptance window keep writes frozen or explicitly record all new writes.
Rollback to old images is straightforward only while database/storage remain
compatible and no new-format writes need recovery. Once new editorial writes are
allowed, rollback requires a tested reverse projection/journal or a controlled
restore/replay plan with an agreed data-loss boundary; **a branch switch is not a
rollback plan**. Keep old assets and recovery sets until that boundary expires.

The independent production-maintenance branch remains releasable from its own
images/overlays and current production data. Port compatible hotfixes forward
with review. Removing PHP from the refactor does not authorize retiring the
standalone legacy rollback stack or deleting the maintenance worktree.

## Cross-operation coordination and unresolved evidence

- #136 already owns the physical private-storage redesign; reuse it, not a new
  duplicate storage backlog. #328 owns reader/canonical migration under #179.
- #134/#233 own durable task identity, authorization and resource lifecycle;
  shared task IDs/workspace ownership must agree. #135 owns Medite endpoint/root
  hardening. Do not broaden mounts while claiming those items are solved.
- #129/#130 own manual/editorial end-to-end coverage; #182/#256 own unresolved
  pagination/chapter product details. Do not invent new chapter-label semantics.
- Before switching dev routes, establish whether the product needs external
  reviewer access. Default proposal is authenticated editorial preview; any
  share-link mechanism is a separately specified access feature.
- Final corpus compatibility, deployment filesystem/overlay truth, mail delivery,
  native Word/Safari acceptance, publication schema and rollback rehearsal remain
  unproven. Source review establishes the design constraints, not readiness.

No current VM runbook/wiki publication is changed by this proposal. Implementation
and deployment stages must update their respective procedures and backup mappings;
existing deferred wiki copy-backs remain separate obligations.
