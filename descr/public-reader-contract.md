# Public comparison reader contract

Technical design under public-interface initiative #179; reader implementation is
recorded in operation #328 and entry pages in #327. Operations owns task state and dates.
This specifies a staged local replacement of the integrated legacy reader.

## Existing compatibility boundary

The legacy Apache rewrite accepts
`/{author}/{work}/comparaison/{comparison}` with an optional numeric chapter
suffix. Author/work/comparison segments currently match ASCII letters, digits,
underscore and hyphen. It forwards to `display.php`, whose source/target text and
four variation inventories come from the published mirror. Existing chapter links
also navigate using source/target page and tome values; they are not simply text
page offsets. Existing deep links, anchors and query behavior need characterization
before canonical routing changes.

The refactor's default nginx location still proxies to the integrated legacy
service. `/admin` remains the authenticated editorial application. The standalone
production rollback stack is outside this worktree and this migration.

## First implementation boundary

The first reader slice is a read-only published-comparison resolver and its tests.
It does not redirect catalogue links, publish new data, render unchecked XHTML,
regenerate artifacts, or alter runtime networks/mounts. Its contract is the input
tuple `(author folder, work folder, comparison folder)` and an explicit published
root, returning a uniquely resolved published comparison or not-found.

`PublicComparisonResolver::resolve()` implements this boundary. Its
`ResolvedPublicComparison` result contains author/work/comparison and source/target
metadata, the canonical legacy URL, an optional notice URL, and private checked
component paths available to trusted internal consumers through `componentPath()`.
The resolver performs one SELECT and no corpus reads, database writes, cache writes
or queue dispatches. Internal filesystem paths must never enter public responses.
Pass a freshly resolved result from the current request to
`PublicComparisonContentLoader`; do not cache it across requests or bypass scope
resolution with a caller-supplied DTO.

A text-only view preview now uses the explicitly separate local route
`/reader-preview/{author}/{work}/comparaison/{comparison}`. Its controller requires
local/testing, an empty forwarded prefix and an exact unencoded raw path. It is
unavailable through `/admin` and preserves the resolver's private-path protections.
Only GET/HEAD are supported. This route excludes session/cookie and request-forgery
middleware; authenticated editorial routes retain their existing middleware.
Canonical comparison URLs continue to use the legacy reader until their full
journey is qualified. No public catch-all redirect or silent fallback from an
invalid preview request to a private/editorial dataset is permitted.

## Identity and publication

Resolve author → work → comparison and source/target versions through database
relationships. Both versions must belong to that work. A folder string is an
opaque identifier: never infer source/target version identities by splitting it
on `-`. The existing reader does so, which is ambiguous for hyphenated version
folders. Reject ambiguous duplicate identity tuples rather than choosing an
arbitrary record. Labels and comparison order follow the catalogue contract.

Published access requires the declared public scope and complete published files.
Catalogue and resolver share `PublicCatalogueStorage::allowsPublicScope()`:
only exact `prod` or null is eligible. Null remains a compatibility allowance;
it does not prove that a record was imported. Explicit `dev`, empty, unknown and
case-variant scope values are excluded, including a stale complete public mirror.
All six components must be readable. Inventory real publication scopes before any
deployment; this local policy does not rewrite existing values. `/dev` public
validation policy belongs to #106 and is not changed by this public-reader phase.

The authenticated `VersionReaderService` is not a public comparison resolver: it
builds per-version editorial datasets, reads source options and maintains caches.
Its authenticated API and rebuild endpoints remain protected. Reuse individual
pure helpers only after checking their publication and mutation boundaries.

## Files and rendering

Initially read the same configured published mirror as `PublicCatalogueStorage`.
Require an absolute configured root; missing, relative, invalid or non-directory
roots fail closed. Validate each decoded path segment, resolve real paths within
that root, and reject traversal, separators, NULs and escaping symlinks. Identity
segments use the existing rewrite alphabet and are never decoded twice. SQL
candidate matching is followed by exact case-sensitive folder comparison; multiple
candidates fail closed before scope or target checks could hide a conflict.
Each component must be a readable regular file. The resolver establishes availability
at resolution time, not an immutable snapshot: a future content loader must recheck
and handle replacement/disappearance at read time, including publication consistency.
Reading means bytes, never PHP `include`/`require` of corpus files.
Failure during reading must not result in a partially rendered comparison.
The loader caps each component at 4 MiB and the whole comparison at 16 MiB.
It requires UTF-8 without lossy conversion and nonblank source/target text; empty
variation inventories are valid. These local preview limits exceed the selected
five-comparison public sample (largest component 1,861,758 bytes; largest bundle
3,846,236 bytes); they are not a qualification of the entire corpus. Oversized
content is rejected, never truncated.

All six paths are revalidated against the resolved paths. File identity, mode,
size and timestamps are compared before/after reading held descriptors; a second
bounded read and checksum comparison detects in-place changes as well. Handles
close on every exit. Only a complete validated result is returned. This detects
the tested concurrent-change cases, not an atomic publication generation: the
current publisher replaces files individually. A pre-existing mixed generation
or adversarial filesystem races require a future publisher/manifest protocol;
do not claim those are solved by stat/checksum checks.

| Published component | Meaning |
| --- | --- |
| `source.xhtml`, `target.xhtml` | Compared source/target text with generated markers |
| `s.xhtml` | Suppression inventory (not the source text) |
| `i.xhtml` | Insertion inventory |
| `r.xhtml` | Replacement inventory |
| `d.xhtml` | Displacement inventory |

Keep text, generated IDs, cross-pane references and page-marker semantics intact.
The reader-only `PublicComparisonMarkup` policy validates a narrow fragment language
and preserves accepted bytes exactly. It is not a general HTML sanitizer or a
change to publication cleanup under #105. PHP's HTML4 DOM normalization changed
italic nesting in two sampled Flaubert components, so it is not used here.

| Fragment feature | Reader preview rule |
| --- | --- |
| Elements | `a`, `span`, `br`, `em`, `i`, `b`, `strong`, `sup`, `sub`, `li`, self-closing `pb`, `img` |
| Identity/style | Bounded marker IDs and the existing sync/variation/page-marker class vocabulary |
| Links | Local marker fragments only, including the legacy comma-separated pair convention |
| Cross-pane metadata | `corresp`, `data-tags` (`o`/`p`) and inert page labels/facsimile basenames |
| Images | Only `/img/settings/page_left.svg` and `/img/settings/page_right.svg`; no arbitrary inline/remote resources |
| Syntax | Quoted attributes and full tag consumption; balanced counts for nonvoid elements, bounded open-tag balance and token count |
| Duplicate attributes | Rejected except legacy duplicate `class` attributes; every class value must qualify and original browser semantics are preserved |

Scripts, event handlers, CSS, document wrappers, comments/declarations, foreign
namespaces and unqualified syntax/attributes/resources are rejected explicitly.
An error anywhere rejects the whole comparison. Raw originals are never rewritten.
Validated fragments are available only through `PublicComparisonContent`'s explicit
accessor, with raw-byte hashes and sizes; they are not automatically rendered or
included in its JSON representation. The local preview embeds only the validated
source/target fragments; it does not expose individual component paths or a file API.

Views must place fragments in neutral reader containers, outside application
links/forms and in the appropriate text/list context. Keep DOM queries scoped to
their pane and escape identifiers used in selectors; metadata stays text, never
HTML or a fetch URL. Qualify this integration, response headers and navigation
with the actual preview before treating this policy as reader acceptance. Missing
page-icon resources, facsimiles or text encoding cannot be hidden by silent repair.
The observed invalid UTF-8 in the sampled Cousine Bette target remains unchanged
and blocks that comparison's preview content; the existing reader is unaffected.

The implemented view uses two neutral text containers and escapes all catalogue
metadata. Complete content is rendered together, or neither pane is rendered.
Missing/unpublished identities or incomplete file sets return 404; controlled
content incompatibility returns a usable 422 page. A file disappearing/changing
during loading returns 503 with Retry-After 5. The failure page offers catalogue
and canonical reader links, without a raw reason, file path or partial text.
Success and controlled content-error pages use no-store, no session cookies,
nosniff, frame denial and a restrictive same-origin script/style/image/font CSP
with network connections, objects, base URLs and forms disabled. Framework 404
pages remain framework responses, not this reader view/header contract.

The two original page-marker SVGs are served directly by nginx at their existing
URLs, with identical bytes and tracked provenance. A local dotfile deny rule
prevents hidden files reaching legacy/static fallbacks, except `.well-known`.
This is a local refactor configuration change, not a deployed security fix.

Facsimile metadata is optional for text availability. Resolve source/target folders
from their version records, then comparison-specific manifest names using the
existing author/work/comparison convention. Validate manifest structure and paths
within the published media boundary; never trust arbitrary remote URLs or expose
editorial source trees. Missing/empty images need a usable text-only presentation.
The six XHTML components remain required for comparison publication.

## Navigation and presentation

The supplied design defines a compact catalogue/tool column, two text panes,
facsimile panes and controls for chapters, settings and variation types. A staged
preview may implement text panes first, but must not present inactive facsimile or
variation controls as working features. Preserve catalogue return navigation,
labels/numbering, comparison switching, notices, marker alignment and chapter/tome
navigation as separately verified contracts. New tutorial instructions follow the
actual implemented reader; current instructions remain valid for the legacy reader.

The current preview adopts the supplied brown reader colour, Citadel fonts and
compact sidebar/two-pane layout. It provides pane jump links and scoped fragment
correspondence: source/target IDs are indexed only inside the reader panes, with
legacy `corresp` and comma-separated fragment links handled without constructing
selectors from content. Resolved links highlight, scroll and focus their targets;
missing targets are marked unavailable. This is not continuous scroll alignment
or the complete variation/chapter/facsimile interface. Desktop panes scroll
independently; narrow screens use normal document flow and stacked text below
650px. Basic texts and catalogue/legacy links remain available without JavaScript.

Acceptance includes keyboard, narrow-screen and no-JavaScript basic text access,
representative large/long-label works, native reader/media navigation and bounded
external-dependency checks. Source/target orientation must be tested using asymmetric
content; two HTTP 200 responses or matching placeholder text are insufficient.

## Storage and network transition

The initial resolver and view use existing read-only published mounts. Do not move
uploads, facsimiles, notices, private TEI/lignes/sidecars or queues while establishing
reader behavior. The future published-storage adapter can change root independently
of route identity. Any cutover needs explicit writer/reader ownership, publication
copy semantics, permissions, URL mapping and a compatible recovery point.

Removing the legacy container/network requires evidence that all public routes,
images/PDFs, chapter/navigation helpers and remaining information pages no longer
use it. Contact's Partners link and the preserved PHP reference pages still do.
The maintenance branch and its deployment overlays remain independently releasable;
reader work never becomes an implicit production hotfix dependency.

## Verification and recovery criteria

Resolver checks cover same-folder names under different authors, cross-work version
pairs, duplicate tuples, hyphenated identifiers, legacy null scope, explicit drafts,
incomplete/unreadable components and escaping paths/symlinks. Assert no database,
file, cache or queue mutation. Retain meaningful negative cases alongside valid
real-shaped published fixtures.

Preview route checks cover `/admin` isolation, forged forwarded prefixes, production
environment rejection, encoded separators, missing identities and unchanged legacy
canonical URLs. Runtime browser checks must follow a real comparison link and
inspect visible source/target content and representative navigation.

Preview source rollback removes its routes/views and validates/reloads only the
local proxy. The accompanying demo preparation changes six synthetic published
XHTML files, with exact checked recovery bytes and a scoped restore command in
[parallel development](parallel-development.md#local-reader-text-preview).
No database or real media restore is involved. Storage/network migration has a
separate recovery boundary and cannot reuse this limited preview recovery claim.
