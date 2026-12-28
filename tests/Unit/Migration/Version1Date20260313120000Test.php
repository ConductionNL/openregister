<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260313120000;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The guarded drop of the retired blob table `openregister_objects`.
 *
 * The table is dropped only when it exists, the blob migration is recorded complete, and a
 * count proves it empty; every other case keeps it and says why.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260313120000::class)]
class Version1Date20260313120000Test extends TestCase {

	public function testAnEmptyTableAfterACompleteMigrationIsDropped(): void {
		$schema = $this->schema(true);
		$schema->expects($this->once())->method('dropTable')->with('openregister_objects');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');

		$this->assertSame($schema, $this->runDrop(schema: $schema, complete: 'true', count: ['cnt' => '0'], output: $output));
	}

	public function testANullCountRowReadsAsEmpty(): void {
		$schema = $this->schema(true);
		$schema->expects($this->once())->method('dropTable');

		$this->runDrop(schema: $schema, complete: 'true', count: false);
	}

	public function testAMissingTableIsLeftWithoutAsking(): void {
		$schema = $this->schema(false);
		$schema->expects($this->never())->method('dropTable');
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->never())->method('getValueString');

		$migration = new Version1Date20260313120000($this->createMock(IDBConnection::class), $config, $this->createMock(LoggerInterface::class));
		$this->assertSame($schema, $migration->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function incompleteProvider(): array {
		return [
			'false'      => ['false'],
			'empty'      => [''],
			'TRUE'       => ['TRUE'],
			'one'        => ['1'],
		];
	}

	/**
	 * Anything but the exact string 'true' keeps the table and counts nothing.
	 *
	 * @param string $complete The recorded completion flag.
	 *
	 * @return void
	 */
	#[DataProvider('incompleteProvider')]
	public function testAnIncompleteMigrationKeepsTheTable(string $complete): void {
		$schema = $this->schema(true);
		$schema->expects($this->never())->method('dropTable');
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->never())->method('getQueryBuilder');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('Blob migration not complete — skipping openregister_objects table drop');

		$this->runDrop(schema: $schema, complete: $complete, count: null, output: $output, connection: $connection);
	}

	public function testRowsLeftKeepTheTable(): void {
		$schema = $this->schema(true);
		$schema->expects($this->never())->method('dropTable');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('Blob table still has 1 rows — skipping drop');

		$this->runDrop(schema: $schema, complete: 'true', count: ['cnt' => '1'], output: $output);
	}

	public function testAFailedCountKeepsTheTable(): void {
		$schema = $this->schema(true);
		$schema->expects($this->never())->method('dropTable');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('Could not verify blob table is empty — skipping drop');

		$this->runDrop(schema: $schema, complete: 'true', count: new RuntimeException('gone'), output: $output);
	}

	/**
	 * Run changeSchema.
	 *
	 * @param ISchemaWrapper                       $schema     The schema double.
	 * @param string                               $complete   The recorded completion flag.
	 * @param array<string, mixed>|false|\Throwable|null $count The count row, or the error counting.
	 * @param IOutput|null                         $output     Output double.
	 * @param IDBConnection|null                   $connection A connection double to use instead.
	 *
	 * @return ISchemaWrapper|null The schema handed back.
	 */
	private function runDrop(
		ISchemaWrapper $schema,
		string $complete,
		array|false|\Throwable|null $count,
		?IOutput $output = null,
		?IDBConnection $connection = null
	): ?ISchemaWrapper {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('openregister', 'blob_migration_complete', 'false')->willReturn($complete);

		if ($connection === null) {
			$connection = $this->createMock(IDBConnection::class);
			$connection->method('getQueryBuilder')->willReturn($this->countQuery($count));
		}

		$migration = new Version1Date20260313120000($connection, $config, $this->createMock(LoggerInterface::class));
		return $migration->changeSchema($output ?? $this->createMock(IOutput::class), static fn () => $schema, []);
	}

	/**
	 * A query builder double answering the row count.
	 *
	 * @param array<string, mixed>|false|\Throwable|null $count The count row, or the error counting.
	 *
	 * @return IQueryBuilder The double.
	 */
	private function countQuery(array|false|\Throwable|null $count): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->with('COUNT(*) as cnt')->willReturn($this->createMock(IQueryFunction::class));
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->with('openregister_objects')->willReturnSelf();
		if ($count instanceof \Throwable) {
			$qb->method('executeQuery')->willThrowException($count);
			return $qb;
		}

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn($count);
		$qb->method('executeQuery')->willReturn($result);
		return $qb;
	}

	/**
	 * A schema that may hold the blob table.
	 *
	 * @param boolean $hasTable Whether the table exists.
	 *
	 * @return ISchemaWrapper&\PHPUnit\Framework\MockObject\MockObject The double.
	 */
	private function schema(bool $hasTable): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_objects')->willReturn($hasTable);
		return $schema;
	}
}
