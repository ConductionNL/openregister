<?php

/**
 * OpenRegister Audit Trail
 *
 * This file contains the class for handling audit trail related operations
 * in the OpenRegister application.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db;

use DateTime;
use JsonSerializable;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailFieldTypes;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use OCP\AppFramework\Db\Entity;

/**
 * Entity class representing an Audit Trail entry
 *
 * Manages audit trail data and operations
 *
 * @package OCA\OpenRegister\Db
 *
 * @method string|null getUuid()
 * @method void setUuid(?string $uuid)
 * @method int|null getSchema()
 * @method void setSchema(?int $schema)
 * @method int|null getRegister()
 * @method void setRegister(?int $register)
 * @method int|null getObject()
 * @method void setObject(?int $object)
 * @method int|null getSize()
 * @method void setSize(?int $size)
 * @method string|null getObjectUuid()
 * @method void setObjectUuid(?string $objectUuid)
 * @method string|null getOrganisationId()
 * @method void setOrganisationId(?string $organisationId)
 * @method string|null getRegisterUuid()
 * @method void setRegisterUuid(?string $registerUuid)
 * @method string|null getSchemaUuid()
 * @method void setSchemaUuid(?string $schemaUuid)
 * @method string|null getAction()
 * @method void setAction(?string $action)
 * @method void setChanged(?array $changed)
 * @method string|null getUser()
 * @method void setUser(?string $user)
 * @method string|null getUserName()
 * @method void setUserName(?string $userName)
 * @method string|null getSession()
 * @method void setSession(?string $session)
 * @method string|null getRequest()
 * @method void setRequest(?string $request)
 * @method string|null getIpAddress()
 * @method void setIpAddress(?string $ipAddress)
 * @method DateTime|null getCreated()
 * @method void setCreated(?DateTime $created)
 * @method string|null getOrganisation()
 * @method void setOrganisation(?string $organisation)
 * @method DateTime|null getExpires()
 * @method void setExpires(?DateTime $expires)
 * @method string|null getHash()
 * @method void setHash(?string $hash)
 * @method string|null getPreviousHash()
 * @method void setPreviousHash(?string $previousHash)
 * @method DateTime|null getPurgedAt()
 * @method void setPurgedAt(?DateTime $purgedAt)
 * @method string|null getRetentionPeriod()
 * @method void setRetentionPeriod(?string $retentionPeriod)
 * @method string|null getToolId()
 * @method void setToolId(?string $toolId)
 * @method string|null getParamsDigest()
 * @method void setParamsDigest(?string $paramsDigest)
 * @method array|null getResultSummary()
 * @method void setResultSummary(?array $resultSummary)
 * @method string|null getFlowRun()
 * @method string|null getCause()
 * @method void setCause(?string $cause)
 * @method string|null getCauseRun()
 * @method int|null getId()
 * @method void setCauseRun(?string $causeRun)
 * @method void setFlowRun(?string $flowRun)
 * @method string|null getFlowNode()
 * @method void setFlowNode(?string $flowNode)
 * @method integer|null getFlowStep()
 * @method void setFlowStep(?int $flowStep)
 * @method string|null getPurpose()
 * @method void setPurpose(?string $purpose)
 * @method string|null getConsumer()
 * @method void setConsumer(?string $consumer)
 * @method string|null getTriggerObject()
 * @method void setTriggerObject(?string $triggerObject)
 * @method string|null getRuleDigest()
 * @method void setRuleDigest(?string $ruleDigest)
 * @method string|null getRuleVersion()
 * @method void setRuleVersion(?string $ruleVersion)
 * @method DateTime|null getOccurredAt()
 * @method void setOccurredAt(?DateTime $occurredAt)
 * @method string|null getCategory()
 * @method void setCategory(?string $category)
 * @method string|null getProcessingActivityId()
 * @method void setProcessingActivityId(?string $processingActivityId)
 * @method string|null getImportJobId()
 * @method void setImportJobId(?string $importJobId)
 * @method string|null getVersion()
 * @method void setVersion(?string $version)
 *
 * @psalm-suppress PossiblyUnusedMethod
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 *
 * @SuppressWarnings(PHPMD.TooManyFields) Domain entity requires many fields for complete audit trail data
 * @SuppressWarnings(PHPMD.LongVariable)
 */
class AuditTrail extends Entity implements JsonSerializable, AuditRecordInterface {
	use JsonFieldsTrait;
	use HydrateEmptyJsonAsNullTrait;

	/**
	 * Unique identifier for the audit trail entry
	 *
	 * @var string|null Unique identifier for the audit trail entry
	 */
	protected ?string $uuid = null;

	/**
	 * Schema ID associated with the audit trail entry
	 *
	 * @var integer|null Schema ID associated with the audit trail entry
	 */
	protected ?int $schema = null;

	/**
	 * Register ID associated with the audit trail entry
	 *
	 * @var integer|null Register ID associated with the audit trail entry
	 */
	protected ?int $register = null;

	/**
	 * Object ID associated with the audit trail entry
	 *
	 * @var integer|null Object ID associated with the audit trail entry
	 */
	protected ?int $object = null;

	/**
	 * Size of the log in byte
	 *
	 * @var integer|null
	 */
	protected ?int $size = null;

	/**
	 * UUID of the object associated with the audit trail entry
	 *
	 * @var string|null UUID of the object associated with the audit trail entry
	 */
	protected ?string $objectUuid = null;

	/**
	 * UUID of the register associated with the audit trail entry
	 *
	 * @var string|null UUID of the register associated with the audit trail entry
	 */
	protected ?string $registerUuid = null;

	/**
	 * UUID of the schema associated with the audit trail entry
	 *
	 * @var string|null UUID of the schema associated with the audit trail entry
	 */
	protected ?string $schemaUuid = null;

	/**
	 * Action performed in the audit trail entry
	 *
	 * @var string|null Action performed in the audit trail entry
	 */
	protected ?string $action = null;

	/**
	 * Changed data in the audit trail entry
	 *
	 * @var array|null Changed data in the audit trail entry
	 */
	protected ?array $changed = null;

	/**
	 * User ID associated with the audit trail entry
	 *
	 * @var string|null User ID associated with the audit trail entry
	 */
	protected ?string $user = null;

	/**
	 * Username associated with the audit trail entry
	 *
	 * @var string|null Username associated with the audit trail entry
	 */
	protected ?string $userName = null;

	/**
	 * Session ID associated with the audit trail entry
	 *
	 * @var string|null Session ID associated with the audit trail entry
	 */
	protected ?string $session = null;

	/**
	 * Request data associated with the audit trail entry
	 *
	 * @var string|null Request data associated with the audit trail entry
	 */
	protected ?string $request = null;

	/**
	 * IP address associated with the audit trail entry
	 *
	 * @var string|null IP address associated with the audit trail entry
	 */
	protected ?string $ipAddress = null;

	/**
	 * Version of the audit trail entry
	 *
	 * @var string|null Version of the audit trail entry
	 */
	protected ?string $version = null;

	/**
	 * Creation timestamp of the audit trail entry
	 *
	 * @var DateTime|null Creation timestamp of the audit trail entry
	 */
	protected ?DateTime $created = null;

	/**
	 * The unique identifier of the organization processing personal data
	 *
	 * This can be an OIN (Organisatie Identificatie Nummer), RSIN (Rechtspersonen en Samenwerkingsverbanden
	 * Informatienummer), KVK (Kamer van Koophandel) number, or any other official organization identifier.
	 *
	 * @var string|null The unique identifier of the organization processing personal data
	 */
	protected ?string $organisationId = null;

	/**
	 * The type of organization identifier used
	 *
	 * Common values include:
	 * - 'OIN': Organisatie Identificatie Nummer
	 * - 'RSIN': Rechtspersonen en Samenwerkingsverbanden Informatienummer
	 * - 'KVK': Kamer van Koophandel
	 * - 'OTHER': Other type of organization identifier
	 *
	 * @var string|null The type of organization identifier used
	 */
	protected ?string $organisationIdType = null;

	/**
	 * The Processing Activity ID that identifies the specific processing operation
	 *
	 * @var string|null The Processing Activity ID that identifies the specific processing operation
	 */
	protected ?string $processingActivityId = null;

	/**
	 * The URL where the processing activity is registered
	 *
	 * @var string|null The URL where the processing activity is registered
	 */
	protected ?string $processingActivityUrl = null;

	/**
	 * The unique identifier for this specific processing operation
	 *
	 * @var string|null The unique identifier for this specific processing operation
	 */
	protected ?string $processingId = null;

	/**
	 * The confidentiality level of the processed data
	 *
	 * @var string|null The confidentiality level of the processed data (e.g., 'public', 'internal', 'confidential')
	 */
	protected ?string $confidentiality = null;

	/**
	 * The retention period for the processed data in ISO 8601 duration format
	 *
	 * @var string|null The retention period for the processed data in ISO 8601 duration format
	 */
	protected ?string $retentionPeriod = null;

	/**
	 * The expiration timestamp for this audit trail entry
	 *
	 * When this timestamp is reached, the audit trail entry can be safely removed
	 * from the database during cleanup operations.
	 *
	 * @var DateTime|null The expiration timestamp for this audit trail entry
	 */
	protected ?DateTime $expires = null;

	/**
	 * SHA-256 hash of this entry chained to the previous entry
	 *
	 * @var string|null SHA-256 hash of this entry chained to the previous entry
	 */
	protected ?string $hash = null;

	/**
	 * SHA-256 hash of the previous audit trail entry in the chain
	 *
	 * @var string|null SHA-256 hash of the previous audit trail entry
	 */
	protected ?string $previousHash = null;

	/**
	 * When this row's payload was purged, leaving a chain tombstone.
	 *
	 * Retention purges used to HARD-delete rows. Because the chain is walked
	 * in id order and each hash covers the previous row's hash, removing a row
	 * mid-chain makes the next row fail verification — so a lawful purge and a
	 * tampering event produced the identical symptom (or#2265).
	 *
	 * A purge now blanks the payload columns and stamps this timestamp,
	 * keeping the row's `id`, `created`, `hash` and `previousHash`. The link
	 * survives, and {@see \OCA\OpenRegister\Service\AuditHashService::verifyChain()}
	 * can report the row as a declared tombstone rather than as a break.
	 *
	 * ⚠️ Deliberately ABSENT from {@see self::jsonSerialize()}, which is what
	 * `getCanonicalJson()` hashes. Adding a key to the canonical form would
	 * change the hash of every row ever written and invalidate the entire
	 * existing chain. The consequence is that this field is not itself
	 * covered by the hash — see the residual-limitation note on
	 * `verifyChain()`.
	 *
	 * @var DateTime|null Purge timestamp, or null while the row is intact.
	 */
	protected ?DateTime $purgedAt = null;

	/**
	 * Import-job tag attached to every `create` audit row generated
	 * during a bulk import. Powers the import-rollback contract: when
	 * a critical failure (or an explicit rollback request) hits, every
	 * object whose creation audit row carries this UUID can be
	 * soft-deleted as a unit. Null on rows produced by single-object
	 * writes outside of an import context.
	 *
	 * @var string|null UUID of the import job that produced this row.
	 */
	protected ?string $importJobId = null;

	/**
	 * The full namespaced MCP tool id this row records an invocation of
	 * (e.g. `pipelinq.lead.search`), when this row is an MCP tool-invocation
	 * audit entry (ADR-063 chain 2/3). Null on ordinary object-CRUD rows.
	 *
	 * @var string|null Namespaced MCP tool id.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-006 — Every invocation is audited)
	 */
	protected ?string $toolId = null;

	/**
	 * A digest (never the raw values) of the MCP tool invocation's
	 * arguments — a SHA-256 hex digest of their canonical JSON form.
	 * Deliberately excludes raw argument values so this immutable row never
	 * persists PII (ADR-063 chain 2/3, EU AI Act art.12/14).
	 *
	 * @var string|null SHA-256 hex digest of the invocation arguments.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-006 — A params digest, not raw params, is stored)
	 */
	protected ?string $paramsDigest = null;

	/**
	 * A small structured summary of an MCP tool invocation's outcome
	 * (e.g. object count / affected ids / `isError` + error class). Null on
	 * ordinary object-CRUD rows.
	 *
	 * @var array|null Result summary of an MCP tool invocation.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-006 — Every invocation is audited)
	 */
	protected ?array $resultSummary = null;

	/**
	 * The uuid of the flow run that was executing when this row was written.
	 *
	 * Set from the ambient run context rather than passed by the writing code,
	 * so a write made by an app that has never heard of flows is attributed
	 * exactly like a write made by the node itself. Null on every row written
	 * outside a run — and null is the ONLY way to say "no run", because a run
	 * uuid is never an empty string.
	 *
	 * Stored as a plain stamp with no foreign key: flow-run retention prunes
	 * runs, and an audit row is immutable, so a reference that could be
	 * invalidated by retention must not be one the reader depends on
	 * resolving.
	 *
	 * @var string|null Uuid of the attributing flow run.
	 */
	/**
	 * Why this write happened, from the closed vocabulary in {@see WriteCause}.
	 *
	 * NULLABLE and not back-filled: an entry written before the cause existed
	 * has none, and `person` would be a guess. A reader must tell "nobody
	 * recorded a cause" from "a person did this".
	 *
	 * @var string|null
	 */
	protected ?string $cause = null;

	/**
	 * The run this write belonged to, when the cause is one.
	 *
	 * Without it the cause is nearly useless: "an import did this" does not say
	 * WHICH import, and the eight hundred entries of one load are not reachable
	 * as a set.
	 *
	 * @var string|null
	 */
	protected ?string $causeRun = null;

	/**
	 * The flow run this write belonged to, when a flow caused it.
	 *
	 * @var string|null Run id of the attributing flow run.
	 */
	protected ?string $flowRun = null;

	/**
	 * The id, within the flow graph, of the node that was executing.
	 *
	 * @var string|null Node id of the attributing step.
	 */
	protected ?string $flowNode = null;

	/**
	 * The sequence number of the step that was executing.
	 *
	 * Steps are appended across a resume and never renumbered, so this orders
	 * a run's writes even when the run suspended and continued days later.
	 *
	 * @var integer|null Step sequence of the attributing step.
	 */
	protected ?int $flowStep = null;

	/**
	 * The administered purpose this row was written under.
	 *
	 * ⚠️ DELIBERATELY OUTSIDE the canonical JSON, exactly like `purgedAt`, and
	 * for exactly the same reason: any key added to jsonSerialize() changes the
	 * canonical form of every row ever written and invalidates the whole chain
	 * (ADR-003 Rule 4). This column is the INDEXED, COUNTABLE projection of the
	 * purpose. The SEALED copy lives in `resultSummary['purpose']`, which is
	 * inside the canonical JSON, so the value a row was written under is
	 * hash-protected and the column is the index over it. The two are written
	 * in one place ({@see \OCA\OpenRegister\Service\Audit\PurposeAttribution}),
	 * and a disagreement between them is detectable rather than invisible.
	 *
	 * @var string|null
	 */
	protected ?string $purpose = null;

	/**
	 * The registered consumer whose token made this write.
	 *
	 * ⚠️ DELIBERATELY OUTSIDE the canonical JSON, for the same reason `purpose`
	 * is and with the same consequence if that is forgotten: a key added to
	 * jsonSerialize() changes the canonical form of every row ever written and
	 * invalidates the whole chain (ADR-003 Rule 4). This column is the INDEXED
	 * projection that makes "everything this koppeling wrote last month" a
	 * lookup rather than a scan of the largest table in the app. The SEALED
	 * copy, with the token and its owner beside it, lives in
	 * `resultSummary['token']`, inside the canonical JSON. Both are written in
	 * one place ({@see \OCA\OpenRegister\Service\Audit\TokenAttribution}), and
	 * a disagreement between them is detectable rather than invisible.
	 *
	 * Null means no token made this write, which is the ordinary case for a
	 * person clicking in the interface. It never means the token was unknown.
	 *
	 * @var string|null
	 */
	protected ?string $consumer = null;

	/**
	 * The uuid of the object whose delete caused this entry, for a cascade
	 * delete, a cleared reference or a defaulted reference.
	 *
	 * A projection of `changed` (the cascade context's or the integrity entry's
	 * `triggerObject`), written in the same insert so the dependants of a delete
	 * are one indexed lookup instead of a scan of the JSON column. It is NOT in
	 * the sealed form: `changed` already carries the value and is sealed, so no
	 * chain is re-sealed and no stored hash changes (openregister ADR-003).
	 * Null on every other entry and on rows written before the column existed.
	 *
	 * @var string|null
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-cascade-evidence-is-findable-and-lasts-as-long-as-the-recovery-window
	 */
	protected ?string $triggerObject = null;

	/**
	 * The SHA-256 of the canonical JSON of the read rule that let the reader see the object.
	 *
	 * Set on a `read` entry only, and only when a rule mediated the read; null for an
	 * administrator, the object's owner, a schema without read rules, and every entry
	 * written before the column existed. Sealed when set; left out of the sealed form
	 * when null, so older entries hash exactly as they did.
	 *
	 * @var string|null
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	protected ?string $ruleDigest = null;

	/**
	 * The schema version the rule in {@see $ruleDigest} belonged to.
	 *
	 * @var string|null
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	protected ?string $ruleVersion = null;

	/**
	 * The moment the recorded change originally happened, for an entry a
	 * historic register import brought in from a row's `@self.history`.
	 *
	 * `created` keeps the write moment, so the chain's write order and the
	 * retention clock are unchanged; this field says when the change itself
	 * happened. Null on every entry written live. Sealed only when set
	 * ({@see AuditTrailFieldTypes::SEALED_WHEN_SET}), so existing
	 * rows canonicalise exactly as before.
	 *
	 * @var DateTime|null
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/audit-trail-immutable/spec.md#requirement-an-audit-row-records-when-the-change-happened-apart-from-when-it-was-written
	 */
	protected ?DateTime $occurredAt = null;

	/**
	 * Which history the row belongs to: `domain` or `administrative`
	 * ({@see \OCA\OpenRegister\Kernel\Contracts\AuditCategory}).
	 *
	 * ⚠️ DELIBERATELY OUTSIDE the canonical JSON, like `purpose` and
	 * `consumer`: it is derived from the sealed `action`, and adding it to
	 * jsonSerialize() would change the canonical form of every row ever
	 * written. The migration backfills it by action without touching the
	 * chain (history-schema-and-settings-edits-audited, REQ-HSA-011).
	 *
	 * @var string|null
	 */
	protected ?string $category = null;

	/**
	 * Constructor for the AuditTrail class
	 *
	 * Sets up field types for all properties
	 */
	public function __construct() {
		foreach (AuditTrailFieldTypes::types() as $fieldName => $type) {
			$this->addType(fieldName: $fieldName, type: $type);
		}
	}//end __construct()

	/**
	 * Whether this row is a purge tombstone rather than an intact audit record.
	 *
	 * @return bool True when the payload has been purged under a retention policy.
	 */
	public function isPurged(): bool {
		return $this->purgedAt !== null;
	}//end isPurged()

	/**
	 * Get the changed data
	 *
	 * @return array The changed data or empty array if null
	 */
	public function getChanged(): array {
		return ($this->changed ?? []);
	}//end getChanged()

	/**
	 * Convert entity to JSON serializable array
	 *
	 * Prepares the entity data for JSON serialization
	 *
	 * @return (array|int|null|string)[] Array of serializable entity data
	 *
	 * @psalm-return array{
	 *     id: int,
	 *     uuid: null|string,
	 *     schema: int|null,
	 *     register: int|null,
	 *     object: int|null,
	 *     objectUuid: null|string,
	 *     registerUuid: null|string,
	 *     schemaUuid: null|string,
	 *     action: null|string,
	 *     changed: array|null,
	 *     user: null|string,
	 *     userName: null|string,
	 *     session: null|string,
	 *     request: null|string,
	 *     ipAddress: null|string,
	 *     version: null|string,
	 *     created: null|string,
	 *     organisationId: null|string,
	 *     organisationIdType: null|string,
	 *     processingActivityId: null|string,
	 *     processingActivityUrl: null|string,
	 *     processingId: null|string,
	 *     confidentiality: null|string,
	 *     retentionPeriod: null|string,
	 *     size: int|null,
	 *     expires: null|string,
	 *     hash: null|string,
	 *     previousHash: null|string,
	 *     toolId: null|string,
	 *     paramsDigest: null|string,
	 *     resultSummary: array|null,
	 *     cause: null|string,
 *     causeRun: null|string,
 *     flowRun: null|string,
	 *     flowNode: null|string,
	 *     flowStep: int|null
	 * }
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return (new AuditTrailSealedForm())->serialise(values: get_object_vars($this));
	}//end jsonSerialize()

	/**
	 * String representation of the audit trail
	 *
	 * This magic method is required for proper entity handling in Nextcloud
	 * when the framework needs to convert the object to a string.
	 *
	 * @return string String representation of the audit trail
	 */
	public function __toString(): string {
		if ($this->isFilled(value: $this->uuid) === true) {
			return (string) $this->uuid;
		}

		if ($this->isFilled(value: $this->action) === true) {
			return 'Audit: ' . $this->action;
		}

		if ($this->id !== null) {
			return 'AuditTrail #' . $this->id;
		}

		return 'Audit Trail';
	}//end __toString()

	/**
	 * Stamp the register and schema of the object the row is about.
	 *
	 * An object keeps its register and schema ids as strings; the row stores them as integers.
	 *
	 * @param string|null $register The object's register id.
	 * @param string|null $schema   The object's schema id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function stampObjectScope(?string $register, ?string $schema): void {
		$this->setRegister(self::columnId(id: $register));
		$this->setSchema(self::columnId(id: $schema));
	}//end stampObjectScope()

	/**
	 * An object's string id as the integer the row's column holds, null stays null.
	 *
	 * @param string|null $id The id.
	 *
	 * @return int|null
	 */
	private static function columnId(?string $id): ?int {
		if ($id === null) {
			return null;
		}

		return (int) $id;
	}//end columnId()

	/**
	 * Whether a string field holds a non-empty value.
	 *
	 * @param string|null $value The value.
	 *
	 * @return bool
	 */
	private function isFilled(string|null $value): bool {
		return $value !== null && $value !== '';
	}//end isFilled()
}//end class
