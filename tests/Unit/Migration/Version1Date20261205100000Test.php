<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261205100000;
use OCA\OpenRegister\Service\OpenRegisterActionAuthService;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The flow share columns, and the backfill that shares existing owned flows as before.
 *
 * Pins the columns added, that every flow right held by a group becomes a share (read for
 * flow.read, run for flow.update, run winning), which matrix entries are not shared to, and that
 * only owned flows without a share list are written.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20261205100000::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowShares::class)]
class Version1Date20261205100000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * The update built by the backfill: set column => bound value, plus the where calls.
	 *
	 * @var array<string, mixed>
	 */
	private array $update = [];

	/**
	 * Info and warning lines written.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testTheShareAndIdentityColumnsAreAddedWhereMissing(): void {
		$added = [];
		$flows = $this->table(['shared_with']);
		$flows->method('addColumn')->willReturnCallback(function (string $name, string $type, array $spec) use (&$added) {
			$added['flows.' . $name] = [$type, $spec];
			return $this->createColumnMock();
		});
		$runs = $this->table([]);
		$runs->method('addColumn')->willReturnCallback(function (string $name, string $type, array $spec) use (&$added) {
			$added['runs.' . $name] = [$type, $spec];
			return $this->createColumnMock();
		});
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturnMap([['openregister_flows', $flows], ['openregister_flow_runs', $runs]]);

		$migration = $this->migration($this->createMock(IDBConnection::class), []);
		$this->assertSame($schema, $migration->changeSchema($this->recordingOutput(), static fn () => $schema, []));

		$this->assertSame(
			[
				'flows.shared_users'        => [Types::TEXT, ['notnull' => false]],
				'flows.shared_groups'       => [Types::TEXT, ['notnull' => false]],
				'flows.credential_identity' => [Types::STRING, ['notnull' => false, 'length' => 16]],
				'runs.credential_identity'  => [Types::STRING, ['notnull' => false, 'length' => 64]],
			],
			$added
		);
		$this->assertSame('Added credential_identity to openregister_flow_runs', end($this->messages));
	}

	public function testWithoutTheTablesNothingIsAdded(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->migration($this->createMock(IDBConnection::class), [])
			->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame([], $this->messages);
	}

	public function testOwnedFlowsAreSharedWithTheGroupsThatHeldTheRights(): void {
		$this->runBackfill(
			rights: [
				'flow.read'   => ['@authenticated', 'staff', 'admin', 'editors'],
				'flow.update' => ['editors', 'admin', '@admin', 'a,b', ''],
			],
			affected: 4
		);

		$this->assertSame(
			[
				['type' => 'group', 'id' => 'authenticated', 'permission' => 'read'],
				['type' => 'group', 'id' => 'staff', 'permission' => 'read'],
				['type' => 'group', 'id' => 'editors', 'permission' => 'run'],
			],
			json_decode($this->update['shared_with'], true)
		);
		$this->assertNull($this->update['shared_users']);
		$this->assertSame(',authenticated,staff,editors,', $this->update['shared_groups']);
		$this->assertSame(['isNull:shared_with', 'isNotNull:owner', 'neq:owner:'], $this->update['where']);
		$this->assertSame('Shared 4 existing flow(s) with the groups that could read or run them before.', end($this->messages));
	}

	public function testNoGroupHoldingARightLeavesFlowsWithTheirOwners(): void {
		$this->runBackfill(rights: ['flow.read' => ['admin'], 'flow.update' => []], affected: 0);

		$this->assertSame([], $this->update);
		$this->assertSame(['No flow right was held by a group, so existing flows stay with their owners.'], $this->messages);
	}

	public function testAnUnreadableRightIsWarnedAndTheOtherStillShared(): void {
		$this->runBackfill(rights: ['flow.read' => new RuntimeException('no matrix'), 'flow.update' => ['ops']], affected: 1);

		$this->assertSame('warning: Could not read flow.read: no matrix', $this->messages[0]);
		$this->assertSame([['type' => 'group', 'id' => 'ops', 'permission' => 'run']], json_decode($this->update['shared_with'], true));
	}

	public function testABackfillWithoutTheShareColumnDoesNothing(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->never())->method('getQueryBuilder');
		$rights = $this->createMock(OpenRegisterActionAuthService::class);
		$rights->expects($this->never())->method('getAllowedGroups');
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($this->table([]));

		(new Version1Date20261205100000($connection, $rights))->postSchemaChange($this->recordingOutput(), static fn () => $schema, []);

		$noTable = $this->createMock(ISchemaWrapper::class);
		$noTable->method('hasTable')->willReturn(false);
		(new Version1Date20261205100000($connection, $rights))->postSchemaChange($this->recordingOutput(), static fn () => $noTable, []);

		$this->assertSame([], $this->messages);
	}

	/**
	 * Run postSchemaChange with the given rights matrix.
	 *
	 * @param array<string, array<int, string>|\Throwable> $rights   Groups per right, or the error reading it.
	 * @param integer                                       $affected Rows the update touches.
	 *
	 * @return IDBConnection The connection double.
	 */
	private function runBackfill(array $rights, int $affected): IDBConnection {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder($affected));

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_flows')->willReturn(true);
		$schema->method('getTable')->with('openregister_flows')->willReturn($this->table(['shared_with']));

		$this->migration($connection, $rights)->postSchemaChange($this->recordingOutput(), static fn () => $schema, []);
		return $connection;
	}

	/**
	 * The migration over a rights double.
	 *
	 * @param IDBConnection                                 $connection The connection double.
	 * @param array<string, array<int, string>|\Throwable> $rights     Groups per right, or the error reading it.
	 *
	 * @return Version1Date20261205100000 The migration.
	 */
	private function migration(IDBConnection $connection, array $rights): Version1Date20261205100000 {
		$auth = $this->createMock(OpenRegisterActionAuthService::class);
		$auth->method('getAllowedGroups')->willReturnCallback(static function (string $right) use ($rights): array {
			$groups = ($rights[$right] ?? []);
			if ($groups instanceof \Throwable) {
				throw $groups;
			}

			return $groups;
		});

		return new Version1Date20261205100000($connection, $auth);
	}

	/**
	 * A query builder double recording the update it builds.
	 *
	 * @param integer $affected Rows the update touches.
	 *
	 * @return IQueryBuilder The double.
	 */
	private function queryBuilder(int $affected): IQueryBuilder {
		$params = [];
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('isNull')->willReturnCallback(static fn (string $column): string => 'isNull:' . $column);
		$expr->method('isNotNull')->willReturnCallback(static fn (string $column): string => 'isNotNull:' . $column);
		$expr->method('neq')->willReturnCallback(static function (string $column, $value) use (&$params): string {
			return 'neq:' . $column . ':' . $params[(int) substr($value, 2)];
		});

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static function ($value) use (&$params): string {
			$params[] = $value;
			return ':p' . (count($params) - 1);
		});
		$qb->method('update')->with('openregister_flows')->willReturnSelf();
		$qb->method('set')->willReturnCallback(function (string $column, string $placeholder) use (&$params, $qb): IQueryBuilder {
			$this->update[$column] = $params[(int) substr($placeholder, 2)];
			return $qb;
		});
		foreach (['where', 'andWhere'] as $method) {
			$qb->method($method)->willReturnCallback(function (string $condition) use ($qb): IQueryBuilder {
				$this->update['where'][] = $condition;
				return $qb;
			});
		}

		$qb->method('executeStatement')->willReturn($affected);
		return $qb;
	}

	/**
	 * An output double that records its lines.
	 *
	 * @return IOutput The double.
	 */
	private function recordingOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = $message;
		});
		$output->method('warning')->willReturnCallback(function (string $message): void {
			$this->messages[] = 'warning: ' . $message;
		});
		return $output;
	}

	/**
	 * A table double holding the given columns.
	 *
	 * @param array<int, string> $columns The columns present.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		return $table;
	}
}
