<?php

/**
 * Remembers which object a migrated record became, so a re-run updates it (#4167).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use DateTime;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The provenance ledger of the import engine.
 *
 * Integriq's migration sources yield records that carry their foreign identity
 * as provenance (`provider`, `sourceIdentifier`). The engine matches such a
 * record on that identity, not on a schema property, so a target schema needs
 * no extra fields: when a record is written, the ledger stores which object it
 * became, per destination register and schema. The first write wins; a later
 * write of the same record is an update of that object and changes nothing here.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
 */
class ImportProvenanceLedger {

	/**
	 * The ledger table.
	 *
	 * @var string
	 */
	private const TABLE = 'openregister_import_provenance';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The object a record already became in this register and schema.
	 *
	 * @param int        $registerId The destination register.
	 * @param int        $schemaId   The destination schema.
	 * @param Provenance $provenance The record's foreign identity.
	 *
	 * @return string|null The object's uuid, or null when the record was never written.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	public function objectOf(int $registerId, int $schemaId, Provenance $provenance): ?string {
		$qb         = $this->db->getQueryBuilder();
		$conditions = [];
		foreach ($this->identityParameters(qb: $qb, identity: [$registerId, $schemaId, $provenance]) as $column => $parameter) {
			$conditions[] = $qb->expr()->eq($column, $parameter);
		}

		$qb->select('object_uuid')->from(self::TABLE)->where(...$conditions)->setMaxResults(1);

		return $this->fetchUuid(qb: $qb);
	}//end objectOf()

	/**
	 * The named parameters of a record's identity in the ledger, by column, in the table's column order.
	 *
	 * @param IQueryBuilder                        $qb       The query the parameters belong to.
	 * @param array{0: int, 1: int, 2: Provenance} $identity The destination register, the destination schema and the record's foreign identity.
	 *
	 * @return array<string, IParameter> The parameter placeholders by column.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	private function identityParameters(IQueryBuilder $qb, array $identity): array {
		[$registerId, $schemaId, $provenance] = $identity;

		return [
			'register_id' => $qb->createNamedParameter($registerId, IQueryBuilder::PARAM_INT),
			'schema_id' => $qb->createNamedParameter($schemaId, IQueryBuilder::PARAM_INT),
			'provider' => $qb->createNamedParameter($provenance->provider),
			'source_identifier' => $qb->createNamedParameter($provenance->sourceIdentifier),
		];
	}//end identityParameters()

	/**
	 * Run the prepared lookup and answer the uuid it found.
	 *
	 * @param IQueryBuilder $qb The prepared lookup.
	 *
	 * @return string|null The object's uuid, or null for no row or an empty uuid.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	private function fetchUuid(IQueryBuilder $qb): ?string {
		$result = $qb->executeQuery();
		$uuid   = $result->fetchOne();
		$result->closeCursor();

		if (is_string($uuid) === false || $uuid === '') {
			return null;
		}

		return $uuid;
	}//end fetchUuid()

	/**
	 * Remember that a record became this object; a record already remembered is left alone.
	 *
	 * @param int        $registerId The destination register.
	 * @param int        $schemaId   The destination schema.
	 * @param Provenance $provenance The record's foreign identity.
	 * @param string     $objectUuid The written object.
	 *
	 * @return bool True when a row was added.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	public function record(int $registerId, int $schemaId, Provenance $provenance, string $objectUuid): bool {
		if ($this->objectOf(registerId: $registerId, schemaId: $schemaId, provenance: $provenance) !== null) {
			return false;
		}

		$qb     = $this->db->getQueryBuilder();
		$values = $this->identityParameters(qb: $qb, identity: [$registerId, $schemaId, $provenance]);
		$values['object_uuid'] = $qb->createNamedParameter($objectUuid);
		$values['created']     = $qb->createNamedParameter(new DateTime(), IQueryBuilder::PARAM_DATE);
		$qb->insert(self::TABLE)->values($values);

		return $this->insert(qb: $qb);
	}//end record()

	/**
	 * Run the prepared insert; a concurrent commit of the same record that won the unique index is not an error.
	 *
	 * @param IQueryBuilder $qb The prepared insert.
	 *
	 * @return bool True when this call wrote the row, false when the concurrent one did.
	 *
	 * @throws DbException On any other database failure.
	 */
	private function insert(IQueryBuilder $qb): bool {
		try {
			$qb->executeStatement();
		} catch (DbException $exception) {
			// A concurrent commit of the same record won the unique index; its row stands.
			if ($exception->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return false;
			}

			throw $exception;
		}

		return true;
	}//end insert()

	/**
	 * The objects a migration record matches under the reserved match key: the one it became, or none.
	 *
	 * @param ImportPreview   $preview    The preview, naming the destination register and schema.
	 * @param Provenance|null $provenance The row's provenance.
	 *
	 * @return array<int, string>|null The uuid, or none; null when the row carries no provenance.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	public function candidatesFor(ImportPreview $preview, ?Provenance $provenance): ?array {
		if ($provenance === null) {
			return null;
		}

		$uuid = $this->objectOf(registerId: (int)$preview->getRegisterId(), schemaId: (int)$preview->getSchemaId(), provenance: $provenance);
		if ($uuid === null) {
			return [];
		}

		return [$uuid];
	}//end candidatesFor()

	/**
	 * Remember which object a written row became, when the row is a matchable migration record.
	 *
	 * @param ImportPreview    $preview The preview being committed.
	 * @param ImportPreviewRow $row     The written row, its target uuid set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	public function remember(ImportPreview $preview, ImportPreviewRow $row): void {
		$provenance = Provenance::split(data: ($row->getSource() ?? []))[1];
		$uuid       = $row->getTargetUuid();
		if ($provenance === null || $provenance->matchable === false || $uuid === null) {
			return;
		}

		$this->record(registerId: (int)$preview->getRegisterId(), schemaId: (int)$preview->getSchemaId(), provenance: $provenance, objectUuid: $uuid);
	}//end remember()
}//end class
