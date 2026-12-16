<?php

/**
 * EntityRelation links detected entities to specific chunks with context.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use JsonSerializable;
use OCA\OpenRegister\Db\EntityRelation\EntityRelationFieldTypes;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCP\AppFramework\Db\Entity;

/**
 * Class EntityRelation
 *
 * @method int getEntityId()
 * @method void setEntityId(int $entityId)
 * @method int getChunkId()
 * @method void setChunkId(int $chunkId)
 * @method string|null getRole()
 * @method void setRole(?string $role)
 * @method int|null getFileId()
 * @method void setFileId(?int $fileId)
 * @method int|null getObjectId()
 * @method void setObjectId(?int $objectId)
 * @method int|null getEmailId()
 * @method void setEmailId(?int $emailId)
 * @method string|null getRegisterId()
 * @method void setRegisterId(?string $registerId)
 * @method string|null getSchemaId()
 * @method void setSchemaId(?string $schemaId)
 * @method string|null getObjectUuid()
 * @method void setObjectUuid(?string $objectUuid)
 * @method int getPositionStart()
 * @method void setPositionStart(int $positionStart)
 * @method int getPositionEnd()
 * @method void setPositionEnd(int $positionEnd)
 * @method float getConfidence()
 * @method void setConfidence(float $confidence)
 * @method string getDetectionMethod()
 * @method void setDetectionMethod(string $detectionMethod)
 * @method string|null getContext()
 * @method void setContext(?string $context)
 * @method bool getAnonymized()
 * @method void setAnonymized(bool $anonymized)
 * @method string|null getAnonymizedValue()
 * @method void setAnonymizedValue(?string $anonymizedValue)
 * @method array|null getBases()
 * @method void setBases(?array $bases)
 * @method bool getSkipAnonymization()
 * @method void setSkipAnonymization(bool $skipAnonymization)
 * @method int|null getPage()
 * @method void setPage(?int $page)
 * @method array|null getBox()
 * @method void setBox(?array $box)
 * @method string|null getCapacity()
 * @method void setCapacity(?string $capacity)
 * @method string|null getCapacitySource()
 * @method void setCapacitySource(?string $capacitySource)
 * @method string|null getCapacityApplied()
 * @method void setCapacityApplied(?string $capacityApplied)
 * @method string|null getCapacityConfirmedBy()
 * @method void setCapacityConfirmedBy(?string $capacityConfirmedBy)
 * @method DateTime|null getCapacityConfirmedAt()
 * @method void setCapacityConfirmedAt(?DateTime $capacityConfirmedAt)
 * @method string|null getPersonMatch()
 * @method void setPersonMatch(?string $personMatch)
 * @method bool|null getUncertain()
 * @method void setUncertain(?bool $uncertain)
 * @method string|null getPolicyMatch()
 * @method void setPolicyMatch(?string $policyMatch)
 * @method string|null getArchiveMember()
 * @method void setArchiveMember(?string $archiveMember)
 * @method string|null getDecisionUuid()
 * @method void setDecisionUuid(?string $decisionUuid)
 * @method string getRedactionDecision()
 * @method void setRedactionDecision(string $redactionDecision)
 * @method string|null getDecidedBy()
 * @method void setDecidedBy(?string $decidedBy)
 * @method DateTime|null getDecidedAt()
 * @method void setDecidedAt(?DateTime $decidedAt)
 * @method DateTime getCreatedAt()
 * @method void setCreatedAt(DateTime $createdAt)
 *
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 *
 * @SuppressWarnings(PHPMD.TooManyFields)
 */
class EntityRelation extends Entity implements JsonSerializable, EntityRelationInterface {

	/**
	 * Nobody decided yet.
	 */
	public const DECISION_UNDECIDED = 'undecided';

	/**
	 * The value is redacted.
	 */
	public const DECISION_REDACT = 'redact';

	/**
	 * The value is released.
	 */
	public const DECISION_RELEASE = 'release';

	/**
	 * Every redaction decision.
	 *
	 * @var list<string>
	 */
	public const DECISIONS = [self::DECISION_UNDECIDED, self::DECISION_REDACT, self::DECISION_RELEASE];


	/**
	 * Entity ID.
	 *
	 * @var integer|null
	 */
	protected ?int $entityId = null;

	/**
	 * Chunk ID.
	 *
	 * @var integer|null
	 */
	protected ?int $chunkId = null;

	/**
	 * Role.
	 *
	 * @var string|null
	 */
	protected ?string $role = null;

	/**
	 * File ID.
	 *
	 * @var integer|null
	 */
	protected ?int $fileId = null;

	/**
	 * Object ID.
	 *
	 * @var integer|null
	 */
	protected ?int $objectId = null;

	/**
	 * Email ID.
	 *
	 * @var integer|null
	 */
	protected ?int $emailId = null;

	/**
	 * Register identifier (uuid or slug) for object-source relations.
	 *
	 * Disambiguates the magic-table this relation's `object_id`
	 * points at — magic-table id sequences are scoped per-table, so
	 * the int alone can collide. Nullable for backwards compatibility
	 * with relations created before the disambiguation columns landed.
	 *
	 * @var string|null
	 */
	protected ?string $registerId = null;

	/**
	 * Schema identifier (uuid or slug) for object-source relations.
	 *
	 * @var string|null
	 */
	protected ?string $schemaId = null;

	/**
	 * Object uuid for object-source relations.
	 *
	 * Globally unique across all magic-tables — preferred over the int
	 * `object_id` for downstream lookups (DSAR, retention enforcement).
	 *
	 * @var string|null
	 */
	protected ?string $objectUuid = null;

	/**
	 * Position start.
	 *
	 * @var integer
	 */
	protected int $positionStart = 0;

	/**
	 * Position end.
	 *
	 * @var integer
	 */
	protected int $positionEnd = 0;

	/**
	 * Confidence.
	 *
	 * @var float
	 */
	protected float $confidence = 0.0;

	/**
	 * Detection method.
	 *
	 * @var string|null
	 */
	protected ?string $detectionMethod = null;

	/**
	 * Context.
	 *
	 * @var string|null
	 */
	protected ?string $context = null;

	/**
	 * Anonymized flag.
	 *
	 * @var boolean
	 */
	protected bool $anonymized = false;

	/**
	 * Anonymized value.
	 *
	 * @var string|null
	 */
	protected ?string $anonymizedValue = null;

	/**
	 * Legal bases (grondslagen) under which the entity is being redacted.
	 *
	 * Array of UUID-shaped strings referencing `base` schema objects in a
	 * consumer app's register (DocuDesk's `dossier` register is the first
	 * consumer; see the `entity-relation-grondslagen` change). OpenRegister
	 * does NOT validate that the UUIDs resolve — vocabulary ownership lies
	 * with the consumer app. Set via `EntityRelationMapper::updateDecisionMetadata`
	 * (and its HTTP surface `PATCH /api/entity-relations/{id}`); audit-traced.
	 *
	 * @var array|null
	 */
	protected ?array $bases = null;

	/**
	 * Operator decision: skip this occurrence from the anonymise pass.
	 *
	 * When `true`, `EntityRelationMapper::markAsAnonymizedWithPlaceholders` excludes this row
	 * from the file-scoped flip, the redaction text-replacement skips it, and
	 * the row retains `anonymized = false`. Set via the same audited
	 * `updateDecisionMetadata` write path as `bases`.
	 *
	 * @var boolean
	 */
	protected bool $skipAnonymization = false;

	/**
	 * The uuid of this occurrence's current decision, or null while undecided.
	 *
	 * The decision is its own object (`openregister_decisions`): who decided,
	 * when, the verdict and a note. The relation only links it (decision 197).
	 *
	 * @var string|null
	 */
	protected ?string $decisionUuid = null;

	/**
	 * The page an image region sits on, null for text or a standalone image.
	 *
	 * @var integer|null
	 */
	protected ?int $page = null;

	/**
	 * The image region `{x, y, w, h}`, each 0..1 relative to the image; null for a text-only finding.
	 *
	 * @var array|null
	 */
	protected ?array $box = null;

	/**
	 * The capacity suggested for a detected person (public-office, professional, private, unknown); null when not a person.
	 *
	 * @var string|null
	 */
	protected ?string $capacity = null;

	/**
	 * Where the suggested capacity came from (officials-register, role-words, none).
	 *
	 * @var string|null
	 */
	protected ?string $capacitySource = null;

	/**
	 * The capacity a reviewer confirmed; null while the suggestion is unconfirmed.
	 *
	 * @var string|null
	 */
	protected ?string $capacityApplied = null;

	/**
	 * The user id of the reviewer who confirmed the capacity.
	 *
	 * @var string|null
	 */
	protected ?string $capacityConfirmedBy = null;

	/**
	 * When the capacity was confirmed.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $capacityConfirmedAt = null;

	/**
	 * The persons register a detected person matched (its label, never a record id); null when none matched (REQ-DKP-003).
	 *
	 * @var string|null
	 */
	protected ?string $personMatch = null;

	/**
	 * Whether a detected person also reads as a street or place name (REQ-DKP-003); the occurrence is kept for the reviewer.
	 *
	 * @var boolean|null
	 */
	protected ?bool $uncertain = null;

	/**
	 * The uuid of the term rule that pre-set the decision (the lowest uuid of the winning list), null when none matched (REQ-RPD-001).
	 *
	 * @var string|null
	 */
	protected ?string $policyMatch = null;

	/**
	 * The path of the archive member the entity was found in, null outside an archive.
	 *
	 * Copied from the chunk's `positionReference.member` when the relation is stored,
	 * so a relation names the file inside a zip without a join to its chunk.
	 *
	 * @var string|null
	 */
	protected ?string $archiveMember = null;

	/**
	 * Created at timestamp.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $createdAt = null;

	/**
	 * The redaction decision: `undecided`, `redact` or `release` (PATCH key `decision`).
	 *
	 * @var string
	 */
	protected string $redactionDecision = self::DECISION_UNDECIDED;

	/**
	 * The UID of the person who took the redaction decision, null when nobody did.
	 *
	 * @var string|null
	 */
	protected ?string $decidedBy = null;

	/**
	 * When the redaction decision was taken.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $decidedAt = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		foreach (EntityRelationFieldTypes::TYPES as $fieldName => $type) {
			$this->addType(fieldName: $fieldName, type: $type);
		}
	}//end __construct()

	/**
	 * JSON serialization.
	 *
	 * @return array<string, mixed>
	 *
	 * @psalm-return array{id: int, entityId: int|null, chunkId: int|null,
	 *     role: null|string, fileId: int|null, objectId: int|null,
	 *     emailId: int|null, registerId: null|string, schemaId: null|string,
	 *     objectUuid: null|string, positionStart: int, positionEnd: int,
	 *     confidence: float, detectionMethod: null|string,
	 *     context: null|string, anonymized: bool,
	 *     anonymizedValue: null|string, bases: array|null,
	 *     skipAnonymization: bool, decision: null|string,
	 *     page: int|null, box: array|null, archiveMember: null|string,
 *     policyMatch: null|string,
 *     createdAt: null|string, redactionDecision: string,
 *     decidedBy: null|string, decidedAt: null|string}
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return (new TypedFieldsJson())->renamed(
			json: (new TypedFieldsJson())->serialise(fieldTypes: $this->getFieldTypes(), values: get_object_vars($this)),
			names: ['decisionUuid' => 'decision']
		);
	}//end jsonSerialize()
}//end class
