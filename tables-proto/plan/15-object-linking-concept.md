# Object linking in Nextcloud: a concept

For Ruben and the Conduction team, 30 November 2026. Builds on `object-linking.md` (the inventory of what exists). Read-only research: nothing was pushed, posted or changed in any repo.

Sources, read at:

- Nextcloud server (nextcloud/server), commit `175c7e6be47` (22 Sep 2026).
- Tables (nextcloud/tables), `main` at `211640214`.
- OpenRegister (ConductionNL/openregister), `main` at `8bd07da80ff` (it moved since the inventory was written; the parts used here are unchanged).
- dossiq (ConductionNL/procest), `development` at `862d8280de`, app id `dossiq`.
- nextcloud-vue (ConductionNL/nextcloud-vue), `main` at `697794c8c5`.
- Mail `nextcloud/mail` main, through `gh api`.

The six decisions Ruben made are taken as given. His answers of 30 November to the open questions of the first version are worked into the text and listed in section 13. Where this text proposes something new it says so; where it states a fact about the code, the file is named.

## 1. The problem

A case, a row, a mail, a Deck card and a file often belong together, but Nextcloud cannot say so in one place. Each app that needs it builds its own store: OpenRegister has around twenty link tables, Tables has a relation column and a link column, Deck has attachments, Collectives has page backlinks. None of them can answer the question a user actually asks on any object: "what else is this connected to, and can I open it?"

Three gaps make this hard:

1. **No shared store with a backlink query.** References (`OCP\Collaboration\Reference`) turn a URL into a preview but are only cached, never stored. Projects (`OCP\Collaboration\Resources`) does store cross-app relations, but as n-ary collections, without a type, a direction, an author or a note.
2. **No stable identity for objects that live outside a database row.** Mail's local message id changes when another client moves a message; the `Message-ID` header does not. Calendar URLs change when an event moves calendar; the iCalendar `UID` does not.
3. **No common permission rule.** OpenRegister checks its own RBAC, Tables checks its own shares. A generic list of links must check each end through the app that owns it, or it leaks titles of objects the reader cannot open.

The goal is one model, owned by server in the long run, that every app can use without knowing the others.

## 2. The model

A link is one stored edge between two objects:

| Field | Meaning |
|---|---|
| `id` | Integer key of the link. |
| `source_type`, `source_id` | The object the link was made from, as a resource type and id (same shape as Projects, Comments and system tags). |
| `target_type`, `target_id` | The other end. |
| `link_type` | A registered type such as `related`, `correspondence`, `attachment`, `parent`. |
| `note` | Optional free text, up to 1,000 characters. |
| `summary` | Optional JSON: a copy of the target's title fields, captured when the link is made. For a mail: subject, sender and date. The name is a proposal. |
| `created_by`, `created_at` | User id and timestamp. |
| `metadata` | Optional JSON for the creating app: `origin` (`manual`, `column`, `job`), a column id. Never shown to other apps as trusted data. |

Rules of the model:

- **Bidirectional by default.** A link is stored once and found from both ends. Each link type has a `label` and an `inverseLabel` ("attached to" / "has attachment"); a symmetric type such as `related` uses the same label both ways. For symmetric types the two ends are stored in a fixed order (lowest `type:id` first), so A to B and B to A cannot both exist.
- **The link type carries the role.** There is no separate role field. A link of type `correspondence` says what the mail is to the case; anything more goes in the note as free text.
- **Unique per triple.** One link per (source, target, link type). Linking the same mail to the same case twice updates the note, it does not add a row.
- **The summary is a copy, taken once.** The manager fills `summary` from the target provider's rich object when the link is created, using the fields the link type names, so a client cannot write a false one. It is not refreshed when the target changes. Link types that name no fields store none.
- **Ids are strings up to 1,023 characters.** That is the length Mail uses for `mail_messages.message_id` (Mail migration `Version1050Date20200624101359`). Because long strings cannot be indexed portably, each end also gets a `*_hash` column (sha1 of `type` + NUL + `id`), and the indexes sit on the hashes. This is the same pattern as `filecache.path_hash`.

### Stable ids per object type

The id stored must survive moves, renames and other clients. Proposed ids, based on what each app already treats as stable:

| Resource type | Id | Owner of the provider | Notes |
|---|---|---|---|
| `file` | file id | Files (exists, `apps/files/lib/Collaboration/Resources/ResourceProvider.php`) | Survives moves and renames. |
| `deck`, `deck-card` | board id, card id | Deck (exists) | Integers, stable. |
| `room` | Talk token | Talk (exists) | |
| `openregister-object` | bare uuid | OpenRegister (exists, `lib/Collaboration/ObjectResourceProvider.php`) | Today the id is `register/schema/uuid`. Decided on 30 November: OpenRegister switches to the bare uuid now, before links depend on it, with a migration that rewrites existing Projects entries. |
| `mail-message` | RFC 5322 `Message-ID` header, without angle brackets | Mail (new), temporarily Tables | Mail itself keys tags and the deep link `/apps/mail/open/{base64url}` on it. A message without a Message-ID cannot be linked in v1. |
| `calendar-event` | iCalendar `UID` | Calendar or dav (new) | The calendar URI is looked up at read time, never stored as identity. |
| `contact` | vCard `UID` | Contacts or dav (new) | Same approach. |
| `tables_table`, `tables_view`, `tables_row`, `tables_application` | integer ids | Tables (new) | Row ids are global in Tables, so the row does not need its table in the id. |

The naming follows the types that already exist (`file`, `deck-card`, `room`, `openregister-object`), so existing providers need no change.

## 3. How Projects is extended

### What is there today

- Public interfaces in `lib/public/Collaboration/Resources/`: `IManager`, `IProvider` (`getType`, `getResourceRichObject`, `canAccessResource`), `IProviderManager`, `IResource`, `ICollection`. All `@since 16`, none marked deprecated in code.
- Tables `collres_collections`, `collres_resources` (primary key collection, type, id) and `collres_accesscache` (user, collection, type, id, access), from `core/Migrations/Version16000Date20190207141427.php`. Type and id columns are 64 characters.
- OCS routes under `/ocs/v2.php/collaboration/resources/...` in `core/Controller/CollaborationResourcesController.php`.
- The flag `projects.enabled` (default `false`) only decides whether the frontend receives `projects_enabled` (`lib/private/Template/JSConfigHelper.php:290`) and so whether `NcCollectionList` shows in the sharing tab (`apps/files_sharing/src/views/SharingTab.vue:180-185`). The API and the providers are live on every instance. Re-enabling is therefore a UI and documentation decision, not a backend one.
- `Manager::getResourceForUser()` only finds resources that are already in a collection (it reads `collres_resources` and throws otherwise). `Manager::createResource()` and `canAccessResource()` work for any (type, id), with the result cached per user in `collres_accesscache`.

### Schema: a new table next to the old ones

`collres_resources` is a membership table (resource in collection). Bending it into an edge table would change the meaning of rows existing providers rely on. The proposal is one new table, `collres_links`, with the fields of section 2, plus:

- unique index on (`source_hash`, `target_hash`, `link_type`),
- index on (`target_hash`, `link_type`) for backlinks,
- index on (`created_by`) for user cleanup and export.

`collres_accesscache` is reused as it is: link visibility is "can access source" and "can access target", and both are per-resource answers the cache already holds. One internal change is needed: ids longer than 64 characters are cached under `h:` + sha1 of the id. That is private code, no interface changes.

Collections stay exactly as they are. A later step could show "member of collection X" as a virtual link type in the new UI, but nothing in v1 depends on it.

### Interfaces to add (all new, `@since` the version that accepts them)

```php
namespace OCP\Collaboration\Resources;

interface ILink {
    public function getId(): int;
    public function getSource(): IResource;
    public function getTarget(): IResource;
    public function getLinkType(): string;
    public function getNote(): ?string;
    /** The target's title fields as captured at link time, or null. */
    public function getSummary(): ?array;
    public function getCreatedBy(): ?string;
    public function getCreatedAt(): \DateTimeImmutable;
    public function getMetadata(): array;
}

interface ILinkManager {
    /** Throws when the user cannot access both ends or the type is unknown. Captures the summary from the target provider. */
    public function createLink(IResource $source, IResource $target, string $linkType, ?IUser $user, ?string $note = null, array $metadata = []): ILink;
    public function updateNote(int $linkId, ?string $note, ?IUser $user): ILink;
    public function deleteLink(int $linkId, ?IUser $user): void;
    /** Links where the resource is either end, filtered by the reading rules of section 4. */
    public function getLinksForResource(IResource $resource, ?IUser $user, ?array $linkTypes = null, string $direction = 'both', int $limit = 50, int $offset = 0): array;
    public function countLinksForResource(IResource $resource, ?IUser $user, ?array $linkTypes = null): int;
    /** For the owning app on delete; no permission check. */
    public function removeLinksForResource(string $type, string $id): void;
    public function getLinkTypes(): array;
}

interface ILinkType {
    public function getId(): string;          // 'correspondence'
    public function getLabel(): string;       // translated
    public function getInverseLabel(): string;
    public function isSymmetric(): bool;
    /** Resource types allowed at each end, empty for any. */
    public function getSourceTypes(): array;
    public function getTargetTypes(): array;
    /** Fields of the target's rich object copied into the link's summary, empty for none. */
    public function getSummaryFields(): array;
}
```

Link types are registered by apps through `IRegistrationContext::registerLinkType(string $class)` (new). Server ships a small base set: `related` (symmetric), `references` / `referenced by`, `parent` / `child`, `attachment` / `attached to`. Apps add domain types such as `correspondence` (case to mail) with restricted end types. `correspondence` names subject, sender and date as its summary fields.

Two optional provider interfaces close the gaps of decision 2:

```php
/** A resource provider that can also decide whether a user may create a link from or to its object (default: can access). */
interface ILinkableProvider extends IProvider {
    public function canLinkResource(IResource $resource, ?IUser $user): bool;
}

/** A resource provider that checks many resources at once, so backlink lists of hundreds of items stay cheap. */
interface IBulkAccessProvider extends IProvider {
    /** @return array<string, bool> keyed by resource id */
    public function canAccessResources(array $resources, ?IUser $user): array;
}
```

### Compatibility

- Existing providers (Files, Deck, Talk, OpenRegister) are linkable on the first day: `IProvider` already gives a rich object and an access check. They do nothing new unless they want bulk checks or link rules.
- Existing collections, routes and `NcCollectionList` keep working unchanged.
- Nothing is removed. The deprecation text in `config/config.sample.php` changes from "deprecated, superseded by Related Resources" to describe collections as one use of the resources API, if maintainers agree.

### Re-enabling

1. Links ship always on; there is no flag around the links API or the "Linked" UI.
2. `projects.enabled` keeps controlling only the old collection list in the sharing tab. Whether that default flips to `true`, or the collection UI is retired in favour of links, is a question for maintainers (see the upstream draft).
3. Admins who want links off get `collaboration.links.enabled` (default `true`), checked in the OCS controller and in `ILinkManager::createLink`.

### OCS routes (new, in `CollaborationResourcesController` or a sibling `CollaborationLinksController`)

| Verb | URL under `/ocs/v2.php/collaboration` | Purpose |
|---|---|---|
| GET | `/links?type=&id=&linkType=&direction=&limit=&offset=` | Visible links of one object. Type and id are query parameters because a Message-ID holds `@`, `/` and `+`. |
| GET | `/links/count?type=&id=&linkType=` | Visible count, for tab badges. |
| POST | `/links` | Body: `sourceType, sourceId, targetType, targetId, linkType, note`. |
| PUT | `/links/{linkId}` | Change the note. |
| DELETE | `/links/{linkId}` | Remove. |
| GET | `/links/types` | Registered link types with labels. |
| GET | `/links/resolve?url=` | Turn a URL (from the Smart Picker or a pasted link) into `type` and `id` (see section 5). |

Each link in a response carries both ends as `{type, id, url, richObjectType, richObject}`, so a client can render it with the existing reference widgets. When the reader can read the source but not the target, the target end carries only `{type, summary, accessible: false}`: no url, no id and no rich object, so it cannot be opened from there.

## 4. Permission model

Access is checked through `IManager::canAccessResource()` per end (cached). The end the reader asked about is checked first; if that fails the whole request returns 404, so the existence of the object is not confirmed.

- **Reading from the source.** Everyone who can read the source sees the link with its captured summary. A case reader sees subject, sender and date of every mail linked to the case, also without a copy of the mail.
- **Opening the target.** Needs access to both ends, as before. A reader who cannot access the target sees the summary only: no url, no rich object, nothing to open. A case reader without the mail in a mailbox of their own can therefore not open it.
- **Reading from the target.** A link found from its target end is returned only when the reader can access both ends. The summary describes the target, so it gives a reader of the target nothing about a source they cannot read.
- **Counting.** Counts follow the same rules: from the source, every link the reader of the source may see; from the target, only links with both ends accessible. A count of all links would leak that something hidden exists.
- **Creating.** The user must access both ends, and each end's provider may refuse through `canLinkResource()` (for example: Tables requires update rights on the row, Mail only requires read). Checked before the insert, in the manager, not only in the UI. Creating a link is also the moment the summary is shared with every reader of the source.
- **Changing the note.** The creator, or a user with `canLinkResource()` on the source.
- **Deleting.** An editor of either end: a user with `canLinkResource()` on the source or on the target.
- **Public share pages.** `$user` is null; providers return false for unknown users today, so links are hidden there in v1. A later version can let `IPublicReferenceProvider` style providers opt in.
- **Stale cache.** Access is cached until a provider invalidates it. Server already invalidates per user on group membership changes (`lib/private/Collaboration/Resources/Listener.php`). Providers must call `invalidateAccessCacheForResource()` when sharing on an object changes; for the prototype a short time-to-live on cache rows is safer (see risks).

For case work this means a colleague who can read a case sees that a mail belongs to it, with its subject, sender and date, the way OpenRegister shows captured mail today. Only opening the mail needs the mailbox. The cost is discussed under risks: the summary is a deliberate disclosure, and it goes stale.

## 5. How apps register and present objects

Decision 2 says objects are presented through the reference providers that already exist. The chain is:

1. **Identity.** A resource provider (`IProvider`) owns a type and answers access.
2. **Presentation.** The link API returns, per end, a URL. The client renders that URL with `@nextcloud/vue`'s reference widgets, which call the app's `IReferenceProvider` and its registered widget (as Tables does in `src/reference.js`). If no URL is known, the rich object from `getResourceRichObject()` is the fallback.
3. **Picking.** The Smart Picker (discoverable and searchable reference providers, Unified Search) already lets a user choose an object in any app. What it returns is a URL.

What is missing is the bridge between URL and (type, id), in both directions. Two small additions:

```php
namespace OCP\Collaboration\Reference;

/** A reference provider that knows which resource a URL points at. */
interface IResourceReferenceProvider extends IReferenceProvider {
    /** @return array{type: string, id: string}|null */
    public function getResourceForReference(string $referenceText): ?array;
}
```

```php
namespace OCP\Collaboration\Resources;

/** A resource provider that can build the canonical URL of its object. */
interface IReferenceUrlProvider extends IProvider {
    public function getReferenceUrl(IResource $resource): ?string;
}
```

`/collaboration/links/resolve?url=` walks the reference providers that implement the first interface. A Smart Picker result therefore becomes a link without any app-specific code in the caller.

Per app, what has to be added:

| App | Has today | Needs |
|---|---|---|
| Files | resource provider, reference resolution of file links | `IResourceReferenceProvider` on its reference provider, `IReferenceUrlProvider` |
| Deck | resource providers, card reference provider | the same two interfaces, cleanup on `CardDeletedEvent` |
| Talk | resource provider, reference provider | the same two interfaces |
| OpenRegister | resource provider, references | the two interfaces; the bare uuid as resource id, with a migration for existing entries |
| Tables | reference providers for tables and views only | resource providers for its four types, row and application reference resolution (missing today: `lib/Reference/ReferenceHelper.php` only matches `#/table/{id}` and `#/view/{id}`), the two interfaces |
| Mail | search provider, deep link by Message-ID | everything: resource provider, reference provider, the two interfaces (section 9) |
| Calendar, Contacts | search via dav | resource and reference providers by UID (later phase) |

## 6. Backlink queries and UI

### Queries

All queries go through `getLinksForResource()`: one indexed lookup on the hash of the asked end (either column), then an access check on each other end, then paging. Paging happens after filtering, so a page can need more than one database read; the manager reads in batches of `limit * 2` until the page is full or the rows run out. Providers with `IBulkAccessProvider` get one call per batch.

### A generic "Linked" component

Proposed: an `NcLinkedObjects` component in `@nextcloud/vue` (new; the name is a proposal) that takes `type` and `id` and:

- lists visible links grouped by link type, each end rendered as a compact reference widget (icon, title, app name, the note, who linked it and when), or as its captured summary without a link when the reader cannot open that end,
- offers "Link to..." which opens the Smart Picker, resolves the picked URL and asks for a link type and a note,
- offers remove and edit note when the API says the user may,
- emits `linked` and `unlinked` so the host app can refresh its own counters.

Where it appears:

- Files: a "Linked" sidebar tab through `registerSidebarTab` from `@nextcloud/files` (the mechanism Comments uses in `apps/comments/src/files-sidebar.ts`).
- Deck card sidebar, Talk conversation settings, Mail message view, Tables row detail and application pages: each app embeds the component in its own detail view. That is one import and one tab per app.
- A dashboard widget is not needed in v1.

Until the component exists in `@nextcloud/vue`, the prototype builds it inside Tables (and Conduction can mirror it in nc-vue for OpenRegister-based apps).

## 7. Cleanup on delete

- **The owning app removes links when its object is gone.** Files listens to node deletion, Deck to `CardDeletedEvent`, Tables to `RowDeletedEvent`, `TableDeletedEvent`, `ViewDeletedEvent`, and calls `removeLinksForResource()`. Server does this for files itself, since the Files provider lives in server.
- **Objects that are not deleted in one place.** A Message-ID exists in every mailbox that holds a copy. Deleting one copy is not deleting the mail. Mail removes links only when no account on the instance still holds that Message-ID, which Mail can check in `mail_messages`. Otherwise it only invalidates the access cache for that resource, so the user who deleted it can no longer open the mail from the link. Readers of the source keep seeing the captured summary.
- **A safety net.** A weekly background job in server takes links whose ends no user could access during the last run (`canAccessResource` false for the creator and for every user in the cache), asks providers implementing a new optional `resourceExists(IResource): ?bool`, and deletes links where the answer is `false`. `null` means unknown and keeps the link.
- **User deletion.** Links survive; `created_by` is set to null. They are shared data, like comments on a shared file.
- **Export.** The user migrator exports links the user created; links are not imported across instances in v1, because ids are instance-local.

## 8. The Tables prototype

Decision 4: until server accepts the change, the store lives in Tables, with the same model, so moving it is a data copy and a change of base URL.

### Storage

One migration (next after `Version2500Date20261109000000`) creates `tables_links` with exactly the columns of `collres_links`: `id`, `source_type`, `source_id`, `source_hash`, `target_type`, `target_id`, `target_hash`, `link_type`, `note`, `summary`, `created_by`, `created_at`, `metadata`, and the same indexes. No other tables: link types are registered in code, access uses server's `collres_accesscache` through the public `IManager::canAccessResource()`.

### Code in Tables

- `lib/Link/LinkManager.php` implementing an internal copy of `ILinkManager`, `ILink`, `ILinkType` under `OCA\Tables\Link\` (same method names), and `LinkMapper` for `tables_links`.
- Resource providers registered through `IProviderManager::registerResourceProvider()` (as Files does in its `boot()`): `tables_table`, `tables_view`, `tables_row`, `tables_application`, using the existing `PermissionsService` (`canReadTable`, `canAccessView`, `canReadRowsByElementId`, `canAccessContextById`). These belong to Tables and stay there after the move.
- A temporary `mail-message` provider (resource provider plus reference provider for `/apps/mail/open/{base64url}`), which answers access by looking for the Message-ID in the current user's accounts. Like OpenRegister's `MailTableQueries`, it has to read Mail's tables, because Mail has no public read API. It switches itself off as soon as Mail registers a provider of the same type. It is the part of the prototype that should live shortest.
- Row and application reference resolution added to `ReferenceHelper` / `ContentReferenceHelper`, so links to and from rows render as rich cards everywhere, not only in Tables.
- Cleanup listeners on `RowDeletedEvent`, `TableDeletedEvent`, `ViewDeletedEvent` (row links are removed with the table).

### API on api/2

OCS, attribute routes like `RowOCSController`, under `/ocs/v2.php/apps/tables/api/2/`:

| Verb | URL | Same as server |
|---|---|---|
| GET | `links?type=&id=&linkType=&direction=&limit=&offset=` | `/collaboration/links` |
| GET | `links/count?type=&id=` | `/collaboration/links/count` |
| POST | `links` | `/collaboration/links` |
| PUT | `links/{linkId}` | `/collaboration/links/{linkId}` |
| DELETE | `links/{linkId}` | `/collaboration/links/{linkId}` |
| GET | `links/types` | `/collaboration/links/types` |
| GET | `links/resolve?url=` | `/collaboration/links/resolve` |

Request and response shapes are identical to the server proposal. The API works for any pair of types, not only Tables ones: a dossiq case kept in OpenRegister could link a file to a Deck card through Tables' API. That is intended, it is what makes the prototype a test of the general model.

### Where it plugs into Tables

- **Row detail.** A "Linked" tab next to the row form, showing links of `tables_row:{id}`.
- **Applications.** The application (context) page gets a "Linked" block for `tables_application:{id}`; on row pages inside an application the row's tab appears as above.
- **Link column.** On `main`, a link cell stores `{title, value, providerId}` (`lib/Service/ColumnTypes/TextLinkBusiness.php`). When a cell is written and its URL resolves to a resource, Tables also writes a link (`link_type` `references`, `metadata.origin` `column`, `metadata.columnId`). Clearing or changing the cell removes or replaces that link. The cell value stays the source of truth for the column; the link row only makes it findable from the other end. This is the first time "which rows point at this mail" has an answer.
- **Relation column.** Row-to-row relations (`tables_row_cells_relation`) can be mirrored the same way in a second step. Not needed for the dossiq prototype.
- **Activity.** Link created and removed events on rows and tables go to Activity with Tables' own object types. Activity cannot filter on string object ids (`object_id` is an int), so activity is written on the Tables side of a link only.

### What changes when it moves to server

1. Server ships `collres_links` and `OCP\Collaboration\Resources\ILinkManager`.
2. Tables' `LinkManager` becomes a thin adapter that calls the OCP manager when it exists (checked with `interface_exists`), and its own mapper otherwise.
3. A Tables repair step copies `tables_links` rows to `collres_links` once (same columns, same hashes), then empties `tables_links`. The table itself is dropped one major later.
4. Tables' api/2 `links` routes forward to the server manager for one major, then are deprecated. Clients that read the base URL from a capability (`tables.links.baseUrl` in Tables' capabilities, new) switch without code changes.
5. The temporary `mail-message` provider is deleted once Mail ships its own.
6. Tables' own resource providers and the "Linked" tab stay; the tab switches to `NcLinkedObjects` when `@nextcloud/vue` has it.

## 9. Mail upstream proposal

Decision 5: contribute to Mail, built on the API; OpenRegister's injected sidebar (`lib/Listener/MailAppScriptListener.php`, `src/mail-sidebar.js`) stays until this lands.

What to propose to Mail, smallest first:

1. **A reference provider by Message-ID.** Matches `/apps/mail/open/{base64url Message-ID}` (Mail's existing deep link, `lib/Controller/DeepLinkController.php`) and the thread URLs `/apps/mail/box/{mailboxId}/thread/{id}`. Resolves to a rich object `mail-message` with subject, sender, date and a short preview, only when the current user has a message with that Message-ID in one of their accounts; otherwise `setAccessible(false)`. Discoverable and searchable through Mail's existing search provider, so the Smart Picker offers mail. Thread URLs are normalised to the Message-ID form, so the stored link never holds a local id.
2. **A resource provider** of type `mail-message`, id = Message-ID, with the same access rule and `getReferenceUrl()` returning the deep link. This makes mail a valid end of a link.
3. **A linked-objects section in the message view.** Mail renders the generic linked component for `mail-message:{Message-ID}` under the message header, with "Link to..." through the Smart Picker. No other app injects DOM into Mail.
4. **A small extension point** for actions that are more than a link, such as OpenRegister's and dossiq's "create a case from this mail" dialogs (`window.OCA.OpenRegister.mailCreateDialogs`, `lib/Listener/MailCreateDialogListener.php` in dossiq). Proposed: a frontend registry `OCA.Mail.registerMessageAction({ id, label, icon, handler(message) })`, where `message` holds only the Message-ID, subject, sender and date. This is the part where Mail maintainers will have the strongest opinions, so it is a separate PR.
5. **Cleanup** in Mail's own `MessageDeletedEvent` listener, as in section 7.

Before (1) to (3) can ship in Mail, server must have the link API. Mail can ship (1) on its own, today: a reference provider for mail is useful without any links, and it is the right first PR.

## 10. dossiq prototype plan

Decision 6: one case type as a Tables application, with its email tab working through the link concept, next to OpenRegister. No migration decision.

Steps:

The prototype runs on a local dev instance only.

1. **The case type: a Woo request.** Build it as configuration (per the "procedures are configuration" rule): a Tables application with a `Cases` table (case number, subject, status as a selection column, handler as a user column, received and deadline dates), a `Status history` table related by the relation column, and views per status.
2. **Tables link store.** Build section 8 up to: `tables_links`, the four Tables providers, row references, the temporary `mail-message` provider, api/2 `links`.
3. **Email tab on the case: `CnEmailTab` with a link-source adapter.** nc-vue's `CnEmailTab` (`src/integrations/builtin/email/CnEmailTab.vue`) hard-codes OpenRegister URLs: it lists through `{apiBase}/objects/{register}/{schema}/{id}/integrations/email` and links and unlinks through `{apiBase}/objects/{register}/{schema}/{id}/emails`. Add one prop, a `linkSource` adapter `{ list, link, unlink }`, with the current OpenRegister calls as the default and a Tables adapter calling `api/2/links?type=tables_row&id={rowId}&linkType=correspondence`. The list shows subject, sender and date from the link's captured summary, for everyone who can read the case. Opening a mail goes through the `mail-message` reference and needs the mailbox. This keeps dossiq's look and tests the adapter that every OpenRegister app will need when it moves to the server API. The generic "Linked" tab comes later.
4. **What replaces `EmailLinkService`.** For Tables-backed cases, `CaseEmailMatchJob` / `CaseEmailMatchService` call Tables' link manager instead of OpenRegister's `EmailLinkService::linkEmail()`: `createLink(tables_row:{rowId}, mail-message:{Message-ID}, 'correspondence', user, null, {origin: 'job'})`. The match itself (case number in the subject) stays dossiq's. The job decides per case type which store to use, based on where the case type is configured.
5. **Linking from Mail.** Until Mail ships section 9, linking from inside Mail for Tables cases is not available; linking is done from the case (picker) and by the job. Extending OpenRegister's injected sidebar to also write Tables links is possible but adds a second store to a component that is meant to go away; not planned.
6. **Compare.** Run both versions of the case type side by side on the local dev instance, and record: what was simpler, what was missing (counts, filters, the captured summary against OpenRegister's captured columns, what colleagues without the mail see), performance of the tab with 200 linked mails.

### Order of work

Decided on 30 November: the nextcloud/server issue goes out after a working demo, not in parallel.

1. OpenRegister switches its resource id to the bare uuid, with the migration for existing entries.
2. The Tables link store of section 8, with the captured summary.
3. The `linkSource` adapter in `CnEmailTab`.
4. The Woo request case type on the local dev instance, and the comparison of step 6.
5. With the working demo: the nextcloud/server issue (draft (a) in `object-linking-upstream-drafts.md`).
6. Then the server work, the `@nextcloud/vue` component and the move of section 8.

When the Mail issue (draft (b)) goes out was not decided. Its first part, the reference provider by Message-ID, does not depend on server.

## 11. Effort

Rough person-day estimates for one developer who knows the code base. Review time upstream is calendar time and not included.

| Part | Days |
|---|---|
| Tables: `tables_links`, mapper, manager, link types, api/2 routes, unit tests | 6-8 |
| Tables: four resource providers, row and application reference resolution | 4-5 |
| Tables: temporary `mail-message` provider and reference provider | 4-5 |
| Tables: "Linked" tab in row detail and application pages, picker flow | 5-7 |
| Tables: link column mirroring, cleanup listeners | 3-4 |
| nc-vue: `linkSource` adapter in `CnEmailTab` | 2-3 |
| OpenRegister: bare uuid as resource id, migration of existing entries | not estimated |
| dossiq: case type as Tables application, job writing Tables links, tab wiring | 6-8 |
| **Prototype total** | **30-40** |
| Server: `collres_links`, `ILinkManager` and friends, OCS controller, access cache for long ids, tests | 10-14 |
| Server: URL bridge interfaces, `/links/resolve`, provider updates in Files | 4-6 |
| `@nextcloud/vue`: `NcLinkedObjects`, Files sidebar tab | 6-8 |
| Mail: reference provider by Message-ID | 4-6 |
| Mail: resource provider, linked section, action registry, cleanup | 8-12 |
| Tables move to server: adapter, repair step, capability | 3-4 |
| **Upstream total** | **35-50** |

## 12. Risks

1. **The captured summary is a disclosure, and it goes stale.** Colleagues see case mail through the copy kept on the link, as OpenRegister does today. That means linking a mail shares its subject, sender and date with every reader of the case, also people who never received it. The person who links decides this. Proposed: the link dialog says so. The copy is not refreshed: it keeps the subject as it was at link time.
2. **Upstream may say no, or slowly.** Projects was deprecated on purpose. Maintainers may prefer a new API, or prefer related_resources. The prototype is built so that a "no" leaves a working Tables feature, but then the store stays in an app.
3. **Two providers for one type.** The temporary Tables `mail-message` provider and a later Mail provider must never both answer. The Tables one checks for Mail's at boot; a test should cover it.
4. **Reading Mail's tables directly.** The temporary provider depends on Mail's private schema, as OpenRegister does. A Mail schema change breaks it silently. Keep it small and covered by a test against the real Mail schema.
5. **Access check cost.** A file linked to 500 rows means 500 checks on first view. The access cache and bulk providers help; paging after filtering can still need several reads. Measure before shipping.
6. **Stale access cache.** If a provider does not invalidate on unshare, a user can keep seeing a link title after losing access. A time-to-live on cache rows used for links (for example one hour) limits the window; the existing cache has none.
7. **Message-ID quality.** Some senders omit the header or reuse it. Messages without one cannot be linked in v1; reused ids would link two different mails. Mail already lives with this for tags.
8. **Id drift for types that look stable.** OpenRegister moves to the bare uuid now, with a migration, for this reason. Calendar and Contacts need a UID plus a lookup. Get each owner to confirm its id before data is written, because changing an id format later is a data migration.
9. **Scope creep in the prototype.** Mirroring relation columns, calendar and contact providers and a dashboard widget are all tempting and none is needed to test the model. Keep them out.

## 13. Decisions of 30 November

Ruben's answers to the open questions of the first version:

1. **Case mail.** Colleagues see case mail through a copy kept on the link: subject, sender and date, captured at link time, shown to everyone who can read the case. Only opening the mail needs the mailbox. Worked into sections 2 and 4.
2. **Deleting a link.** Editors of either end.
3. **Role.** No separate role field. The link type carries the role; free text goes in the note.
4. **Prototype.** A Woo request case type, on a local dev instance only.
5. **Email tab.** nc-vue `CnEmailTab` with a link-source adapter. A generic "Linked" tab comes later.
6. **OpenRegister id.** OpenRegister switches its Projects resource id to the bare uuid now, with a migration for existing entries.
7. **Order.** The nextcloud/server issue goes out after a working demo, not in parallel. See the order of work in section 10.
