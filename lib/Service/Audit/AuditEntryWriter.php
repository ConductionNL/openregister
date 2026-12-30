<?php

/**
 * Writes the audit entries Core hands over as sealed audit trail rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ObjectAuditLineInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditActor;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditChange;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PlacedAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\SystemAuditLineInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Turns each entry into an audit trail row and inserts them through the mapper, which seals them.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
final class AuditEntryWriter implements AuditEntryWriterInterface, SystemAuditLineInterface, ObjectAuditLineInterface {

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $mapper The trail, which owns the hash chain.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * Write the entries, in order; a database failure is thrown.
	 *
	 * @param list<AuditEntry|PlacedAuditEntry> $entries The entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	#[\Override]
	public function writeAuditEntries(array $entries): void {
		$this->mapper->insertAuditTrails(entries: array_map(self::rowFor(...), $entries));
	}//end writeAuditEntries()

	/**
	 * Write one audit line by the system, dated now.
	 *
	 * @param string               $action   What happened.
	 * @param string               $userName The display name the line carries.
	 * @param array<string, mixed> $changed  What changed.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard symfony/uid factory.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	#[\Override]
	public function recordSystemLine(string $action, string $userName, array $changed): void {
		$this->writeAuditEntries(
			entries: [
				new AuditEntry(
					uuid: Uuid::v4()->toRfc4122(),
					change: new AuditChange(action: $action, changed: $changed, created: new DateTimeImmutable()),
					actor: new AuditActor(user: 'system', userName: $userName),
				),
			]
		);
	}//end recordSystemLine()

	/**
	 * Write one audit line on an object, by the given user, dated now.
	 *
	 * The row is built, given the object's retention expiry and inserted
	 * through the mapper, in that order; a database failure is thrown.
	 *
	 * @param ObjectEntity         $object  The object the line is on.
	 * @param string               $action  What happened.
	 * @param string               $user    The user the line names.
	 * @param array<string, mixed> $changed What changed.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard symfony/uid factory.
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	#[\Override]
	public function recordObjectLine(ObjectEntity $object, string $action, string $user, array $changed): void {
		$row = new AuditTrail();
		$row->setUuid((string)Uuid::v4());
		$row->setObject($object->getId());
		$row->setObjectUuid($object->getUuid());
		$row->setRegister((int)$object->getRegister());
		$row->setSchema((int)$object->getSchema());
		$row->setAction($action);
		$row->setUser($user);
		$row->setCreated(new DateTime());
		$row->setChanged($changed);
		$this->mapper->applyRetentionExpiry(auditTrail: $row, objectEntity: $object);
		$this->mapper->insert($row);
	}//end recordObjectLine()

	/**
	 * The unsealed row for one entry.
	 *
	 * @param AuditEntry|PlacedAuditEntry $entry The entry.
	 *
	 * @return AuditTrail The row.
	 */
	private static function rowFor(AuditEntry|PlacedAuditEntry $entry): AuditTrail {
		if ($entry instanceof PlacedAuditEntry) {
			return self::placedRowFor(placed: $entry);
		}

		$row = new AuditTrail();
		$row->setUuid($entry->uuid);
		$row->setAction($entry->change->action);
		$row->setUser($entry->actor->user);
		$row->setUserName($entry->actor->userName);
		$row->setChanged($entry->change->changed);
		$row->setCreated(DateTime::createFromInterface($entry->change->created));
		self::fileUnder(row: $row, entry: $entry);

		return $row;
	}//end rowFor()

	/**
	 * File a row under its object and organisation when the entry names them, and under its flow hop.
	 *
	 * @param AuditTrail $row   The row being built.
	 * @param AuditEntry $entry The entry.
	 *
	 * @return void
	 */
	private static function fileUnder(AuditTrail $row, AuditEntry $entry): void {
		if ($entry->change->objectUuid !== null) {
			$row->setObjectUuid($entry->change->objectUuid);
		}

		if ($entry->actor->organisationId !== null) {
			$row->setOrganisationId($entry->actor->organisationId);
		}

		// A flow hop is filed under its run, node and step; the row is inserted as built.
		$row->setFlowRun($entry->flowHop->run ?? $row->getFlowRun());
		$row->setFlowNode($entry->flowHop->node ?? $row->getFlowNode());
		$row->setFlowStep($entry->flowHop->step ?? $row->getFlowStep());
	}//end fileUnder()

	/**
	 * The unsealed row for one placed entry, filed under its register and schema where known.
	 *
	 * @param PlacedAuditEntry $placed The placed entry.
	 *
	 * @return AuditTrail The row.
	 */
	private static function placedRowFor(PlacedAuditEntry $placed): AuditTrail {
		$row = self::rowFor(entry: $placed->entry);
		if ($placed->register !== null) {
			$row->setRegister($placed->register);
		}

		if ($placed->schema !== null) {
			$row->setSchema($placed->schema);
		}

		return $row;
	}//end placedRowFor()
}//end class
