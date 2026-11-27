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
Single-comparison resolution performs one SELECT and no corpus reads, database writes, cache writes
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
source/target fragments; it does not expose individual XHTML component paths.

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

### Published facsimile access

`PublicReaderMedia` resolves each version folder from the already resolved source/
target record, not by splitting the comparison folder. It reads the publisher's
lowercased `images_{role}_{author--work--comparison}.json` in that version's published
directory. A manifest is a JSON list capped at 1 MiB and 5,000 entries. Its `big`
path (or `small` when `big` is absent) must be exactly `/uploads/{author}/{work}/
{resolved version}/{filename}`, with a bounded plain JPEG/PNG filename. Remote,
encoded, nested, cross-version and unsupported paths reject the entire role.
Unused thumbnail/other fields are not fetched or emitted. Ordering and missing
image slots are retained: filtering a missing page must never renumber later pages.
Missing/empty/invalid media does not invalidate otherwise readable text.

Images use GET/HEAD `/reader-preview/{author}/{work}/comparaison/{comparison}/
facsimiles/{source|target}/{one-based ordinal}`. Each request repeats local/testing,
raw-URI/prefix, fresh publication and manifest-membership checks. No general file
path, editorial dataset or remote fetch parameter is accepted. `PublicReaderFile`
reads exact regular files beneath the configured published root, rejects symlinks
including aliases within that root, checks descriptor/path identity and performs a
second bounded read. It returns bytes, never includes PHP or streams a later reopen.
Files are capped at 24 MiB; image headers and MIME must agree on JPEG/PNG, with at
most 100 million pixels. These preview limits are not a full-corpus qualification.
Images are served from the validated bytes with fixed MIME, no-store, nosniff and
a restrictive sandbox CSP. Missing/invalid/out-of-range requests return 404.
Per-request checks do not provide an atomic publication-generation guarantee.

The browser displays one image per role with previous/next, numeric selection and
a separate full-image link. Numeric `data-image-name` on existing page markers
selects that one-based manifest slot, preserving the legacy convention (including
leading zeroes). Out-of-range markers are not silently clamped. Image load failure
is explicit and preserves both texts; a later valid selection restores the image.
Raw TEI `pb` facsimile basenames are not mapped to images by this slice.

### Chapter ownership and navigation

The historical `chapters` table has a folder key and no comparison foreign key.
`PublicReaderChapters` first requires that the resolved comparison alone owns that
folder across all comparisons, including drafts and other works. Ambiguity withholds
the chapter list; it must not borrow another work's chapters. No schema or data
repair is performed. A later ownership migration needs a separately qualified
mapping and recovery boundary.

The bounded chapter read accepts at most 2,000 rows, both NULL/0 roots and a complete
acyclic parent tree of depth at most 20, preserving ID order within each level.
Orphans/cycles/invalid rows withhold the whole list. Source and target labels are
escaped separately and blank labels remain blank. Navigation matches each exact
visible `.page-number` label, then its zero-based `id_tome_source/target` occurrence,
as the existing public reader does. It scrolls both available destinations and
selects their facsimiles. A missing destination is reported; it never silently
chooses the first occurrence. No-JavaScript users retain the texts, first images
and full-image links, with the navigation limitation stated explicitly.

The legacy Apache rewrite accepts an optional numeric chapter suffix, but the
reviewed `display.php` does not consume that request parameter; its chapter UI
uses `goToPageNumber` instead. This preview does not introduce canonical chapter
URLs or guess a suffix-to-row mapping. Those deep links require separate evidence.

## Navigation and presentation

### Switching comparisons within a work

`PublicComparisonResolver::forWork()` supplies the preview's native comparison
links. It shares row validation with direct resolution: exact author/work ownership,
one unambiguous route identity, public scope and all six contained readable files.
It adds one SELECT, with no XHTML body reads or writes. The SQL window count groups
comparison folders under the database's own collation, across all matching route-
prefix candidates, before scope/relationship filtering or LIMIT. A conflicting
draft or same-folder work therefore cannot make a route appear unique. Only the
current resolved work/author IDs can contribute a destination.

Ordering follows null-last `COALESCE(sort_order, number)`, then comparison ID.
`PublicComparisonLabels` shares the catalogue's decimal numbering, legacy prefix
spelling and modern automatic-prefix suppression; missing modern numbers use the
eligible list position. Labels are escaped, and only generated `/reader-preview/`
URLs enter the selector. More than 500 identity candidates withholds the whole
selector with an explicit message rather than presenting a truncated list. This
includes invalid/draft candidates; the published catalogue sample's maximum of
32 is not evidence about all unpublished rows or full-corpus capacity.

When more than one eligible choice exists, a **Comparaisons** disclosure shows
source → target labels and marks the current page. Ordinary links perform full
navigation and work without JavaScript. The destination repeats all request,
identity, publication and content checks; a choice revoked after display returns
404. Candidate text markup is qualified only on opening, so a published but
incompatible comparison can still return its explicit 422/503 page. That page
keeps the selector available for another published comparison. This is not an
atomic publication snapshot or a guarantee that every listed comparison renders.

Switching starts the destination's own text/media/chapter view. Reading position
and filter selection are not carried into unrelated comparison markers. Canonical
catalogue/legacy links and `/admin` behavior remain unchanged. This slice changes
neither routes nor proxy/storage/network configuration.

### Reader layout

The November20 charter and Figma reader frame `27:1807` were reviewed again on
November25. The preview uses the supplied Chapitrage, Reglages and four variation
SVGs, with original bytes/hashes in the design asset provenance. They are decorative
CSS masks following the control colour in either contrast mode; native disclosure
labels and keyboard behavior remain available independently of the artwork. The
reader menu includes the same `/admin/` entry as the supplied frame and entry pages.

On November 26 Julien relayed Maxime's preference for six zones: navigation/tools,
source facsimile and target facsimile above transformation selectors, source text
and target text. The four transformation selectors stay visible while a list drawer
covers only the upper-left zone. This confirmed interaction is implemented below.
The catalogue-to-tool routing transition remains separate. The preview retains
accessible labels and native controls. The dark palette and small-screen stacking are local
adaptations, not approved mobile/dark design frames. Catalogue work descriptions
remain available in a side panel or inline even where the sketch omits that content.

The supplied design defines a compact catalogue/tool column, two text panes,
facsimile panes and controls for chapters, settings and variation types. A staged
preview may implement text panes first, but must not present inactive facsimile or
variation controls as working features. Preserve catalogue return navigation,
labels/numbering, comparison switching, notices, marker alignment and chapter/tome
navigation as separately verified contracts. New tutorial instructions follow the
actual implemented reader; current instructions remain valid for the legacy reader.

The current preview adopts the supplied brown interface colour, Citadel fonts and
compact sidebar/two-pane layout. It provides pane jump links and scoped fragment
correspondence: source/target IDs are indexed only inside the reader panes, with
legacy `corresp` and comma-separated fragment links handled without constructing
selectors from content. Direct paired links highlight both the origin and its
counterpart, scroll and focus the destination;
missing targets are marked unavailable. This is not continuous scroll alignment
or the complete settings interface. Desktop panes scroll
independently; narrow screens use normal document flow and stacked text below
650px. Basic texts and catalogue/legacy links remain available without JavaScript.

Acceptance includes keyboard, narrow-screen and no-JavaScript basic text access,
representative large/long-label works, native reader/media navigation and bounded
external-dependency checks. Source/target orientation must be tested using asymmetric
content; two HTTP 200 responses or matching placeholder text are insufficient.

### Direct text correspondence and one-sided context

Existing fragment/corresp references remain authoritative. A missing/self-link can
gain a counterpart from an explicit replacement/displacement inventory pair only
when both markers exist in opposite panes, the pair is unique in both directions
and an existing reverse link does not contradict it. The relationship remains in
memory: published hrefs, IDs and text bytes are unchanged. Corresp-only spans and
derived links support keyboard activation. Competing pairs, unknown destinations
and self-linked common passages without evidence remain unavailable; common text
is never paired merely by ordinal position.

Each raw component has unique IDs under the markup validator, but browser HTML5
formatting repair can split one anchor into multiple DOM elements. Flaubert's
`ac_01695`/`bc_01695` demonstrate this. Fragments count as one logical marker only
when they remain in the same pane and have identical original tags/attributes.
All fragments are highlighted; the first is the navigation/focus destination.
An ID shared across panes or with conflicting attributes remains ambiguous.

Source suppressions and target insertions without a declared counterpart are
intrinsically one-sided. Selecting them directly or through their inventory
highlights that passage. When available, the other pane scrolls to a neighbouring
common passage with a unique reciprocal common-text reference: prefer the preceding
common passage, otherwise the following one. A dashed outline and explicit status
distinguish this contextual position from an exact counterpart. Keyboard Enter/
Space are supported. Without qualified context, the other pane stays unchanged
and the limitation is stated.

This is a bounded alternative to legacy ghost-marker positioning. It does not
insert synthetic anchors, pair common segments by order, use a previous arbitrary
ghost, or fall back to the end of the opposite text. Missing replacement/displacement
markers retain their existing unavailable/partial behavior and never use this
context fallback. Exact legacy scroll-position parity and complete corpus/editorial
acceptance are not implied.

### Text size and line spacing

The **Réglages** disclosure applies three text-size and three line-spacing choices
to both text panes. Standard retains the designed 20px desktop/19px narrow-screen
size and 1.45 line-height. Small/large size factors are 0.8/1.2; compact/airy spacing
is 1.2/2, following the legacy control semantics. These are presentation-only data
attributes and fixed CSS rules; no corpus mutation, inline CSS, cookies, storage
writes or server call. A newly opened comparison starts with standard settings.
Native radio groups support keyboard operation. Without JavaScript they are
disabled and their limitation is stated; standard text remains readable.

### Typeface, contrast and embedded facsimile zoom

**Réglages** also offers Citadel/system sans-serif and light/dark radio groups.
The supplied Citadel and light brown-on-white design remain the defaults. Typeface
changes affect the text panes; contrast changes the reader surface, controls,
inventories and text together. Selected/muted passages and page icons retain
distinct readable states in both modes. The optional dark palette is a local
implementation of the legacy contrast choice, not final designer acceptance.
System sans-serif adds no font download. These choices share the size/spacing
keyboard, no-JavaScript and per-navigation reset behavior, with no persistence.

Each facsimile has its own **Zoom ×2** toggle, which doubles the fitted image canvas
inside a bounded scroll region. Pointer double-click also toggles zoom. Arrow keys
work when the region has focus; native scrolling and mouse dragging pan the image.
Arrow-key panning is handled explicitly while enlarged because the WebKit test
browser did not scroll this focused region natively. Unmodified arrow keys move
40px; keys outside that region, modified keys and fitted images retain browser behavior.
Touch retains native scrolling/browser pinch behavior. No gesture library, inline
style, new file endpoint or enlarged access scope is introduced. The original-image link was removed with Options on November 27. Images are never colour-inverted;
only the small page-marker icons adapt to dark mode.

Changing the selected image resets fit and scrolling, disables zoom while loading,
then reenables it after successful decoding. Failure hides that image and disables
zoom while preserving both texts; returning to a valid image recovers the control.
Zoom state never crosses panes or comparison navigation. Native pinch/touch-device,
Safari, assistive-technology and final graphic-design acceptance remain distinct
from the automated Firefox and desktop/phone-viewport checks.

### Facsimile panel layout

Each available facsimile has an independent close control; text page markers
reopen it. **Zoom ×2** magnifies the image within its viewing area. The default
desktop image area fills its upper zone and panes share an aligned image/text
boundary. On November 27 the Options menu, direct image-number field, original-image
link and separate panel-expansion control were removed at Julien’s request. Hiding an image releases space to its own text. Narrow/short
screens use document flow and bounded image heights. Zoom instructions overlay
the desktop image (and reserve space in narrow layouts), so revealing them does
not change fitted image dimensions. See the current screen-space contract below.

Hiding removes the entire image zone, including its close control, with no
reopening banner or reserved strip. Text page markers reopen the image. The selected image and zoom remain in memory;
reopening restores image scroll offsets within the current region's bounds.
Hiding retains the text's scroll offset where its new scroll range
allows it. Focus on the close button or inside the disappearing panel moves to
its text region without scrolling. A pane without usable page markers keeps its
image visible and has no close control, avoiding a one-way action. Neither text
is removed or rewritten, and the opposite panel is independent.

Following a valid text page marker or chapter reopens its image panel before
selecting the corresponding image. This preserves the existing promise to display
that facsimile, without moving focus from the text/chapter navigation destination.
Changing images still resets zoom as described above. A new comparison starts
with visible, standard-size panels. No persistence, server request or media reload
is added by hide/show itself. Without JavaScript both first images remain
visible and the JavaScript-only panel controls stay hidden.

### Variation inventories and emphasis

The four inventories (`s`, `i`, `d`, `r`) use a 2×2 selector grid matching the
mockup: Suppressions / Insertions, then Déplacements / Remplacements. With
JavaScript, selecting one opens its list in a nonmodal drawer sliding from the
left over the upper-left navigation area. The selector grid and the compact
Chapitrage/Réglages row beneath it stay outside the drawer and mark the active tool.
Switching types replaces the visible list and starts it at the top; selecting an entry follows its existing
text correspondence and keeps the drawer open. Empty lists state that explicitly.

The drawer has its own supplied close icon. Its title receives focus on opening;
the covered menu base is inert, so its links cannot receive keyboard or
assistive-technology interaction. Closing or pressing unmodified Escape restores
the active selector and re-enables the base. The texts and facsimiles remain
accessible: this is not a modal dialog or focus trap. Reduced motion disables the
slide animation. A bounded scrolling panel never covers the six controls or
changes the text/facsimile geometry. The mobile adaptation keeps the drawer inside
the sidebar's upper area, with selectors immediately below it.

Each inventory uses a native ordered list, numbered from 1 independently in its
original publication order, including blank/unavailable entries. Numbers sit in
a reserved left gutter and do not replace corpus IDs or enter copied text.
The original inventory DOM nodes are moved once, not cloned or fetched again;
corpus text, IDs and navigation remain unchanged. Without JavaScript the native
disclosures still expose the lists; the drawer and enhanced selector grid remain
hidden. Orthographe/Ponctuation filters now live in Réglages.

Lists retain entry counts and explicit empty states. They use the same validated six-file
result as the text panes, without normalization or a second publication read. An
unsafe inventory withholds the entire comparison. No inventory appears alongside
a rejected text. Basic lists remain readable without JavaScript; simultaneous
navigation and emphasis controls explicitly require it.

Navigation indexes IDs only inside source/target panes, never the surrounding page
or inventories. Explicit comma-separated fragment pairs take precedence. Older
replacement/displacement inventory anchors with `sync-twice`, an exact
`l[ab][rd]_<digits>` ID and its matching single `a`/`b` href resolve both members
of that same pair. Plain href and separate `corresp` remain supported. Missing
members produce a partial-correspondence message; wholly missing destinations are
marked unavailable. No neighbouring passage or ghost anchor is fabricated.
Blank inventory links get an accessible label and a CSS label without changing
their corpus text. Keyboard navigation highlights, scrolls and focuses real targets.

Orthographe/Ponctuation controls appear only for categories present in `data-tags`.
Unchecking a category softens its highlight in texts and inventories; it never
hides text, removes entries, changes counts or breaks marker navigation. Mixed
`o, p` variants remain highlighted while either category is enabled. Direct pairing,
one-sided context positioning and remaining presentation limits are specified above.

The November 25 public replay uses five previously captured XHTML bundles and
fresh public HTML, manifests and a bounded image sample. Four bundles qualify;
the Cousine Bette target's invalid UTF-8 still rejects the fifth without repair.
Reconstructed SQLite relationships/chapter rows exercise the actual controllers
but are not production database ownership evidence. Only captured image ordinals
are tested; full manifest counts do not establish that every image exists. Legacy
manifests pointing into `/admin/storage/uploads` are rejected, leaving Tzara's
source text readable without that facsimile. Across 3,938 inventory entries, ten
pairs lack one expected text marker and one has neither; these are reported without
repair. Flaubert's 22 public chapter rows match both exact page occurrences. This
does not qualify the whole corpus, final graphics, Safari or a storage/network cutover.

### Supplied control artwork

The original Navigation-02 SVG decorates image/drawer close, Navigation-03 decorates
previous page (rotated 180° for next), and Navigation-04 decorates magnification
and reopening an image. The ten supplied Réglages SVGs decorate native size,
spacing, typeface and contrast radio choices. Original file hashes and archive
entries are recorded in the design provenance; masks inherit the current colour.
Native accessible names, button states, keyboard handling and tooltips remain.
Navigation-01 contains a fixed page number 2, so it is not used as a misleading
dynamic page counter. No separate expansion SVG was supplied; its former text
control was removed along with Options on November 27. Unavailable chapters retain a visibly disabled
Chapitrage control and an explanation, rather than a nonfunctional active button.

## Storage and network transition

The initial resolver and view use existing read-only published mounts. Do not move
uploads, facsimiles, notices, private TEI/lignes/sidecars or queues while establishing
reader behavior. The future published-storage adapter can change root independently
of route identity. Any cutover needs explicit writer/reader ownership, publication
copy semantics, permissions, URL mapping and a compatible recovery point.

Removing the legacy container/network requires evidence that all public routes,
images/PDFs, chapter/navigation helpers and remaining information pages no longer
use it. The preserved PHP reference pages and canonical/dev comparison routes still do.
Partenaires and Direction scientifique now use Laravel; their earlier legacy
page dependency has been removed. The complete proposed transition is specified
in [reader-storage-migration-design.md](reader-storage-migration-design.md).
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
The later additive navigation demo has its own scoped recovery: verify/delete its
one comparison and two chapter rows plus twelve exact new synthetic files, retaining
the private SQL capture. Restore that demo before reverting its helper/source.
Neither step restores a real database or corpus. Storage/network migration has a
separate recovery boundary and cannot reuse these limited preview recovery claims.


## Copying comparison text and discovering facsimiles

The local reader handles normal copy actions only for selections contained in the
comparison text panes (each selected range must stay inside one pane). It writes
both plain text and a small, separate HTML clipboard tree. Text, paragraph/line
breaks, italics, bold and superscript/subscript remain; page controls including
page numbers, images, navigation links, source attributes, focus outlines and the
reader surface are excluded. The original published DOM and files are untouched.
Mixed interface/text selections and editing fields retain the browser's normal
behaviour. Without JavaScript, copying retains the browser's normal formatting.

Transformation highlights retain the legacy semantic palette in both contrast
modes and rich copied text: deletion red `#cd6d69`, insertion green `#6ead6e`,
replacement blue `#6293b2`, movement ochre `#b2b162`. White text (`#ffffff`) matches
production on all four highlighted fills, including active selections and rich-text
copies. The four labelled transformation buttons carry matching
colour rules. Selected transformations retain their type colour with an added
outline; muted variants have no background unless selected. The copy handler reads
only the dedicated transformation colour properties, excluding page controls,
reader surface/background and context/focus outlines. HTML styles are constructed through CSS
properties to preserve the existing strict CSP; no clipboard read permission or
asynchronous clipboard API is needed. Word's paste policy can still discard
formatting: actual Word acceptance with Keep Source Formatting remains necessary.

Closing a facsimile leaves only a five-second animated finger pointing to the
first fully visible usable page marker after layout settles. There is no visible
instruction box or reopening banner; its short instruction remains available to
assistive technology. The hint stays outside the
copied text, does not take focus or intercept clicks, and disappears on reopening,
scrolling, resizing or Escape. Reduced motion keeps the hand still. No cue is
shown when no usable marker is visible. Valid markers elsewhere in the text
remain available for reopening after scrolling.
The hand is a Unicode UI glyph, not an additional designer-supplied asset.

The isolated browser check is `ops/local-lane/reader-usability-check.cjs`. Supply
`PLAYWRIGHT_MODULE`, `BROWSER_BIN`, `ENGINE` (`firefox` or `webkit`) and a private
`READER_CHECK_OUTPUT` directory. It uses the retained synthetic navigation fixture
on loopback 18182; browser-only test nodes are removed/reloaded and it writes no
application data. It verifies rich/plain clipboard contents, native Command-C,
partial ancestor formatting, light/dark equivalence, marker exclusion, original
DOM preservation, cue lifecycle, reduced motion, mobile fit and strict CSP.

## Error reporting preview

Each version heading in the information bar links to **Signaler une erreur** in
a separate tab, preserving the open comparison. The persistent i button reveals
the bar after it has hidden automatically. The link identifies source/target and, with JavaScript,
suggests the first visible page marker. The reader confirms or edits that reference
(and volume), describes the issue, supplies a reply email and may paste a passage.
No passage, description or email is placed in a URL. Without JavaScript the form
still submits, with the page entered manually.

GET/POST `/reader-preview/{author}/{work}/comparaison/{comparison}/signaler`
resolves the public comparison again on every request, including submission.
`ReaderReportSession` rejects non-local/testing, forwarded-prefix and encoded-path
aliases before starting its session. The middleware is prepended to the web group
through `AppServiceProvider::callAfterResolving`, which works both when the HTTP
kernel already exists (FPM) and when it is resolved later (test bootstrap). This
registration uses mounted application code; no local image, mount or proxy change
is required.

Only the report flow uses a separate HttpOnly, SameSite=Lax cookie, suffixed
`_reader_reports` and scoped to `/reader-preview/`. The original session name and
configuration are restored after handling. Editorial cookies remain scoped to
`/admin`; the base reader still excludes sessions/cookies and retains
`form-action 'none'`. The report retains normal request-forgery middleware and
uses a separate CSP allowing only same-origin form submissions and local styles,
fonts and images. The supported runtime is ordinary request-scoped FPM; no
long-lived Octane/concurrent application-container qualification is implied.

The form validates side, page (120 characters), description (10–5000), optional
passage (3000), email (254, valid address, no embedded line breaks), and an empty
honeypot; requests over 32 KiB are rejected. Blade escapes all returned values.
A random per-form token is session-bound to the comparison path, with at most ten
retained forms. Successful submission marks it used and redirects with 303;
repeated use does not prepare another message. Session blocking serializes the
same session's POSTs. Validation errors return 422, rate limits 429 and capture
failure 503 with entered values retained in the response, never flashed to session.

A conservative five-attempt/hour limit uses a hash of the socket peer, ignoring
spoofed forwarding headers. All users behind the local relay share this limit;
production proxy trust/client identification and final quotas remain unqualified.
Session/CSRF/used-token and rate-limit metadata are local runtime writes, but no
reporter payload, publication, comparison or editorial record is stored/changed.

`ReaderErrorReport` prepares a plain-text message for the fixed recipient
`variance@unil.ch`, with the validated reporter address as Reply-To and server-resolved
author/work/comparison/version context. It includes canonical and preview paths,
not a user-provided host or private storage paths. `ReaderErrorReporter` deliberately
uses Laravel's in-memory array mailer, independent of `MAIL_MAILER`; it never uses
the default log transport or a network transport. The page prominently requests
fictitious data and says no email is sent; successful submission confirms only a
simulation. Report contents live only for the request, without report archival.
The mail text is plain text (not HTML); raw French punctuation is preserved.

A real delivery adapter, trusted public base URL, production activation, ingress
limits, privacy/retention wording and delivery/failure acceptance must be qualified
before enabling real reports. Mail transport acceptance and mailbox delivery are
distinct. No external message is authorized or sent by the local browser tests.
The future destination's handling/retention is not established by this preview.

`PublicReaderReportTest` covers server boundaries and captured message contents.
`ops/local-lane/reader-report-check.cjs` covers actual browser submission, editorial
cookie preservation, request-forgery rejection, validation redisplay, responsive
fit and no-JavaScript submission. Supply `PLAYWRIGHT_MODULE`, `BROWSER_BIN`,
`ENGINE` and a private `READER_REPORT_CHECK_OUTPUT` directory. Its fixed synthetic
fixture is on 18182. Successful test submissions consume the shared local five/hour
quota; do not clear unrelated cache entries or change the quota to hide a failure.

## Catalogue and tutorial inside the reader

On November 27 the local reader gained Catalogue and Tutoriel panels in the same
upper-left drawer as transformations, chapters and settings. Ordinary activation
of either menu link opens its panel. Unmodified Enter works; modified clicks and
no-JavaScript navigation retain the full-page href. Variance, À propos, Partenaires, Direction scientifique, Contact and
Admin remain normal page links. Small Catalogue/Tutoriel buttons inside the drawer
allow returning after trying a tool without losing the tutorial section.

The compact catalogue is rendered as escaped metadata in the initial response,
using all PublicCatalogue groups rather than only its first 40-work page. The
existing public-scope/mirror eligibility and ordering remain shared with the full
catalogue. PublicReaderCatalogue additionally resolves each candidate work and
uses PublicComparisonResolver::forWork for its qualified preview destinations.
Unresolved work identities, unavailable sibling sets and empty works are omitted.
Internal paths, descriptions and raw editorial HTML are not included. The current
comparison is marked by its exact preview href. There is no new route, iframe,
fetch request, publication write, session persistence or CSP relaxation.

Client-side search combines author, work and version labels, ignores case/accents,
and announces counts or an empty state. Matching groups expand; clearing the
query restores earlier disclosure states. Catalogue query/open groups and tutorial
sections/scroll position survive closing the drawer or using another tool during
this reading. Selecting a comparison navigates through its existing validated
reader route; the destination repeats publication/content checks and can return
its existing 404/422/503 state if it is no longer available or compatible. This is
not an atomic publication snapshot. No reading state is transferred between works.

The short tutorial describes the current reader’s transformations, page-marker
image reopening, zoom, clean copying, navigation, settings and reporting. It is
adapted to these controls; the existing longer full-page tutorial remains available.
Switching drawer panels leaves the current texts, scroll offsets, images, zoom and
settings unchanged. Close/Escape returns focus to the original menu/tool control.
The covered menu remains inert; report footer and six lower tools stay available.

The catalogue/reader PHP regressions run only in a disposable network-disabled
copy with in-memory SQLite: the retained demo is not a PHPUnit workspace.
`ops/local-lane/reader-navigation-panels-check.cjs` checks search, panel state,
existing-route navigation, keyboard/narrow layouts and full-page no-script fallback
with `READER_NAVIGATION_CHECK_OUTPUT` and the standard local browser variables.

## Chapter and display tool accessibility

As refined on November 27, Chapitrage/Réglages occupy a compact bottom row below
the four transformations, sharing their two column centres. Their supplied icons
are 26px, smaller than the 32–44px transformation icons; button targets remain at
least 44px. A comparison without chapters retains its disabled Chapitrage control.

With JavaScript, either tool opens in the same upper-left drawer as transformation
lists. Only one panel is visible at a time and all six controls remain outside it.
The heading receives focus; close or unmodified Escape returns focus to the active
bottom trigger and releases the covered menu. Settings persist across switches.
Original summaries/content are moved once, preserving IDs and control values.
Without JavaScript, native disclosures remain accessible below the inventories.
Choices retain visible selected/focus states and at least 44px label/button height.

Réinitialiser l’affichage restores the four display defaults and the default
variation-filter checks, announcing completion without changing corpus contents,
selected comparison, facsimile state or publication. The button is disabled without
JavaScript; native disclosures and the pre-existing no-JavaScript explanations
remain. This is a local accessibility adaptation, not final designer acceptance.

## Facsimile control placement and screen space

The designer artwork places previous at the image's top edge, next at its bottom,
close upper right and zoom lower left. In the three-column desktop view these
controls overlay the image viewport, retaining 44px targets. The viewport fills
the facsimile zone; the image uses contain sizing to preserve its aspect ratio
without cropping. On narrower layouts, navigation uses the original separate rows.

The Options menu and its auxiliary controls were removed on November 27. Arrows
and numbered text page markers provide page navigation; zoom remains available.
Close, previous and next use the supplied artwork at 22px within transparent
44px click targets. A light surface appears only on hover or keyboard focus, with
a visible focus outline; a subtle icon halo helps against facsimile backgrounds.
Close removes the image zone and shows the page-marker finger cue. Without
JavaScript, close remains hidden, metadata stays visible and first images readable.
The sidebar no longer contains the preview explanation or “Ouvrir le lecteur
complet” link. Removing that UI does not remove the independent legacy app track.

The desktop shell fills the available viewport width from the initial CSS render,
without waiting for deferred JavaScript. Column widths, gutters, borders, image
rows, fitted-image viewports and overlay controls use the final layout in initial
CSS. The desktop image/text boundary remains fixed while images download and the
reader initializes; no temporary smaller image layout is shown. The later timed
metadata dismissal intentionally moves the two reading panes up, as in legacy.
A zero minimum height keeps the initial sidebar inventories from stretching a short desktop grid.
The enhanced shell has no
maximum width, outside padding or page-level scrolling. One-pixel column separators
preserve the six zones. The sidebar is bounded to 280–560px (30vw); source and target share the
remaining width equally. The image row uses up to 70dvh, retaining at least
220px for text in the standard view. On shorter desktop windows, only the sidebar
upper area shrinks to reserve at least 300px for its six lower controls; facsimile
geometry remains unchanged. Individual text/image lists and drawer panels scroll.
The sidebar and drawer use warm grey `#f3f2ef`, distinguishing them from white
reading panes; dark mode uses `#302a2a` against the darker reading surface.

`ops/local-lane/reader-first-render-check.cjs` holds both facsimile requests and
the deferred reader script. It measures the initial reserved boxes, releases the
images, then releases the script and compares image sizes and desktop image/text
positions. It uses the installed public Cousine Bette demo, checks desktop/phone
sizes and a no-JavaScript fallback, and writes private receipts to
`READER_FIRST_RENDER_OUTPUT` with the usual Playwright/browser settings. This is
not a claim that every font or mobile sidebar content change is layout-shift-free.

A small `reader-no-script.css` stylesheet is loaded only through `<noscript>`.
It preserves native tool disclosures without JavaScript. The information banner
now stays in document flow in all modes, inside the reading area; without scripting
it remains visible. The comparison menu, ordered inventories, text and initial
images remain available in that mode.

The top information bar follows the legacy four-column layout: **Auteur**,
**Œuvre**, **Comparaisons**, **Notice**, with small labels and readable sans-serif
values. The current comparison combines its qualified number/prefix, source and
target labels. A native disclosure menu lists the existing checked reader links;
no URL is constructed from user selection and no route changes. The current item
is marked, and a single available comparison stays a plain value. The book icon
opens the existing checked notice link; unavailable notices have a labelled inert
icon. Reporting links occupy a footer at the bottom of the upper-left sidebar, just
above the transformation divider. The footer remains visible outside the menu
and drawer, preserving source/target selection and visible-page prefill. Hidden version labels preserve
text-region accessible names. On narrow screens fields wrap without truncating
names or introducing horizontal scrolling.

As refined on November 27, the bar occupies normal document flow above only the
source/target columns. It pushes both facsimiles and texts down while leaving
the sidebar at full height. Hiding it releases its space and moves both panes
back up. On short desktop windows the image row can shrink to preserve at least
160px of text while metadata is visible; after dismissal the standard 220px
minimum is restored.
The banner scrolls internally if its comparison menu needs more room.

The bar is present in the initial HTML/CSS and hides after five seconds; hover,
keyboard focus or an open comparison menu pauses automatic hiding. The persistent
i button sits at the top-right of the sidebar in both banner states, leaving
Variance at the top-left. It remains outside the inert menu while a drawer is
open; drawer headings/close controls reserve space for it. The button reopens the
metadata, and explicit reopening remains visible until closed or
keyboard focus moves back into the reader. On narrow layouts the banner follows
the sidebar and precedes the reading panes. Focus on the containing main element
(such as WebKit pointer activation of a banner link) does not dismiss the bar
before that link can activate. Escape first closes
an open comparison menu and focuses its summary; otherwise it closes the bar and
returns focus to the information button. No animation or automatic focus move
is involved. Accessible text-region names still reference their version labels.

Printed page numbers are overlaid inside the existing page-outline artwork, in
a 52px left gutter outside the text flow. Original marker DOM, labels and image
ordinals are preserved; layout changes do not rewrite comparison artifacts.
Clean copying continues to exclude the entire marker.

`reader-space-check.cjs` in `ops/local-lane/` checks viewport use, information-bar
timing/focus, gutter placement, image controls and optional retained public corpus
renders. Supply PLAYWRIGHT_MODULE, ENGINE, BROWSER_BIN, READER_SPACE_CHECK_OUTPUT
and optionally CORPUS_CAPTURE (with the task-owned replay server on 18183).
`reader-controls-check.cjs` checks the edge positions and mobile row fallback.
These technical checks do not establish final designer or native user acceptance.

## Direct keyboard access to comparison texts

The first two skip links address the source and target text regions directly.
The in-reader source/target links use the same destinations. Native fragment
navigation focuses each `tabindex="0"` text region, including without JavaScript;
it does not stop at the surrounding facsimile/report controls. When text is
unavailable the single skip link still addresses the main message. Existing pane
IDs remain for compatibility.

Text-region accessible names include source/target plus the version title, so
identical version titles remain distinguishable. The focus outline sits inside
the text region to avoid clipping by the containing panel. Corpus markup, copying,
routes and six-zone placement are unchanged.

`ops/local-lane/reader-keyboard-check.cjs` checks actual Enter navigation, direct
skip-link traversal, focus/visibility at three viewport sizes, no-JavaScript
fallback and drawer interaction. It uses PLAYWRIGHT_MODULE, ENGINE, BROWSER_BIN
and optional READER_KEYBOARD_CHECK_OUTPUT. The local macOS WebKit build skips
links on Tab; the test uses its verified Option-Tab link traversal. This does not
qualify actual Safari preferences, a screen reader or final user acceptance.


## Copied public comparison demo

The local refactor lane can hold five real, currently published comparisons in
addition to its synthetic navigation fixtures. This is an independent demo copy:
no accounts, credentials, complete production SQL, draft content or external
storage mounts are imported. The local importer has no production connection.
Canonical comparison routing and the maintenance worktree remain unchanged.

A separately qualified metadata export allowlists authors, works, versions,
comparisons and chapters, and records every required file. `public-demo.py apply
--export <private-export.json> --source <verified-uploads-root>` checks the exact
refactor lane, empty target author directories, file containment, bounded size,
source metadata and component hashes before installation. All copied bytes are
hashed against the source. Production image equivalence relies on size/mtime
unless the export also provides image hashes; source-to-copy hashing alone does
not establish cryptographic equivalence to live production images.

The importer captures the existing **local** SQL, then copies the public files
into `.lane/uploads`. Manifest URLs are changed to the local `/uploads/` prefix;
image order and printed page labels are preserved. SQL inserts use fresh local
IDs and remapped relationships in a transaction, bypassing editorial model hooks.
The current reader/content/media validators must accept every imported comparison
before commit. No reader validation policy is relaxed for these copies.

Two recorded local adaptations accommodate legacy output defects: page markers
splitting a UTF-8 character move just after the complete character, with identical
bytes when page markers are removed; duplicate HTML IDs lose only later `id`
attributes, retaining the first fragment target as native legacy lookup did.
Text, highlights, link destinations and list entries remain unchanged. This
preserves the original ambiguity of duplicate displacement targets; it does not
claim to reconstruct an intended one-to-one correspondence. Other invalid
encoding/markup still fails. Original backup and production files are untouched.

The ignored `.lane/public-demo/` directory retains the SQL capture, allowlisted
metadata, original inventory, owned-row IDs/hash, copied-file hashes and each
adaptation. The generated, ignored `laravel/public/variance-design/local-demo.html`
provides five direct reader-preview links, with a local-only menu entry. The
committed stylesheet and generator contain no exported corpus. The source drive
is unnecessary after a complete verified copy.

```sh
python3 -B ops/local-lane/public-demo.py verify
python3 -B ops/local-lane/test-public-demo.py
```

`public-demo-check.cjs` tests the installed five comparisons with external
requests blocked, using the existing Playwright/browser environment variables
and a private `PUBLIC_DEMO_CHECK_OUTPUT` directory. It checks real text, first,
middle and last facsimiles, page-marker reopening, zoom and transformation links.
This is representative demo coverage, not complete corpus or design acceptance.

An interrupted installation remains `preparing` and cannot be retried blindly.
Inspect the retained receipt and transaction outcome before any continuation;
never automatically replay the SQL capture. For an unchanged, completed import,
`public-demo.py restore` verifies exact owned rows/files and absence of later
related rows, then deletes only the copied dataset and its index. It preserves
synthetic fixtures and recovery evidence. This scoped removal path requires
review before use and has not been exercised as a restore qualification.


## Shared path and URL compatibility providers

`ArtifactPaths` resolves the configured published root for both catalogue and
reader-media consumers; it does not read, create or move artifacts. Existing
containment, size, race and symlink checks stay in their consumers. `PublicUrls`
centralizes outbound comparison, reader, facsimile, report, cover and notice
links. Canonical/preview routes, report-session guards and public eligibility
remain unchanged. See the implemented foundation in
[reader-storage-migration-design.md](reader-storage-migration-design.md).
