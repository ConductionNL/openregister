<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250102000000;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The step that sets `groups` to an empty list on organisations that have none.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250102000000::class)]
class Version1Date20250102000000Test extends TestCase {

	public function testOrganisationsWithoutGroupsGetAnEmptyListAndAreCounted(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Initialized groups field for 3 existing organisations');

		$this->runBackfill(affected: 3, output: $output, expectedParam: '[]');
	}

	public function testNothingToInitialiseWritesNoLine(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->runBackfill(affected: 0, output: $output, expectedParam: '[]');
	}

	public function testPreSchemaChangeDoesNothing(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->never())->method($this->anything());

		(new Version1Date20250102000000($connection))->preSchemaChange($this->createMock(IOutput::class), static fn () => null, []);
	}

	/**
	 * Run postSchemaChange with an update that touches the given number of rows.
	 *
	 * @param integer $affected      Rows the update touches.
	 * @param IOutput $output        Output double.
	 * @param string  $expectedParam The value written to groups.
	 *
	 * @return void
	 */
	private function runBackfill(int $affected, IOutput $output, string $expectedParam): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())->method('isNull')->with('groups')->willReturn('groups IS NULL');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->expects($this->once())->method('update')->with('openregister_organisations')->willReturnSelf();
		$qb->expects($this->once())->method('createNamedParameter')->with($expectedParam)->willReturn(':groups');
		$qb->expects($this->once())->method('set')->with('groups', ':groups')->willReturnSelf();
		$qb->expects($this->once())->method('where')->with('groups IS NULL')->willReturnSelf();
		$qb->expects($this->once())->method('executeStatement')->willReturn($affected);

		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getQueryBuilder')->willReturn($qb);

		(new Version1Date20250102000000($connection))->postSchemaChange($output, static fn () => null, []);
	}
}
