<?php

/**
 * EnsureTaskKeyUniqueIndex: add the unique index on the task key that
 * migration Version1Date20261024120000 had to leave out.
 *
 * That migration skips the index when stored task keys already collide, and
 * Nextcloud never runs a migration twice, so on such an instance nothing
 * would ever add it. This post-migration step does: on every upgrade and on
 * `occ maintenance:repair` it counts the shared keys again and, once there
 * are none, adds the index. Idempotent: once the index is known to exist an
 * app-config flag stops the step from introspecting the database again.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-key-is-unique
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use LogicException;
use OC\DB\Connection;
use OCA\OpenRegister\Migration\TargetedSchemaChange;
use OCA\OpenRegister\Migration\Version1Date20261024120000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Adds `or_tasks_key_uniq` once the stored task keys allow it.
 *
 * The index is added through a TargetedSchemaChange, which reads only the
 * tasks table, never the whole database (every magic table) the way
 * IDBConnection::createSchema() does.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-key-is-unique
 */
class EnsureTaskKeyUniqueIndex implements IRepairStep {

	/**
	 * App-config key set once the index is known to exist.
	 *
	 * @var string
	 */
	public const DONE_KEY = 'taskKeyUniqueIndex';

	/**
	 * The schema change in progress, made by schema() and applied by apply().
	 *
	 * @var TargetedSchemaChange|null
	 */
	private ?TargetedSchemaChange $change = null;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db        The database.
	 * @param IAppConfig      $appConfig Holds the done flag.
	 * @param LoggerInterface $logger    The logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-key-is-unique
	 */
	#[\Override]
	public function getName(): string {
		return 'Make the task key unique once no two tasks share one';
	}//end getName()

	/**
	 * Add the index when it is absent and no key is shared; warn when one is.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-key-is-unique
	 */
	#[\Override]
	public function run(IOutput $output): void {
		if ($this->alreadySettled() === true) {
			return;
		}

		try {
			$this->addIndexWhenKeysAreDistinct(output: $output);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[EnsureTaskKeyUniqueIndex] the task key index could not be added',
				context: ['exception' => $e->getMessage()]
			);
			$output->warning('task_key unique index not added: ' . $e->getMessage());
		}
	}//end run()

	/**
	 * Whether there is nothing to do: the step is marked done, or the task table does not exist yet.
	 *
	 * @return bool
	 */
	private function alreadySettled(): bool {
		return $this->appConfig->getValueBool('openregister', self::DONE_KEY, false) === true
			|| $this->db->tableExists(Version1Date20261024120000::TABLE) === false;
	}//end alreadySettled()

	/**
	 * Add the index and mark the step done, unless a key is shared (warn) or the column is missing.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 */
	private function addIndexWhenKeysAreDistinct(IOutput $output): void {
		$shared = $this->sharedKeys();
		if ($shared > 0) {
			$this->warnSharedKeys(output: $output, shared: $shared);
			return;
		}

		$table = $this->schema()->getTable(Version1Date20261024120000::TABLE);
		if ($table->hasColumn('task_key') === false) {
			return;
		}

		$this->addIndexWhenAbsent(table: $table, output: $output);
		$this->appConfig->setValueBool('openregister', self::DONE_KEY, true);
	}//end addIndexWhenKeysAreDistinct()

	/**
	 * Tell the admin the index waits until no two tasks share a key.
	 *
	 * @param IOutput $output Repair output.
	 * @param int     $shared The number of keys shared by more than one task.
	 *
	 * @return void
	 */
	private function warnSharedKeys(IOutput $output, int $shared): void {
		$output->warning(
			$shared . ' task keys are shared by more than one task, so task_key is not unique yet. '
			. 'Give those tasks distinct keys, then run occ maintenance:repair to add the index.'
		);
	}//end warnSharedKeys()

	/**
	 * Add the unique task_key index when the table does not carry it yet.
	 *
	 * @param ITable  $table  The task table, from schema().
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 */
	private function addIndexWhenAbsent(ITable $table, IOutput $output): void {
		if ($table->hasIndex(Version1Date20261024120000::INDEX) === true) {
			return;
		}

		$table->addUniqueIndex(['task_key'], Version1Date20261024120000::INDEX);
		$this->apply();
		$output->info('task_key is now unique (' . Version1Date20261024120000::INDEX . ')');
	}//end addIndexWhenAbsent()

	/**
	 * The number of non-null keys carried by more than one task, counted as the migration counts them.
	 *
	 * @return int
	 */
	protected function sharedKeys(): int {
		return (new Version1Date20261024120000(db: $this->db))->sharedKeys();
	}//end sharedKeys()

	/**
	 * A schema that reads only the tables asked for.
	 *
	 * @return ISchemaWrapper
	 */
	protected function schema(): ISchemaWrapper {
		$this->change = new TargetedSchemaChange(connection: $this->serverConnection());

		return $this->change->wrapper();
	}//end schema()

	/**
	 * Nextcloud's own connection behind the injected one: what a targeted change runs on.
	 *
	 * @return Connection
	 *
	 * @throws LogicException When the injected connection does not wrap Nextcloud's own.
	 */
	private function serverConnection(): Connection {
		$inner = null;
		if (method_exists($this->db, 'getInner') === true) {
			$inner = $this->db->getInner();
		}

		if ($inner instanceof Connection) {
			return $inner;
		}

		throw new LogicException('A targeted schema change needs Nextcloud\'s own database connection.');
	}//end serverConnection()

	/**
	 * Run the statements the changes to schema() call for.
	 *
	 * @return void
	 */
	protected function apply(): void {
		$this->change?->apply();
	}//end apply()
}//end class
