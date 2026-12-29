<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260804000000;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The rename of the `openregister.loop` flow node to `openregister.batch` in stored flows.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260804000000::class)]
class Version1Date20260804000000Test extends TestCase {
	/**
	 * Updates sent, as [id, nodes, edges].
	 *
	 * @var array<int, array{0: mixed, 1: mixed, 2: mixed}>
	 */
	private array $updates = [];

	/**
	 * Info lines written.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testWithoutTheFlowTableNothingIsRead(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_flows')->willReturn(false);
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->never())->method('getQueryBuilder');

		(new Version1Date20260804000000($connection))->postSchemaChange($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(['No flow table yet; nothing to rename.'], $this->messages);
	}

	public function testOnlyFlowsNamingTheOldNodeAreRewritten(): void {
		$this->runRename(
			[
				['id' => '3', 'name' => 'Import', 'nodes' => '[{"type":"openregister.loop"}]', 'edges' => '[]'],
				['id' => '4', 'name' => 'Other', 'nodes' => '[{"type":"openregister.loopy"}]', 'edges' => '[]'],
				['id' => '5', 'name' => 'Edges', 'nodes' => '[]', 'edges' => '[{"to":"openregister.loop"}]'],
				['id' => '6', 'name' => 'Empty', 'nodes' => null, 'edges' => null],
			]
		);

		$this->assertSame(
			[
				[3, '[{"type":"openregister.batch"}]', '[]'],
				[5, '[]', '[{"to":"openregister.batch"}]'],
			],
			$this->updates
		);
		$this->assertSame(
			[
				'Flow "Import": openregister.loop -> openregister.batch',
				'Flow "Edges": openregister.loop -> openregister.batch',
				'Node rename: 2 flow definition(s) updated.',
			],
			$this->messages
		);
	}

	public function testEveryOccurrenceInAFlowIsRenamed(): void {
		$this->runRename(
			[['id' => 1, 'name' => 'Two', 'nodes' => '["openregister.loop","openregister.loop"]', 'edges' => '"openregister.loop"']]
		);

		$this->assertSame([[1, '["openregister.batch","openregister.batch"]', '"openregister.batch"']], $this->updates);
	}

	public function testAFlowWithoutANameIsNamedByItsId(): void {
		$this->runRename([['id' => 9, 'name' => null, 'nodes' => '"openregister.loop"', 'edges' => null]]);

		$this->assertSame('Flow "9": openregister.loop -> openregister.batch', $this->messages[0]);
		// A null edges column is written back as an empty string, not NULL.
		$this->assertSame('', $this->updates[0][2]);
	}

	public function testNoMatchingFlowReportsZero(): void {
		$this->runRename([['id' => 1, 'name' => 'x', 'nodes' => 'openregister.loop', 'edges' => '']]);

		$this->assertSame([], $this->updates);
		$this->assertSame(['Node rename: 0 flow definition(s) updated.'], $this->messages);
	}

	/**
	 * Run postSchemaChange over the given flow rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The stored flows.
	 *
	 * @return void
	 */
	private function runRename(array $rows): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_flows')->willReturn(true);

		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder($rows));

		(new Version1Date20260804000000($connection))->postSchemaChange($this->recordingOutput(), static fn () => $schema, []);
	}

	/**
	 * A query builder double reading the rows and recording updates.
	 *
	 * @param array<int, array<string, mixed>> $rows The stored flows.
	 *
	 * @return IQueryBuilder The double.
	 */
	private function queryBuilder(array $rows): IQueryBuilder {
		$state = (object) ['params' => []];
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturnCallback(static function ($value) use ($state): string {
			$state->params[] = $value;
			return ':p' . (count($state->params) - 1);
		});
		foreach (['select', 'from', 'update', 'set', 'where'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$qb->method('executeQuery')->willReturn($result);
		$qb->method('executeStatement')->willReturnCallback(function () use ($state): int {
			$this->updates[] = [$state->params[2], $state->params[0], $state->params[1]];
			return 1;
		});
		return $qb;
	}

	/**
	 * An output double that records its info lines.
	 *
	 * @return IOutput The double.
	 */
	private function recordingOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = $message;
		});
		return $output;
	}
}
