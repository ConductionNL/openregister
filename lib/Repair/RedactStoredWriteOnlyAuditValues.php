<?php

/**
 * Redacts the writeOnly values audit rows stored before new entries stopped storing them.
 *
 * Walks every schema that declares a writeOnly property or path and, in
 * batches, every object of that schema with audit rows, and brings each
 * object's rows to the stored form (StoredWriteOnlyRedaction). A schema is
 * recorded as done with a fingerprint of its writeOnly declaration, so the
 * step reads nothing on the next update unless that declaration changed.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use OCA\OpenRegister\Service\Audit\StoredWriteOnlyRedaction;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Post-migration: stored audit rows lose their writeOnly values, once per declaration.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
class RedactStoredWriteOnlyAuditValues implements IRepairStep {

	/**
	 * App-config key: schema id => fingerprint of the writeOnly declaration last redacted for.
	 */
	public const DONE_KEY = 'audit_writeonly_redacted';

	/**
	 * Objects read per batch.
	 */
	public const BATCH = 500;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface   $schemas    Lists the schemas.
	 * @param IDBConnection           $db         Lists the audited objects of a schema.
	 * @param IAppConfig              $appConfig  Holds which schemas are done.
	 * @param AuditDiffStoreInterface $store      Reads and rewrites stored diffs.
	 * @param AuditResealInterface    $chain      Re-seals the hash chain.
	 * @param PropertyAccessInterface $properties The object read's writeOnly strip.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly IDBConnection $db,
		private readonly IAppConfig $appConfig,
		private readonly AuditDiffStoreInterface $store,
		private readonly AuditResealInterface $chain,
		private readonly PropertyAccessInterface $properties,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 */
	#[\Override]
	public function getName(): string {
		return 'Redact writeOnly values stored in existing audit entries';
	}//end getName()

	/**
	 * Redact every schema not yet done for its current writeOnly declaration.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$done      = $this->done();
		$redaction = new StoredWriteOnlyRedaction(store: $this->store, chain: $this->chain, changes: $this->properties);
		$rows      = 0;
		foreach ($this->schemas->findAll(_rbac: false, _multitenancy: false) as $schema) {
			$fingerprint = self::fingerprint(schema: $schema);
			if ($fingerprint !== null && ($done[(string)$schema->getId()] ?? null) !== $fingerprint) {
				$rows += $this->redactSchema(schema: $schema, redaction: $redaction);
				$done[(string)$schema->getId()] = $fingerprint;
				$this->appConfig->setValueString('openregister', self::DONE_KEY, (string)json_encode($done));
			}
		}

		$output->info(sprintf('writeOnly values redacted from %d stored audit row(s)', $rows));
	}//end run()

	/**
	 * Redact every audited object of one schema, in batches; the rows rewritten.
	 *
	 * @param Schema                   $schema    The schema.
	 * @param StoredWriteOnlyRedaction $redaction The per-object redaction.
	 *
	 * @return int The number of rows rewritten.
	 */
	private function redactSchema(Schema $schema, StoredWriteOnlyRedaction $redaction): int {
		$rows  = 0;
		$after = '';
		do {
			$objects = $this->auditedObjects(schemaId: (int)$schema->getId(), after: $after);
			$batch   = count($objects);
			foreach ($objects as $uuid => $objectId) {
				$rows += count($redaction->redactObject(schema: $schema, objectUuid: $uuid, objectId: $objectId));
				$after = $uuid;
			}
		} while ($batch === self::BATCH);

		return $rows;
	}//end redactSchema()

	/**
	 * One batch of a schema's audited objects after a uuid, uuid => object id.
	 *
	 * @param int    $schemaId The schema.
	 * @param string $after    The last uuid of the previous batch.
	 *
	 * @return array<string, int|null> The objects.
	 */
	private function auditedObjects(int $schemaId, string $after): array {
		$result  = $this->auditedObjectsQuery(schemaId: $schemaId, after: $after)->executeQuery();
		$objects = [];
		while (($row = $result->fetch()) !== false) {
			$objects[(string)$row['object_uuid']] = self::objectId(value: ($row['object_id'] ?? null));
		}

		$result->closeCursor();

		return $objects;
	}//end auditedObjects()

	/**
	 * The query for one batch of a schema's audited objects after a uuid.
	 *
	 * @param int    $schemaId The schema.
	 * @param string $after    The last uuid of the previous batch.
	 *
	 * @return IQueryBuilder
	 */
	private function auditedObjectsQuery(int $schemaId, string $after): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();

		return $qb->select('object_uuid')
			->selectAlias($qb->func()->max('object'), 'object_id')
			->from('openregister_audit_trails')
			->where($qb->expr()->eq('schema', $qb->createNamedParameter($schemaId)))
			->andWhere($qb->expr()->isNotNull('object_uuid'))
			->andWhere($qb->expr()->gt('object_uuid', $qb->createNamedParameter($after)))
			->groupBy('object_uuid')
			->orderBy('object_uuid', 'ASC')
			->setMaxResults(self::BATCH);
	}//end auditedObjectsQuery()

	/**
	 * An object id from a query row.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return int|null The id.
	 */
	private static function objectId(mixed $value): ?int {
		if (is_numeric($value) === true) {
			return (int)$value;
		}

		return null;
	}//end objectId()

	/**
	 * The schemas done so far, schema id => fingerprint.
	 *
	 * @return array<string, string>
	 */
	private function done(): array {
		$done = json_decode($this->appConfig->getValueString('openregister', self::DONE_KEY, '{}'), true);
		if (is_array($done) === false) {
			return [];
		}

		return array_map('strval', $done);
	}//end done()

	/**
	 * A fingerprint of a schema's writeOnly declaration; null when it declares none.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string|null
	 */
	public static function fingerprint(Schema $schema): ?string {
		$declared = [$schema->getWriteOnlyProperties(), $schema->getWriteOnlyPaths()];
		if ($declared === [[], []]) {
			return null;
		}

		return hash('sha256', (string)json_encode($declared));
	}//end fingerprint()
}//end class
