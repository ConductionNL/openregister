<?php

/**
 * SchemaChangelog entity — one classified entry per schema-version change.
 *
 * Records, for each schema definition update, the resulting version, the
 * change classification (`compatible` | `breaking`), the typed change list
 * (from {@see \OCA\OpenRegister\Service\Schema\SchemaDiffService}), the
 * acting user, and — when the change was breaking — the acknowledging
 * actor and timestamp. The changelog is written in the same transaction as
 * the schema update so version and changelog can never drift.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use JsonSerializable;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogEntryInterface;
use OCP\AppFramework\Db\Entity;

/**
 * Class SchemaChangelog
 *
 * @method void setSchemaId(int $schemaId)
 * @method void setVersion(?string $version)
 * @method string|null getClassification()
 * @method void setClassification(?string $classification)
 * @method array|null getChanges()
 * @method void setChanges(?array $changes)
 * @method string|null getActor()
 * @method void setActor(?string $actor)
 * @method string|null getAcknowledgedBy()
 * @method void setAcknowledgedBy(?string $acknowledgedBy)
 * @method DateTime|null getAcknowledgedAt()
 * @method void setAcknowledgedAt(?DateTime $acknowledgedAt)
 * @method int|null getNoticeSentTo()
 * @method void setNoticeSentTo(?int $noticeSentTo)
 * @method DateTime|null getNoticeSentAt()
 * @method void setNoticeSentAt(?DateTime $noticeSentAt)
 * @method void setCreated(?DateTime $created)
 *
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 */
class SchemaChangelog extends Entity implements JsonSerializable, SchemaChangelogEntryInterface {
	use JsonFieldsTrait;
	use HydrateEmptyJsonAsNullTrait;
	use TypedFieldsJsonTrait;

	/**
	 * The schema this changelog entry belongs to.
	 *
	 * @var integer|null
	 */
	protected ?int $schemaId = null;

	/**
	 * The resulting schema version for this change.
	 *
	 * @var string|null
	 */
	protected ?string $version = null;

	/**
	 * The change classification (compatible | breaking | none).
	 *
	 * @var string|null
	 */
	protected ?string $classification = null;

	/**
	 * The typed change list.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	protected ?array $changes = null;

	/**
	 * The acting user id.
	 *
	 * @var string|null
	 */
	protected ?string $actor = null;

	/**
	 * The user who acknowledged a breaking change.
	 *
	 * @var string|null
	 */
	protected ?string $acknowledgedBy = null;

	/**
	 * When the breaking change was acknowledged.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $acknowledgedAt = null;

	/**
	 * How many people the breaking-change notice told, once it was sent.
	 *
	 * @var integer|null
	 */
	protected ?int $noticeSentTo = null;

	/**
	 * When the breaking-change notice was sent.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $noticeSentAt = null;

	/**
	 * Creation timestamp.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $created = null;

	/**
	 * Constructor — registers field types for hydration.
	 */
	public function __construct() {
		$this->addType(fieldName: 'schemaId', type: 'integer');
		$this->addType(fieldName: 'version', type: 'string');
		$this->addType(fieldName: 'classification', type: 'string');
		$this->addType(fieldName: 'changes', type: 'json');
		$this->addType(fieldName: 'actor', type: 'string');
		$this->addType(fieldName: 'acknowledgedBy', type: 'string');
		$this->addType(fieldName: 'acknowledgedAt', type: 'datetime');
		$this->addType(fieldName: 'noticeSentTo', type: 'integer');
		$this->addType(fieldName: 'noticeSentAt', type: 'datetime');
		$this->addType(fieldName: 'created', type: 'datetime');

	}//end __construct()

	/**
	 * The schema this entry belongs to.
	 *
	 * @return int|null The schema id.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	#[\Override]
	public function getSchemaId(): ?int {
		return $this->schemaId;
	}//end getSchemaId()

	/**
	 * The schema version the change produced.
	 *
	 * @return string|null The version.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	#[\Override]
	public function getVersion(): ?string {
		return $this->version;
	}//end getVersion()

	/**
	 * When the change was recorded.
	 *
	 * @return DateTime|null The moment.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	#[\Override]
	public function getCreated(): ?DateTime {
		return $this->created;
	}//end getCreated()

	/**
	 * The serialised values that differ from the stored ones, by field name.
	 *
	 * @return array<string, mixed>
	 */
	protected function jsonOverrides(): array {
		return [
			'changes' => ($this->changes ?? []),
		];
	}//end jsonOverrides()
}//end class
