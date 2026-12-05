<?php

/**
 * BackfillObjectIndex: index the objects that existed before the object index did.
 *
 * Writes keep `openregister_object_index` current from the moment the migration
 * created it. This step fills it for the rows already in the magic tables, one
 * table at a time and one batch of rows at a time, and then sets the app config
 * flag `object_index_backfilled`. Only with that flag set does a reader take
 * "the index does not hold this uuid" to mean "no table holds it"; before, it
 * falls back to the instance-wide scan, so a half-filled index never hides an
 * object.
 *
 * Idempotent: every batch is an upsert. Once the flag is set the step does
 * nothing. A table that fails is reported and leaves the flag unset, so the next
 * upgrade (or `occ maintenance:repair`) tries again.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\AppInfo\Application;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectIndex;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Fills the object index from the magic tables, then marks it complete.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
class BackfillObjectIndex implements IRepairStep {

	/**
	 * Rows read and upserted per batch.
	 *
	 * @var integer
	 */
	public const BATCH_SIZE = 500;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db        The connection.
	 * @param IConfig         $config    System config, read for `dbtableprefix`.
	 * @param IAppConfig      $appConfig App config, holding the completion flag.
	 * @param LoggerInterface $logger    Diagnostics.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IConfig $config,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function getName(): string {
		return 'Index every stored object by uuid (object index backfill)';
	}//end getName()

	/**
	 * Run the backfill. Never throws: an object left unindexed costs a scan, not a wrong answer.
	 *
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function run(IOutput $output): void {
		if ($this->appConfig->getValueBool(Application::APP_ID, MagicObjectIndex::BACKFILL_FLAG, false) === true) {
			$output->info('Object index: already complete.');
			return;
		}

		$index = new MagicObjectIndex(db: $this->db, tablePrefix: (string)$this->config->getSystemValue('dbtableprefix', 'oc_'));
		if ($index->available() === false) {
			$output->info('Object index backfill skipped: the index table does not exist on this database.');
			return;
		}

		try {
			$tables = $index->magicTables();
		} catch (Throwable $e) {
			$output->warning('Object index backfill skipped: the magic tables could not be listed: ' . $e->getMessage());
			return;
		}

		$rows   = 0;
		$failed = [];
		foreach ($tables as $table) {
			try {
				$rows += $index->reindexTable(registerId: $table['registerId'], schemaId: $table['schemaId'], batchSize: self::BATCH_SIZE);
			} catch (Throwable $e) {
				$name     = 'openregister_table_' . $table['registerId'] . '_' . $table['schemaId'];
				$failed[] = $name;
				$this->logger->warning(
					message: '[BackfillObjectIndex] Could not index ' . $name . ': ' . $e->getMessage(),
					context: ['file' => __FILE__, 'line' => __LINE__]
				);
			}
		}

		if ($failed !== []) {
			$output->warning(
				sprintf(
					'Object index: %d rows from %d tables indexed, %d tables failed (%s). Lookups keep the scan fallback until a rerun completes.',
					$rows,
					(count($tables) - count($failed)),
					count($failed),
					implode(', ', $failed)
				)
			);
			return;
		}

		$this->appConfig->setValueBool(Application::APP_ID, MagicObjectIndex::BACKFILL_FLAG, true);
		$output->info(sprintf('Object index: %d rows from %d tables indexed; lookups by uuid now trust the index.', $rows, count($tables)));
	}//end run()
}//end class
