<?php

/**
 * EntityEditAuditor: one audit row per schema or register create, update and delete.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;
use OCA\OpenRegister\Service\Rbac\AuditRowWriter;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Builds and writes the audit row of a schema or register edit.
 *
 * An update records each changed path with its old and new value: properties
 * per property and keyword, configuration and authorization per key. Values
 * the server derives (`updated`, `created`, `facets`) are skipped, so a save
 * that changed nothing writes nothing. A value longer than 2 KB is stored as
 * its sha256 and length, and a credential-named key is masked on both sides,
 * because the trail is append-only. A failed write is logged at ERROR and
 * never fails the edit, which has already been stored.
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
final class EntityEditAuditor {

	/**
	 * The longest JSON value kept as is; a longer one is kept as hash and length.
	 */
	public const MAX_VALUE_BYTES = AuditedValue::MAX_BYTES;

	/**
	 * What a masked credential reads as.
	 */
	public const MASK = AuditedValue::MASK;

	/**
	 * Builds the audit rows of an edit.
	 *
	 * @var EntityAuditRows
	 */
	private readonly EntityAuditRows $rows;

	/**
	 * Finds the changed paths of an edit.
	 *
	 * @var EntityEditDiff
	 */
	private readonly EntityEditDiff $differ;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $mapper      The audit trail, which seals the rows.
	 * @param IUserSession              $userSession Who made the edit.
	 * @param LoggerInterface           $logger      Receives a failed write.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $mapper,
		IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		$this->differ = new EntityEditDiff();
		$this->rows = new EntityAuditRows(userSession: $userSession);
	}//end __construct()

	/**
	 * Record a created schema or register.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity as stored.
	 *
	 * @return int The rows written: 1, or 0 when the write failed.
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function recordCreated(Schema|Register|OrganisationInterface $entity): int {
		$changed = $this->rows->identity(entity: $entity) + ['properties' => $this->propertyNames(entity: $entity)];

		return $this->write(row: $this->rows->row(edit: new AuditedEdit(entity: $entity, verb: 'created'), changed: $changed));
	}//end recordCreated()

	/**
	 * Record an updated schema or register; a save that changed nothing writes nothing.
	 *
	 * @param Schema|Register|OrganisationInterface $old The entity before the save.
	 * @param Schema|Register|OrganisationInterface $new The entity as stored.
	 *
	 * @return int The rows written: 1, 0 for no change or a failed write.
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function recordUpdated(Schema|Register|OrganisationInterface $old, Schema|Register|OrganisationInterface $new): int {
		$fields = $this->diff(old: $old->jsonSerialize(), new: $new->jsonSerialize());
		if ($fields === []) {
			return 0;
		}

		$changed = ['slug' => $this->rows->identity(entity: $new)['slug'], 'fields' => $fields];
		if ($new instanceof OrganisationInterface === false) {
			$changed = self::versions(old: $old, new: $new) + ['fields' => $fields];
		}

		return $this->write(row: $this->rows->row(edit: new AuditedEdit(entity: $new, verb: 'updated'), changed: $changed));
	}//end recordUpdated()

	/**
	 * A versioned entity's slug and its version before and after the edit.
	 *
	 * @param Schema|Register $old The entity before.
	 * @param Schema|Register $new The entity after.
	 *
	 * @return array{slug: mixed, versionBefore: mixed, versionAfter: mixed}
	 */
	private static function versions(Schema|Register $old, Schema|Register $new): array {
		return [
			'slug' => $new->getSlug(),
			'versionBefore' => $old->getVersion(),
			'versionAfter' => $new->getVersion(),
		];
	}//end versions()

	/**
	 * Record a deleted schema or register, its definition kept only as a hash.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity as it was.
	 *
	 * @return int The rows written: 1, or 0 when the write failed.
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function recordDeleted(Schema|Register|OrganisationInterface $entity): int {
		$changed = $this->rows->identity(entity: $entity) + [
			'propertyCount' => count($this->propertyNames(entity: $entity)),
			'sha256' => hash('sha256', (string)json_encode($entity->jsonSerialize())),
		];

		return $this->write(row: $this->rows->row(edit: new AuditedEdit(entity: $entity, verb: 'deleted'), changed: $changed));
	}//end recordDeleted()

	/**
	 * The changed paths between two serialised entities.
	 *
	 * Pure and public, so the rule can be tested against a table; EntityEditDiff holds the rule.
	 *
	 * @param array<string, mixed> $old The entity before, serialised.
	 * @param array<string, mixed> $new The entity after, serialised.
	 *
	 * @return array<int, array{path: string, old: mixed, new: mixed}>
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function diff(array $old, array $new): array {
		return $this->differ->diff(old: $old, new: $new);
	}//end diff()

	/**
	 * A schema's property names; a register has none.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity.
	 *
	 * @return array<int, string>
	 */
	private function propertyNames(Schema|Register|OrganisationInterface $entity): array {
		if ($entity instanceof Schema === false) {
			return [];
		}

		return array_map('strval', array_keys($entity->getProperties()));
	}//end propertyNames()

	/**
	 * Write one row; a failure is logged at ERROR and returns 0.
	 *
	 * @param AuditTrail $row The row.
	 *
	 * @return int
	 */
	private function write(AuditTrail $row): int {
		return (new AuditRowWriter(mapper: $this->mapper, logger: $this->logger))->write(
			rows: [$row],
			failure: '[EntityEditAuditor] Could not record a ' . $row->getAction() . ' edit; the edit itself was stored'
		);
	}//end write()
}//end class
