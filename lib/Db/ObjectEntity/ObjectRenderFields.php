<?php

/**
 * OpenRegister ObjectRenderFields
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\ObjectEntity
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\ObjectEntity;

/**
 * The fields an object carries for rendering and writing: its URN, retention
 * and registry state, field rules, confidentiality, the per-user watch and
 * unread state, search matches and the transient audit tags.
 *
 * The properties stay ObjectEntity columns and fields: Nextcloud's Entity reads and
 * writes them through its magic accessors, which see a trait's properties as the
 * class's own. PHP lists a trait's properties after the class's own, in `use`
 * order, so these are the entity's last properties and keep their old order.
 *
 * @spec exclude object entity plumbing moved out of the entity, not a capability of its own
 */
trait ObjectRenderFields {
	/**
	 * RFC 8141 URN identifier for this object.
	 *
	 * Transient property set by `RenderObject` (or `UrnService::buildForObject`)
	 * during render so the @self envelope can carry a stable, system-
	 * independent identifier. Not persisted to the DB — derived from
	 * registerSlug + schemaSlug + uuid at render time.
	 *
	 * @var string|null The RFC 8141 URN, or null when not yet computed
	 */
	protected ?string $urn = null;

	/**
	 * Per-language translation completeness (Decision 4 from register-i18n).
	 *
	 * Transient property populated by RenderObject during render — shape:
	 *   `[language => ['translated' => int, 'total' => int, 'ratio' => float]]`.
	 * Computed-on-read via TranslationStatusService::completenessForObject;
	 * skipped (null) when the schema has no translatable properties.
	 *
	 * @var array<string, array{translated: int, total: int, ratio: float}>|null
	 */
	protected ?array $translationCompleteness = null;

	/**
	 * Effective archival retention metadata for this object.
	 *
	 * Transient property populated by the render layer
	 * (`add-archival-annotation-support`) so the @self envelope can carry the
	 * resolved retention decision. The shape is ArchivalDecisionResolver's:
	 * MDTO keys such as `retentionPeriod` and `disposalDate`, with the schema
	 * annotation's evaluation under `annotation`, and no key holding null.
	 * Not persisted to the DB; derived at render time. Exposed in @self as
	 * `_retention`, and omitted entirely when not set.
	 *
	 * @var array<string, mixed>|null
	 */
	protected ?array $archivalRetention = null;

	/**
	 * The AVG clock and the Archiefwet clock, each with the rule that produced
	 * it.
	 *
	 * Transient property populated by the render layer
	 * (`delete-window-and-recorded-destruction`). Two dates rather than one,
	 * deliberately: the AVG says delete when the lawful purpose ends and the
	 * Archiefwet says keep for N years, and a product that merges them into a
	 * single date is wrong in one direction for every object. Exposed in @self
	 * as `_clocks`, omitted entirely when not set.
	 *
	 * @var array<string, mixed>|null
	 */
	protected ?array $retentionClocks = null;

	/**
	 * Registry subscription state for this object (`registry-subscriptions`,
	 * finding B22).
	 *
	 * Transient property populated by the render layer from
	 * `RegistrySubscriptionService::stateFor()`/`statesFor()` — shape:
	 *   `['registry' => 'brp', 'state' => 'active', 'lastUpdate' => '...',
	 *      'lastUpdateSource' => '...', 'refusalReason' => null|string]`.
	 * Not persisted on this entity (the state lives in
	 * `openregister_registry_subs`, keyed by object uuid). Exposed in @self
	 * as `registry`, and omitted entirely for an object whose schema does
	 * not declare `x-openregister-registry` or that never requested one.
	 *
	 * @var array<string, mixed>|null
	 */
	protected ?array $registryState = null;

	/**
	 * The lifecycle state's field rules for this object and reader
	 * (`field-rules-by-state`).
	 *
	 * Transient property populated by the render layer from
	 * `PropertyRbacHandler::stateFieldRulesFor()` — shape:
	 *   `['state' => 'closed', 'hidden' => [...], 'readOnly' => [...],
	 *      'required' => [...]]`.
	 * Not persisted on this entity: the rules are declared on the SCHEMA and
	 * re-resolved per read, because they depend on who is asking and on the
	 * object's own values. Exposed in @self as `fieldRules`, and omitted
	 * entirely for a schema that declares no `x-openregister-lifecycle.states`
	 * block.
	 *
	 * @var array<string, mixed>|null
	 */
	protected ?array $fieldRules = null;

	/**
	 * The properties the current reader may read but not update, derived at
	 * render time from the property-level authorization. A hint a form disables;
	 * the save path still refuses the write. Exposed in @self as
	 * `readOnlyProperties`, and omitted when the reader may change every field.
	 *
	 * @var array<int, string>|null
	 */
	protected ?array $readOnlyProperties = null;

	/**
	 * The properties the caller sent on the write that produced this entity
	 * which the schema does not declare, and which were therefore not stored.
	 * Exposed in @self as `droppedProperties`, and omitted when none were.
	 *
	 * @var array<int, string>|null
	 */
	protected ?array $droppedProperties = null;

	/**
	 * The object's key under its schema's declared identity
	 * (`modelling-composite-identity`): the identity values joined in
	 * declared order, such as `0363:Z-2026-0042`.
	 *
	 * Transient property populated by the render layer. Not persisted: the
	 * identity is declared on the SCHEMA. Exposed in @self as `key`, and
	 * omitted for a schema without an identity or an object missing one of
	 * its values.
	 *
	 * @var string|null
	 */
	protected ?string $identityKey = null;

	/**
	 * The object's resolved classification (`confidentiality-classification-primitive`):
	 * tier, ground, releaseAt and released.
	 *
	 * Transient property populated by the render layer. Not persisted: the
	 * classification is declared on the SCHEMA. Exposed in @self as
	 * `confidentiality`, and omitted for a schema without the annotation.
	 *
	 * @var array<string, mixed>|null
	 */
	protected ?array $confidentiality = null;

	/**
	 * Whether the current user follows this object (`object-watchers`).
	 *
	 * Transient property populated by the render layer from
	 * `WatcherService::isWatchedByCaller()`. Not persisted on this entity: a
	 * watcher is per-user, per-object state living in `openregister_watchers`,
	 * which is exactly what keeps following an object out of the object's own
	 * audit trail and versions. Exposed in @self as `watching`, and omitted for
	 * an anonymous read.
	 *
	 * @var boolean|null
	 */
	protected ?bool $watching = null;

	/**
	 * How many users follow this object (`object-watchers`).
	 *
	 * Transient, and set only for a caller with `update` on the object —
	 * watching is a fact about the object's audience, so an editor may see the
	 * size of it and an ordinary reader may not. Exposed in @self as
	 * `watcherCount`, and omitted entirely otherwise.
	 *
	 * @var integer|null
	 */
	protected ?int $watcherCount = null;

	/**
	 * Whether this object is unread for the current user (`object-read-state`).
	 *
	 * Transient, populated by the render layer from
	 * `ReadStateService::isUnreadForCaller()`. Not persisted: a read state is
	 * per-user, per-object state living in
	 * `openregister_object_read_state`, which is what keeps reading an object
	 * out of its own audit trail and versions. Exposed in @self as `unread`, and
	 * omitted for an anonymous read, where there is no "you" to answer for.
	 *
	 * @var boolean|null
	 */
	protected ?bool $unread = null;

	/**
	 * How many entries of each sub-resource are unread (`object-read-state`).
	 *
	 * Transient, and one map rather than a field per tab, so a page renders
	 * every tab badge from one read instead of a call per tab. Exposed in @self
	 * as `unreadCounts`.
	 *
	 * @var array<string, int>|null
	 */
	protected ?array $unreadCounts = null;

	/**
	 * Whether the current user's follow of this object notifies them.
	 *
	 * Transient, set with the follow marker by `setWatching()`, and only when
	 * the reader follows the object (`merge-follow-and-favourites`). Exposed
	 * as `watchNotify` in the self envelope. The deprecated `favourite` marker
	 * is no longer a property of its own: it is `watching` under its old name
	 * for one release.
	 *
	 * @var boolean|null
	 */
	protected ?bool $watchNotify = null;

	/**
	 * When the reader last opened this object, as ISO 8601.
	 *
	 * Transient, set only on a `_recent=true` page from the read history the
	 * lens was resolved with (the audit trail's `read` rows). Exposed in @self
	 * as `viewedAt`, and absent on every other read.
	 *
	 * @var string|null
	 */
	protected ?string $viewedAt = null;

	/**
	 * How many children the reader may list under this object.
	 *
	 * Transient, set only on a `_childCount=true` page of a schema that
	 * declares `x-openregister-hierarchy` (records-tree-view). Exposed in @self
	 * as `childCount`, and absent on every other read.
	 *
	 * @var int|null
	 */
	protected ?int $childCount = null;

	/**
	 * Whether this object's parent is one the reader may not read.
	 *
	 * Transient, set only on a `_roots=true` page of a schema that declares
	 * `x-openregister-hierarchy` (records-tree-view): such an object would sit
	 * under no node the reader can open, so the root page carries it, marked.
	 * Exposed in @self as `parentHidden`, and absent on every other read.
	 *
	 * @var bool|null
	 */
	protected ?bool $parentHidden = null;

	/**
	 * The name of the attached file whose text matched a content search.
	 *
	 * Transient, set only on a row that entered a content search through a
	 * file chunk. Exposed in @self as `matchedFile`; it carries the name only,
	 * never text from the file.
	 *
	 * @var string|null
	 */
	protected ?string $matchedFile = null;

	/**
	 * The id of the attached file whose text matched a content search.
	 *
	 * Transient, set beside matchedFile. Exposed in @self as `matchedFileId`.
	 *
	 * @var integer|null
	 */
	protected ?int $matchedFileId = null;

	/**
	 * The path of the archive member whose text matched a content search.
	 *
	 * Transient, set only when the matching chunk belongs to a member of a zip
	 * attachment; matchedFile then names the archive. Exposed in @self as
	 * `matchedMember`; a path inside the archive, never text from it.
	 *
	 * @var string|null
	 */
	protected ?string $matchedMember = null;

	/**
	 * What the reader may do with this object, as `{"update": bool, "<declared action>": bool}`.
	 *
	 * Transient, populated by the render layer only when the request asks for
	 * it (`_extend[]=@self.can`), for the reader of that request. Exposed
	 * in @self as `can`. The records list reads it to decide where a cell may
	 * be edited in place (REQ-RFCE-002).
	 *
	 * @var array<string, bool>|null
	 */
	protected ?array $can = null;

	/**
	 * AVG / GDPR Art 30 processing-activity override.
	 *
	 * Transient field — set by callers that want to tag an upcoming
	 * write to a specific verwerkingsactiviteit (highest precedence in
	 * the audit-trail trigger contract; beats schema and register
	 * defaults). Used by data-subject access endpoints
	 * (`/api/avg/inzage`, `/api/avg/vergetelheid`,
	 * `/api/avg/portabiliteit`) so reads/writes performed under a DSAR
	 * are correctly attributed to that processing activity.
	 *
	 * Not persisted to the object itself — the audit trail is the
	 * canonical record. Accepted as either a `code` or a `uuid`; the
	 * audit hook resolves both forms via
	 * `VerwerkingsactiviteitMapper::resolveReference`.
	 *
	 * @var string|null Transient processing-activity reference.
	 */
	protected ?string $processingActivityId = null;

	/**
	 * Import-job tag transferred to the audit trail on save.
	 *
	 * Transient field — set by `ImportService` at the start of a bulk
	 * import so every object created during that import gets the same
	 * UUID stamped on its `create` audit row. Powers the
	 * `softDeleteByImportJobId` rollback contract: a critical failure
	 * (or explicit user request) hands the UUID back, the audit table
	 * is queried for `action = 'create' AND import_job_id = X`, and
	 * the resulting object UUIDs are soft-deleted as a unit.
	 *
	 * Not persisted to the object itself — the audit trail is the
	 * canonical record so per-magic-table migrations are avoided.
	 *
	 * @var string|null Transient import-job reference (UUID v4).
	 */
	protected ?string $importJobId = null;
}//end trait
