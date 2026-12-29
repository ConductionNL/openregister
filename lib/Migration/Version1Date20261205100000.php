<?php

/**
 * Who a flow is shared with, and whose credentials its runs resolve as.
 *
 * Adds to `openregister_flows` the share list (`shared_with`, JSON), its two
 * derived `,a,b,` columns the list query matches (`shared_users`,
 * `shared_groups`) and `credential_identity`; adds to
 * `openregister_flow_runs` the identity a run's credentials resolved as.
 *
 * 🔴 NOTHING BECOMES UNREACHABLE. Reading and running a flow now belong to its
 * owner and whoever it is shared with (Ruben, 5 Dec 2026). Before this step
 * a flow was read by every holder of `flow.read` and run by every holder of
 * `flow.update`, so every existing owned flow is shared with exactly those
 * groups: `flow.read` as `read`, `flow.update` as `run` (`@authenticated`
 * becomes the `authenticated` pseudo-group, `admin` is skipped because
 * administrators keep access anyway). The owner narrows it from there. Flows
 * created after this step start private.
 *
 * Idempotent: columns are added only when absent, and only rows whose share
 * list is still NULL are backfilled.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCA\OpenRegister\Db\Flow\FlowShares;
use OCA\OpenRegister\Service\OpenRegisterActionAuthService;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use Throwable;

/**
 * Add the flow share columns and the run's credential identity; share existing flows as before.
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
class Version1Date20261205100000 extends TargetedMigrationStep {

	/**
	 * The flow table's new columns and their types.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const FLOW_COLUMNS = [
		'shared_with' => [Types::TEXT, ['notnull' => false]],
		'shared_users' => [Types::TEXT, ['notnull' => false]],
		'shared_groups' => [Types::TEXT, ['notnull' => false]],
		'credential_identity' => [Types::STRING, ['notnull' => false, 'length' => 16]],
	];

	/**
	 * The flow rights the backfill turns into shares, with the permission each grants.
	 *
	 * @var array<string, string>
	 */
	private const RIGHT_TO_PERMISSION = [
		'flow.read' => FlowShares::PERMISSION_READ,
		'flow.update' => FlowShares::PERMISSION_RUN,
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection                 $connection The database.
	 * @param OpenRegisterActionAuthService $rights     The flow action-rights matrix.
	 */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly OpenRegisterActionAuthService $rights,
	) {
	}//end __construct()

	/**
	 * Add the columns.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed or not.
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */
		$schema = $schemaClosure();

		$this->addFlowColumns(schema: $schema, output: $output);
		$this->addRunCredentialIdentity(schema: $schema, output: $output);

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add the sharing and credential identity columns the flow table is missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 * @param IOutput        $output Output for the migration process.
	 *
	 * @return void
	 */
	private function addFlowColumns(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable('openregister_flows') === false) {
			return;
		}

		$flows = $schema->getTable('openregister_flows');
		foreach (self::FLOW_COLUMNS as $column => [$type, $spec]) {
			if ($flows->hasColumn($column) === false) {
				$flows->addColumn($column, $type, $spec);
				$output->info('Added ' . $column . ' to openregister_flows');
			}
		}
	}//end addFlowColumns()

	/**
	 * Add credential_identity to the flow runs table when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 * @param IOutput        $output Output for the migration process.
	 *
	 * @return void
	 */
	private function addRunCredentialIdentity(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable('openregister_flow_runs') === false) {
			return;
		}

		$runs = $schema->getTable('openregister_flow_runs');
		if ($runs->hasColumn('credential_identity') === false) {
			$runs->addColumn('credential_identity', Types::STRING, ['notnull' => false, 'length' => 64]);
			$output->info('Added credential_identity to openregister_flow_runs');
		}
	}//end addRunCredentialIdentity()

	/**
	 * Share every existing owned flow with whoever could read or run it before.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return void
	 */
	#[\Override]
	protected function afterTargetedSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_flows') === false || $schema->getTable('openregister_flows')->hasColumn('shared_with') === false) {
			return;
		}

		$entries = $this->sharesAsBefore(output: $output);
		if ($entries === []) {
			$output->info('No flow right was held by a group, so existing flows stay with their owners.');
			return;
		}

		$count = $this->shareUnsharedFlows(entries: $entries);
		$output->info(sprintf('Shared %d existing flow(s) with the groups that could read or run them before.', $count));
	}//end afterTargetedSchemaChange()

	/**
	 * Give every owned flow that has no share list yet the given one.
	 *
	 * @param array<int, array{type: string, id: string, permission: string}> $entries The share list.
	 *
	 * @return int The number of flows shared.
	 */
	private function shareUnsharedFlows(array $entries): int {
		$qb = $this->connection->getQueryBuilder();
		$qb->update('openregister_flows')
			->set('shared_with', $qb->createNamedParameter(json_encode($entries, JSON_THROW_ON_ERROR)))
			->set('shared_users', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->set('shared_groups', $qb->createNamedParameter(FlowShares::column(entries: $entries, type: FlowShares::TYPE_GROUP)))
			->where($qb->expr()->isNull('shared_with'))
			->andWhere($qb->expr()->isNotNull('owner'))
			->andWhere($qb->expr()->neq('owner', $qb->createNamedParameter('')));

		return $qb->executeStatement();
	}//end shareUnsharedFlows()

	/**
	 * The share list that reproduces who could read and run a flow before.
	 *
	 * @param IOutput $output Output for the migration process.
	 *
	 * @return array<int, array{type: string, id: string, permission: string}>
	 */
	private function sharesAsBefore(IOutput $output): array {
		$entries = [];
		foreach (self::RIGHT_TO_PERMISSION as $right => $permission) {
			foreach ($this->groupsWithRight(right: $right, output: $output) as $group) {
				$id = self::principal(group: (string)$group);
				if ($id !== null) {
					$entries[] = ['type' => FlowShares::TYPE_GROUP, 'id' => $id, 'permission' => $permission];
				}
			}
		}

		return FlowShares::normalise(entries: $entries);
	}//end sharesAsBefore()

	/**
	 * The matrix entries that hold one right; none, with a warning, when the right cannot be read.
	 *
	 * @param string  $right  The flow right.
	 * @param IOutput $output Output for the migration process.
	 *
	 * @return array<int, mixed> The matrix entries.
	 */
	private function groupsWithRight(string $right, IOutput $output): array {
		try {
			return $this->rights->getAllowedGroups($right);
		} catch (Throwable $e) {
			$output->warning('Could not read ' . $right . ': ' . $e->getMessage());
			return [];
		}
	}//end groupsWithRight()

	/**
	 * The share group for one matrix entry, or null when it needs none.
	 *
	 * @param string $group The matrix entry.
	 *
	 * @return string|null The group id.
	 */
	private static function principal(string $group): ?string {
		if ($group === '@authenticated') {
			return FlowShares::EVERYONE;
		}

		if (self::isShareable(group: $group) === false) {
			return null;
		}

		return $group;
	}//end principal()

	/**
	 * Whether a matrix entry names a group a flow can be shared with.
	 *
	 * Administrators keep access to every flow; a group id with a comma
	 * cannot be matched by the `,a,b,` column, so it is not shared to; and
	 * any other `@` entry is not a group.
	 *
	 * @param string $group The matrix entry.
	 *
	 * @return bool True when the entry is a plain, shareable group id.
	 */
	private static function isShareable(string $group): bool {
		if (in_array($group, ['', 'admin'], true) === true) {
			return false;
		}

		return str_contains($group, ',') === false && str_starts_with($group, '@') === false;
	}//end isShareable()
}//end class
