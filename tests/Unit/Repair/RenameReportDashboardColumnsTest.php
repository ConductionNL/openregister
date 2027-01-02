<?php

/**
 * Tests for the report dashboard column migration: stored dashboards keep their
 * title and description when the schema properties move from Dutch to English names.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.openregister.app
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\RenameReportDashboardColumns;
use OCP\DB\Exception;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A result that yields a fixed list of scalars.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.openregister.app
 */
final class ReportColumnsFakeResult implements IResult {
	/**
	 * @param array<int, mixed> $rows Rows this result yields.
	 */
	public function __construct(private array $rows = []) {
	}//end __construct()

	/**
	 * @return bool
	 */
	public function closeCursor(): bool {
		return true;
	}//end closeCursor()

	/**
	 * @param int $fetchMode Ignored.
	 *
	 * @return mixed
	 */
	public function fetch(int $fetchMode = 2): mixed {
		return array_shift($this->rows);
	}//end fetch()

	/**
	 * @param int $fetchMode Ignored.
	 *
	 * @return array<int, mixed>
	 */
	public function fetchAll(int $fetchMode = 2): array {
		return $this->rows;
	}//end fetchAll()

	/**
	 * @return mixed
	 */
	public function fetchColumn(): mixed {
		return ($this->rows[0] ?? false);
	}//end fetchColumn()

	/**
	 * @return mixed
	 */
	public function fetchOne(): mixed {
		return ($this->rows[0] ?? false);
	}//end fetchOne()

	/**
	 * @return array<string, mixed>|false
	 */
	public function fetchAssociative(): array|false {
		$row = array_shift($this->rows);
		return (is_array($row) === true ? $row : false);
	}//end fetchAssociative()

	/**
	 * @return array<int, mixed>|false
	 */
	public function fetchNumeric(): array|false {
		$row = array_shift($this->rows);
		return (is_array($row) === true ? array_values($row) : false);
	}//end fetchNumeric()

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function fetchAllAssociative(): array {
		return array_values(array_filter($this->rows, 'is_array'));
	}//end fetchAllAssociative()

	/**
	 * @return array<int, array<int, mixed>>
	 */
	public function fetchAllNumeric(): array {
		return array_map('array_values', array_values(array_filter($this->rows, 'is_array')));
	}//end fetchAllNumeric()

	/**
	 * @return array<int, mixed>
	 */
	public function fetchFirstColumn(): array {
		return array_values($this->rows);
	}//end fetchFirstColumn()

	/**
	 * @return \Traversable<int, array<int, mixed>>
	 */
	public function iterateNumeric(): \Traversable {
		return new \ArrayIterator($this->fetchAllNumeric());
	}//end iterateNumeric()

	/**
	 * @return \Traversable<int, array<string, mixed>>
	 */
	public function iterateAssociative(): \Traversable {
		return new \ArrayIterator($this->fetchAllAssociative());
	}//end iterateAssociative()

	/**
	 * @return int
	 */
	public function rowCount(): int {
		return count($this->rows);
	}//end rowCount()
}//end class

/**
 * A prepared statement over a fixed set of information_schema rows.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.openregister.app
 */
final class ReportColumnsFakeStatement implements IPreparedStatement {
	/** @var array<string, mixed> Values bound by the caller. */
	public array $bound = [];

	/** @var array<int, array<string, string>> Rows still to yield. */
	private array $rows = [];

	/**
	 * @param callable $rowsFor Given the bound values, return the rows to yield.
	 */
	public function __construct(private $rowsFor) {
	}//end __construct()

	/**
	 * @return bool
	 */
	public function closeCursor(): bool {
		return true;
	}//end closeCursor()

	/**
	 * @param int $fetchMode Ignored.
	 *
	 * @return mixed
	 */
	public function fetch(int $fetchMode = 2): mixed {
		$row = array_shift($this->rows);
		return ($row ?? false);
	}//end fetch()

	/**
	 * @param int $fetchMode Ignored.
	 *
	 * @return array<int, mixed>
	 */
	public function fetchAll(int $fetchMode = 2): array {
		$rows = $this->rows;
		$this->rows = [];
		return $rows;
	}//end fetchAll()

	/**
	 * @return mixed
	 */
	public function fetchColumn(): mixed {
		return false;
	}//end fetchColumn()

	/**
	 * @return mixed
	 */
	public function fetchOne(): mixed {
		return false;
	}//end fetchOne()

	/**
	 * @param mixed $param Placeholder name.
	 * @param mixed $value Bound value.
	 * @param mixed $type  Ignored.
	 *
	 * @return bool
	 */
	public function bindValue($param, $value, $type = null): bool {
		$this->bound[(string)$param] = $value;
		return true;
	}//end bindValue()

	/**
	 * @param mixed $param    Placeholder name.
	 * @param mixed $variable Bound variable.
	 * @param mixed $type     Ignored.
	 * @param mixed $length   Ignored.
	 *
	 * @return bool
	 */
	public function bindParam($param, &$variable, $type = null, $length = null): bool {
		$this->bound[(string)$param] = $variable;
		return true;
	}//end bindParam()

	/**
	 * Resolve the rows now that the bindings are known.
	 *
	 * @param mixed $params Ignored.
	 *
	 * @return IResult
	 */
	public function execute($params = null): IResult {
		$this->rows = ($this->rowsFor)($this->bound);
		return new ReportColumnsFakeResult([]);
	}//end execute()

	/**
	 * @return int
	 */
	public function rowCount(): int {
		return count($this->rows);
	}//end rowCount()
}//end class

#[CoversClass(\OCA\OpenRegister\Repair\RenameReportDashboardColumns::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\ColumnMove::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\DutchColumnCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\ColumnMover::class)]
class RenameReportDashboardColumnsTest extends TestCase {
	/** @var array<int, string> Every statement the step executed. */
	private array $executed = [];

	/** @var array<int, string> Messages the step wrote to the repair output. */
	private array $info = [];

	/** @var array<int, string> Slugs the register lookup was asked for. */
	private array $slugsAsked = [];

	/**
	 * Build the step over a described database.
	 *
	 * @param array<int, int>              $registerIds Ids the register lookup returns.
	 * @param array<int, string>           $tables      Table names information_schema reports.
	 * @param array<string, array<string>> $columns     Column names per table.
	 * @param string|null                  $failOn      Substring of a statement that should fail.
	 *
	 * @return RenameReportDashboardColumns
	 */
	private function step(array $registerIds, array $tables, array $columns, ?string $failOn = null): RenameReportDashboardColumns {
		$this->executed = [];
		$this->info = [];
		$this->slugsAsked = [];

		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params = []) use ($registerIds): IResult {
				$this->slugsAsked[] = (string)($params[0] ?? '');
				return new ReportColumnsFakeResult($registerIds);
			}
		);
		$db->method('prepare')->willReturnCallback(
			static function (string $sql) use ($tables, $columns): IPreparedStatement {
				if (str_contains($sql, 'information_schema.tables') === true) {
					return new ReportColumnsFakeStatement(
						static fn (): array => array_map(static fn (string $t): array => ['name' => $t], $tables)
					);
				}

				return new ReportColumnsFakeStatement(
					static fn (array $bound): array => array_map(
						static fn (string $c): array => ['name' => $c],
						($columns[(string)($bound['table'] ?? '')] ?? [])
					)
				);
			}
		);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql) use ($failOn): int {
				if ($failOn !== null && str_contains($sql, $failOn) === true) {
					throw new Exception('statement rejected');
				}

				$this->executed[] = $sql;
				return 1;
			}
		);
		$platform = new class {
			/**
			 * @param string $identifier Identifier to quote.
			 *
			 * @return string
			 */
			public function quoteSingleIdentifier(string $identifier): string {
				return '"' . $identifier . '"';
			}
		};
		$db->method('getDatabasePlatform')->willReturn($platform);

		return new RenameReportDashboardColumns($db, $this->createMock(LoggerInterface::class));
	}//end step()

	/**
	 * Capture what the step reported.
	 *
	 * @return IOutput
	 */
	private function repairOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->info[] = $message;
			}
		);
		return $output;
	}//end repairOutput()

	/**
	 * The step only looks at the register with the slug `reports`.
	 *
	 * @return void
	 */
	public function testOnlyTheReportsRegisterIsAsked(): void {
		$step = $this->step([], [], []);
		$step->run($this->repairOutput());
		$this->assertSame(['reports'], $this->slugsAsked);
		$this->assertSame([], $this->executed);
		$this->assertStringContainsString('nothing to do', implode(' ', $this->info));
	}//end testOnlyTheReportsRegisterIsAsked()

	/**
	 * Another register's shard table, even with a `titel` column, is left alone.
	 *
	 * @return void
	 */
	public function testAnotherRegistersShardTableIsLeftAlone(): void {
		$reports = 'oc_openregister_table_7_3';
		$other = 'oc_openregister_table_8_3';
		$step = $this->step([7], [$reports, $other], [$reports => ['titel'], $other => ['titel', 'beschrijving']]);
		$step->run($this->repairOutput());

		$this->assertSame(['ALTER TABLE "oc_openregister_table_7_3" RENAME COLUMN "titel" TO "title"'], $this->executed);
	}//end testAnotherRegistersShardTableIsLeftAlone()

	/**
	 * The Dutch columns are renamed when the English ones are absent.
	 *
	 * @return void
	 */
	public function testDutchColumnsAreRenamedToTheEnglishOnes(): void {
		$table = 'oc_openregister_table_7_3';
		$step = $this->step([7], [$table], [$table => ['id', 'titel', 'beschrijving', 'category']]);
		$step->run($this->repairOutput());

		$this->assertSame(
			[
				'ALTER TABLE "oc_openregister_table_7_3" RENAME COLUMN "titel" TO "title"',
				'ALTER TABLE "oc_openregister_table_7_3" RENAME COLUMN "beschrijving" TO "description"',
			],
			$this->executed
		);
		$this->assertStringContainsString('2 renamed', implode(' ', $this->info));
	}//end testDutchColumnsAreRenamedToTheEnglishOnes()

	/**
	 * Where MagicMapper already added an empty English column, the values are copied and the old column stays.
	 *
	 * @return void
	 */
	public function testAnExistingEnglishColumnIsBackFilledNotReplaced(): void {
		$table = 'oc_openregister_table_7_3';
		$step = $this->step([7], [$table], [$table => ['id', 'titel', 'title']]);
		$step->run($this->repairOutput());

		$this->assertSame(
			['UPDATE "oc_openregister_table_7_3" SET "title" = "titel" WHERE "title" IS NULL AND "titel" IS NOT NULL'],
			$this->executed
		);
		$this->assertStringContainsString('1 back-filled', implode(' ', $this->info));
	}//end testAnExistingEnglishColumnIsBackFilledNotReplaced()

	/**
	 * A second run, with only English columns left, changes nothing.
	 *
	 * @return void
	 */
	public function testARepeatRunChangesNothing(): void {
		$table = 'oc_openregister_table_7_3';
		$step = $this->step([7], [$table], [$table => ['id', 'title', 'description']]);
		$step->run($this->repairOutput());

		$this->assertSame([], $this->executed);
	}//end testARepeatRunChangesNothing()

	/**
	 * A rejected statement is swallowed: the upgrade goes on and the column stays as it was.
	 *
	 * @return void
	 */
	public function testARejectedStatementDoesNotAbortTheUpgrade(): void {
		$table = 'oc_openregister_table_7_3';
		$step = $this->step([7], [$table], [$table => ['titel', 'beschrijving']], 'titel');
		$step->run($this->repairOutput());

		$this->assertCount(1, $this->executed);
		$this->assertStringContainsString('RENAME COLUMN "beschrijving" TO "description"', $this->executed[0]);
	}//end testARejectedStatementDoesNotAbortTheUpgrade()
}//end class
