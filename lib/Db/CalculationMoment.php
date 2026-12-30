<?php

/**
 * One armed moment: when a temporal value of one object crosses.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use DateTimeInterface;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A row of `openregister_calculation_moments` (design D-4).
 *
 * @method string getObjectUuid()
 * @method void setObjectUuid(string $objectUuid)
 * @method int getRegisterId()
 * @method void setRegisterId(int $registerId)
 * @method int getSchemaId()
 * @method void setSchemaId(int $schemaId)
 * @method string getSubject()
 * @method void setSubject(string $subject)
 * @method DateTime getDueAt()
 * @method void setDueAt(DateTime $dueAt)
 * @method DateTime getArmedAt()
 * @method void setArmedAt(DateTime $armedAt)
 *
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
class CalculationMoment extends Entity {

	/**
	 * The subject prefix of a materialised calculation.
	 */
	public const CALCULATION = 'calc:';

	/**
	 * The subject prefix of a `calculatedChange` notification rule.
	 */
	public const RULE = 'rule:';

	/**
	 * The object whose value crosses.
	 *
	 * @var string|null
	 */
	protected ?string $objectUuid = null;

	/**
	 * The object's register.
	 *
	 * @var integer|null
	 */
	protected ?int $registerId = null;

	/**
	 * The object's schema.
	 *
	 * @var integer|null
	 */
	protected ?int $schemaId = null;

	/**
	 * `calc:<name>` or `rule:<key>`.
	 *
	 * @var string|null
	 */
	protected ?string $subject = null;

	/**
	 * When the value crosses (UTC).
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $dueAt = null;

	/**
	 * When the moment was armed.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $armedAt = null;

	/**
	 * Declare the column types.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function __construct() {
		$this->addType(fieldName: 'objectUuid', type: Types::STRING);
		$this->addType(fieldName: 'registerId', type: Types::INTEGER);
		$this->addType(fieldName: 'schemaId', type: Types::INTEGER);
		$this->addType(fieldName: 'subject', type: Types::STRING);
		$this->addType(fieldName: 'dueAt', type: Types::DATETIME);
		$this->addType(fieldName: 'armedAt', type: Types::DATETIME);
	}//end __construct()

	/**
	 * This moment about one subject of one object, with the object's uuid, register and schema; not yet due.
	 *
	 * @param ObjectEntity $object  The object.
	 * @param string       $subject `calc:<name>` or `rule:<key>`.
	 *
	 * @return self This moment.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function about(ObjectEntity $object, string $subject): self {
		$this->setObjectUuid((string) $object->getUuid());
		$this->setRegisterId((int) $object->getRegister());
		$this->setSchemaId((int) $object->getSchema());
		$this->setSubject($subject);

		return $this;
	}//end about()

	/**
	 * This moment due at an instant, stored in UTC.
	 *
	 * @param DateTimeInterface $dueAt When the value crosses.
	 *
	 * @return self This moment.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function at(DateTimeInterface $dueAt): self {
		// A DateTime built from a Unix timestamp is in UTC.
		$this->setDueAt(new DateTime('@' . $dueAt->getTimestamp()));

		return $this;
	}//end at()

	/**
	 * Whether this moment re-saves a materialised calculation (rather than dispatching a rule).
	 *
	 * @return bool True for a `calc:` subject.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function isCalculation(): bool {
		return str_starts_with((string) $this->subject, self::CALCULATION);
	}//end isCalculation()

	/**
	 * The calculation name or rule key, without its prefix.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function subjectName(): string {
		$subject = (string) $this->subject;
		$colon   = strpos($subject, ':');

		if ($colon === false) {
			return $subject;
		}

		return substr($subject, $colon + 1);
	}//end subjectName()
}//end class
