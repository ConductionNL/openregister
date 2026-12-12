<?php

/**
 * CreateMissingMagicTableIndexes: give every existing magic table the indexes
 * its schema asks for, once, on upgrade.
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
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Repair step: create the indexes an existing magic table is missing.
 *
 * A table gets its indexes when it is created or its schema is synced, so a
 * table made before an index kind existed (such as the equality index of a
 * required property) lacks it until its schema is next saved. This step
 * creates them on upgrade, one table at a time, and continues past a table it
 * cannot index. An index that exists is left alone. It runs once: a marker in
 * the app config records the index set it created, and a later upgrade with
 * the same set skips the walk.
 */
class CreateMissingMagicTableIndexes implements IRepairStep {

	/**
	 * The app config key that records the index set the walk last created.
	 *
	 * @var string
	 */
	public const DONE_KEY = 'magic_table_indexes_created';

	/**
	 * The index set this step creates; raise it when a new index kind must reach existing tables.
	 *
	 * @var string
	 */
	public const INDEX_SET = 'required-equality-1';

	/**
	 * Constructor.
	 *
	 * @param MagicTableSelection   $selection The magic tables.
	 * @param ObjectTablesInterface $tables    Creates a table's missing indexes.
	 * @param IAppConfig            $appConfig Holds the marker.
	 * @param LoggerInterface       $logger    Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly MagicTableSelection $selection,
		private readonly ObjectTablesInterface $tables,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Human-readable step name surfaced in occ and the admin UI.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function getName(): string {
		return 'Create the indexes existing object tables are missing';
	}//end getName()

	/**
	 * Create every magic table's missing indexes, once per index set.
	 *
	 * @param IOutput $output Upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function run(IOutput $output): void {
		if ($this->appConfig->getValueString('openregister', self::DONE_KEY, '') === self::INDEX_SET) {
			return;
		}

		try {
			$targets = $this->selection->tables(
				registers: $this->selection->registers(registerRef: null),
				schemas: $this->selection->schemas(schemaRef: null)
			);
		} catch (Throwable $e) {
			$output->warning('Could not list the object tables: '.$e->getMessage());
			return;
		}

		$indexed = 0;
		$failed  = 0;
		foreach ($targets as $target) {
			try {
				if ($this->tables->createMissingIndexes(register: $target->register, schema: $target->schema) === true) {
					$indexed++;
				}
			} catch (Throwable $e) {
				$failed++;
				$this->logger->warning(
					message: '[CreateMissingMagicTableIndexes] Skipped a table',
					context: ['table' => $target->tableName, 'exception' => $e->getMessage()]
				);
				$output->warning($target->label().': skipped, '.$e->getMessage());
			}
		}

		$output->info(sprintf('Checked the indexes of %d object tables, %d skipped', $indexed, $failed));
		if ($failed === 0) {
			$this->appConfig->setValueString('openregister', self::DONE_KEY, self::INDEX_SET);
		}
	}//end run()
}//end class
