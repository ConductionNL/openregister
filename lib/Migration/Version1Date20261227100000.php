<?php

/**
 * Key an object's extraction chunks by the object's uuid.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use OCA\OpenRegister\Files\Db\ObjectChunkUuidPlan;
use OCP\BackgroundJob\IJobList;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;

/**
 * Adds `source_uuid` to the chunks table and fills it for existing object chunks (D-2, D-3).
 *
 * A numeric object id repeats across magic tables, so object chunks are keyed by the object's uuid
 * from now on. Existing object chunks get the uuid their metadata chunk names; chunks whose id cannot
 * be tied to one uuid are dropped and their id is extracted again. A chunk that already has a uuid is
 * left alone, so running this again changes nothing.
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
 */
class Version1Date20261227100000 extends TargetedMigrationStep {

	private const TABLE = 'openregister_chunks';

	private const INDEX = 'or_chunks_source_uuid_idx';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $connection The database connection.
	 * @param IJobList      $jobList    The job list, for extracting dropped objects again.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly IJobList $jobList,
	) {
	}//end __construct()

	/**
	 * Add the column and its index.
	 *
	 * @param IOutput $output        Output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       Options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(self::TABLE) === false) {
			return $schema;
		}

		$table = $schema->getTable(self::TABLE);
		if ($table->hasColumn('source_uuid') === false) {
			$table->addColumn('source_uuid', Types::STRING, ['notnull' => false, 'length' => 36, 'default' => null]);
		}

		if ($table->hasIndex(self::INDEX) === false) {
			$table->addIndex(['source_type', 'source_uuid'], self::INDEX);
		}

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Stamp existing object chunks with their object's uuid, or drop them and extract them again.
	 *
	 * @param IOutput $output        Output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       Options.
	 *
	 * @return void
	 */
	#[\Override]
	protected function afterTargetedSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		if ($schemaClosure()->hasTable(self::TABLE) === false) {
			return;
		}

		$plan = new ObjectChunkUuidPlan(metadataRows: $this->metadataRows(), sourceIds: $this->unkeyedSourceIds());

		foreach ($plan->stamps as $sourceId => $uuid) {
			$update = $this->connection->getQueryBuilder();
			$update->update(self::TABLE)
				->set('source_uuid', $update->createNamedParameter($uuid))
				->where($this->unkeyed(qb: $update, sourceId: $sourceId))
				->executeStatement();
		}

		foreach ($plan->drops as $sourceId) {
			$delete = $this->connection->getQueryBuilder();
			$delete->delete(self::TABLE)->where($this->unkeyed(qb: $delete, sourceId: $sourceId))->executeStatement();
			$this->jobList->add(ProcessesJobHandlesInterface::OBJECT_TEXT_EXTRACTION, ['object_id' => $sourceId]);
		}

		$output->info(
			sprintf(
				'Object chunks keyed by uuid: %d objects stamped, %d dropped and queued for extraction again.',
				count($plan->stamps),
				count($plan->drops)
			)
		);
	}//end afterTargetedSchemaChange()

	/**
	 * The metadata chunks of object chunks still without a uuid.
	 *
	 * @return array<int, array{source_id: int|string, text_content: string|null}> The rows.
	 */
	private function metadataRows(): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('source_id', 'text_content')
			->from(self::TABLE)
			->where($qb->expr()->eq('source_type', $qb->createNamedParameter('object')))
			->andWhere($qb->expr()->eq('chunk_index', $qb->createNamedParameter(-1, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('source_uuid'));

		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end metadataRows()

	/**
	 * Every object source id that still has chunks without a uuid.
	 *
	 * @return array<int, int|string> The source ids.
	 */
	private function unkeyedSourceIds(): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->selectDistinct('source_id')
			->from(self::TABLE)
			->where($qb->expr()->eq('source_type', $qb->createNamedParameter('object')))
			->andWhere($qb->expr()->isNull('source_uuid'));

		$result = $qb->executeQuery();
		$ids    = $result->fetchAll(\PDO::FETCH_COLUMN);
		$result->closeCursor();

		return $ids;
	}//end unkeyedSourceIds()

	/**
	 * The condition for one object source id's chunks that still have no uuid.
	 *
	 * @param IQueryBuilder $qb       The query builder.
	 * @param int           $sourceId The object source id.
	 *
	 * @return mixed The condition.
	 */
	private function unkeyed(IQueryBuilder $qb, int $sourceId): mixed {
		return $qb->expr()->andX(
			$qb->expr()->eq('source_type', $qb->createNamedParameter('object')),
			$qb->expr()->eq('source_id', $qb->createNamedParameter($sourceId, IQueryBuilder::PARAM_INT)),
			$qb->expr()->isNull('source_uuid')
		);
	}//end unkeyed()
}//end class
