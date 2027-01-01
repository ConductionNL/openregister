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
use OCA\OpenRegister\Command\MagicTableTarget;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Repair\Support\MagicTableIndexTargets;
use OCA\OpenRegister\Repair\Support\RepairRuntime;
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
	 * The magic tables.
	 *
	 * @var MagicTableSelection
	 */
	private readonly MagicTableSelection $selection;

	/**
	 * Creates a table's missing indexes.
	 *
	 * @var ObjectTablesInterface
	 */
	private readonly ObjectTablesInterface $tables;

	/**
	 * Holds the marker.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param MagicTableIndexTargets $targets The magic tables and the service that creates their missing indexes.
	 * @param RepairRuntime          $runtime The app config holding the marker, and the logger.
	 */
	public function __construct(
		MagicTableIndexTargets $targets,
		RepairRuntime $runtime,
	) {
		$this->selection = $targets->selection;
		$this->tables = $targets->tables;
		$this->appConfig = $runtime->config;
		$this->logger = $runtime->logger;
	}//end __construct()

	/**
	 * Human-readable step name surfaced in occ and the admin UI.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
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
	#[\Override]
	public function run(IOutput $output): void {
		if ($this->appConfig->getValueString('openregister', self::DONE_KEY, '') === self::INDEX_SET) {
			return;
		}

		$targets = $this->listTargets(output: $output);
		if ($targets === null) {
			return;
		}

		[$indexed, $failed] = $this->indexAll(targets: $targets, output: $output);
		$output->info(sprintf('Checked the indexes of %d object tables, %d skipped', $indexed, $failed));
		if ($failed === 0) {
			$this->appConfig->setValueString('openregister', self::DONE_KEY, self::INDEX_SET);
		}
	}//end run()

	/**
	 * Every register/schema object table, or null when they cannot be listed.
	 *
	 * @param IOutput $output Upgrade output.
	 *
	 * @return MagicTableTarget[]|null The targets, or null after a warning.
	 */
	private function listTargets(IOutput $output): ?array {
		try {
			return $this->selection->tables(
				registers: $this->selection->registers(registerRef: null),
				schemas: $this->selection->schemas(schemaRef: null)
			);
		} catch (Throwable $e) {
			$output->warning('Could not list the object tables: '.$e->getMessage());
			return null;
		}
	}//end listTargets()

	/**
	 * Create the missing indexes of every target.
	 *
	 * @param MagicTableTarget[] $targets The object tables.
	 * @param IOutput            $output  Upgrade output.
	 *
	 * @return array{0: int, 1: int} Tables that got an index, tables skipped.
	 */
	private function indexAll(array $targets, IOutput $output): array {
		$indexed = 0;
		$failed  = 0;
		foreach ($targets as $target) {
			$result = $this->indexOne(target: $target, output: $output);
			if ($result === null) {
				$failed++;
			} else if ($result === true) {
				$indexed++;
			}
		}

		return [$indexed, $failed];
	}//end indexAll()

	/**
	 * Create one table's missing indexes.
	 *
	 * @param MagicTableTarget $target The object table.
	 * @param IOutput          $output Upgrade output.
	 *
	 * @return bool|null True when an index was created, false when none was missing, null when skipped.
	 */
	private function indexOne(MagicTableTarget $target, IOutput $output): ?bool {
		try {
			return $this->tables->createMissingIndexes(register: $target->register, schema: $target->schema);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[CreateMissingMagicTableIndexes] Skipped a table',
				context: ['table' => $target->tableName, 'exception' => $e->getMessage()]
			);
			$output->warning($target->label().': skipped, '.$e->getMessage());
			return null;
		}
	}//end indexOne()

}//end class
