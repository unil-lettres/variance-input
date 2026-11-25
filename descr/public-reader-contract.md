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

A subsequent view preview uses an explicitly separate local route:
`/reader-preview/{author}/{work}/comparaison/{comparison}`. This proposed namespace
is not installed by this document. It must reuse local/testing and public-prefix
guards, be unavailable through `/admin`, and retain all private-path protections.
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
File size/encoding limits must be selected from representative published artifacts
and tested; do not silently truncate scholarly text.

| Published component | Meaning |
| --- | --- |
| `source.xhtml`, `target.xhtml` | Compared source/target text with generated markers |
| `s.xhtml` | Suppression inventory (not the source text) |
| `i.xhtml` | Insertion inventory |
| `r.xhtml` | Replacement inventory |
| `d.xhtml` | Displacement inventory |

Keep text, generated IDs, cross-pane references and page-marker semantics intact.
Before rendering, inventory the emitted markup and define a compatible presentation
policy with #105: preserve supported scholarly markup and marker attributes while
excluding executable code/attributes and unsafe resource URLs. Unsupported content
must be explicit; original artifacts stay untouched. A data resolver alone does
not establish safe browser rendering or reader acceptance.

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

Source-only preview rollback removes its routes/views and validates/reloads only
the local proxy. It never restores a database or media. Storage/network migration
has a separate recovery boundary and cannot reuse this source-only claim.
