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
use DateTimeZone;

/**
 * A calculation moment, stored as a FlowTimer row with purpose `moment` (design D-4).
 *
 * The object is the timer's subject, the moment's subject (`calc:<name>` or
 * `rule:<key>`) is its node id, and the instant is its fire moment. It carries
 * no calendar and no legal effect.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
final class CalculationMoment {

	/**
	 * Subject prefix of a materialised step calculation.
	 */
	public const CALCULATION = 'calc:';

	/**
	 * Subject prefix of a `calculatedChange` rule.
	 */
	public const RULE = 'rule:';

	/**
	 * The timer row's uuid, once stored.
	 *
	 * @var string|null
	 */
	private ?string $id = null;

	/**
	 * The object's uuid.
	 *
	 * @var string
	 */
	private string $objectUuid = '';

	/**
	 * The object's register id.
	 *
	 * @var integer
	 */
	private int $registerId = 0;

	/**
	 * The object's schema id.
	 *
	 * @var integer
	 */
	private int $schemaId = 0;

	/**
	 * `calc:<name>` or `rule:<key>`.
	 *
	 * @var string
	 */
	private string $subject = '';

	/**
	 * The crossing instant, in UTC.
	 *
	 * @var DateTime|null
	 */
	private ?DateTime $dueAt = null;

	/**
	 * The moment stored in a timer row.
	 *
	 * @param FlowTimer $timer A timer row with purpose `moment`.
	 *
	 * @return self The moment.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public static function fromTimer(FlowTimer $timer): self {
		$metadata = (array) ($timer->getMetadata() ?? []);
		$moment   = new self();
		$moment->setId($timer->getUuid());
		$moment->setObjectUuid((string) $timer->getSubjectUuid());
		$moment->setRegisterId((int) ($metadata['registerId'] ?? 0));
		$moment->setSchemaId((int) ($metadata['schemaId'] ?? 0));
		$moment->setSubject((string) $timer->getNodeId());
		if ($timer->getFireAt() !== null) {
			$moment->at(dueAt: $timer->getFireAt());
		}

		return $moment;
	}//end fromTimer()

	/**
	 * This moment as an unsaved timer row: no calendar, no ladder, no legal effect.
	 *
	 * @param string            $uuid    The new row's uuid.
	 * @param DateTimeInterface $armedAt When it is armed.
	 *
	 * @return FlowTimer The row to insert.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function toTimer(string $uuid, DateTimeInterface $armedAt): FlowTimer {
		$armed = new DateTime('@' . $armedAt->getTimestamp());
		$timer = new FlowTimer();
		$timer->setUuid($uuid);
		$timer->setTitle('Calculation moment ' . $this->subject);
		$timer->setPurpose(FlowTimer::PURPOSE_MOMENT);
		$timer->setLegalEffect(FlowTimer::LEGAL_NONE);
		$timer->setState(FlowTimer::STATE_ARMED);
		$timer->setAnchorAt($armed);
		$timer->setRunningSince($armed);
		$timer->setFireAt($this->dueAt);

		return $this->pointTimer(timer: $timer);
	}//end toTimer()

	/**
	 * Point a timer row at this moment's object and subject.
	 *
	 * @param FlowTimer $timer The row to point.
	 *
	 * @return FlowTimer The same row.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	private function pointTimer(FlowTimer $timer): FlowTimer {
		$timer->setSubjectType('object');
		$timer->setSubjectUuid($this->objectUuid);
		$timer->setNodeId($this->subject);
		$timer->setAppId('openregister');
		$timer->setMetadata(['registerId' => $this->registerId, 'schemaId' => $this->schemaId]);

		return $timer;
	}//end pointTimer()

	/**
	 * Point this moment at a subject of an object.
	 *
	 * @param ObjectEntity $object  The saved object.
	 * @param string       $subject `calc:<name>` or `rule:<key>`.
	 *
	 * @return self This moment.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function about(ObjectEntity $object, string $subject): self {
		$this->setObjectUuid(objectUuid: (string) $object->getUuid());
		$this->setRegisterId(registerId: (int) $object->getRegister());
		$this->setSchemaId(schemaId: (int) $object->getSchema());
		$this->setSubject(subject: $subject);

		return $this;
	}//end about()

	/**
	 * Set the crossing instant, kept in UTC.
	 *
	 * @param DateTimeInterface $dueAt The instant.
	 *
	 * @return self This moment.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function at(DateTimeInterface $dueAt): self {
		// A DateTime built from a Unix timestamp is in UTC.
		$this->setDueAt(dueAt: new DateTime('@' . $dueAt->getTimestamp()));

		return $this;
	}//end at()

	/**
	 * Whether the moment is for a materialised calculation rather than a rule.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function isCalculation(): bool {
		return str_starts_with($this->subject, self::CALCULATION);
	}//end isCalculation()

	/**
	 * The calculation name or rule key without its prefix.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function subjectName(): string {
		$colon = strpos($this->subject, ':');
		if ($colon === false) {
			return $this->subject;
		}

		return substr($this->subject, $colon + 1);
	}//end subjectName()

	/**
	 * @return string|null The timer row's uuid, once stored.
	 */
	public function getId(): ?string {
		return $this->id;
	}//end getId()

	/**
	 * @param string|int|null $id The timer row's uuid.
	 *
	 * @return void
	 */
	public function setId(string|int|null $id): void {
		if ($id === null) {
			$this->id = null;
			return;
		}

		$this->id = (string) $id;
	}//end setId()

	/**
	 * @return string The object's uuid.
	 */
	public function getObjectUuid(): string {
		return $this->objectUuid;
	}//end getObjectUuid()

	/**
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return void
	 */
	public function setObjectUuid(string $objectUuid): void {
		$this->objectUuid = $objectUuid;
	}//end setObjectUuid()

	/**
	 * @return integer The register id.
	 */
	public function getRegisterId(): int {
		return $this->registerId;
	}//end getRegisterId()

	/**
	 * @param integer $registerId The register id.
	 *
	 * @return void
	 */
	public function setRegisterId(int $registerId): void {
		$this->registerId = $registerId;
	}//end setRegisterId()

	/**
	 * @return integer The schema id.
	 */
	public function getSchemaId(): int {
		return $this->schemaId;
	}//end getSchemaId()

	/**
	 * @param integer $schemaId The schema id.
	 *
	 * @return void
	 */
	public function setSchemaId(int $schemaId): void {
		$this->schemaId = $schemaId;
	}//end setSchemaId()

	/**
	 * @return string `calc:<name>` or `rule:<key>`.
	 */
	public function getSubject(): string {
		return $this->subject;
	}//end getSubject()

	/**
	 * @param string $subject `calc:<name>` or `rule:<key>`.
	 *
	 * @return void
	 */
	public function setSubject(string $subject): void {
		$this->subject = $subject;
	}//end setSubject()

	/**
	 * @return DateTime|null The crossing instant, in UTC.
	 */
	public function getDueAt(): ?DateTime {
		return $this->dueAt;
	}//end getDueAt()

	/**
	 * @param DateTime $dueAt The crossing instant.
	 *
	 * @return void
	 */
	public function setDueAt(DateTime $dueAt): void {
		$this->dueAt = (clone $dueAt)->setTimezone(new DateTimeZone('UTC'));
	}//end setDueAt()
}//end class
