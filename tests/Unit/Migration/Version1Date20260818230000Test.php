<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260818230000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The rename of the processing-activity columns from Dutch to English.
 *
 * Pins the new columns and their types, the copy from each old column, the legal-basis value
 * remap with its unchanged fallback for unknown values, and the raw drop of the old columns.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260818230000::class)]
class Version1Date20260818230000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_verwerkingsactiviteiten';

	private const OLD = [
		'naam',
		'beschrijving',
		'doelbinding',
		'rechtsgrond',
		'categorieen_betrokkenen',
		'categorieen_persoonsgegevens',
		'bewaartermijn',
		'ontvangers',
		'doorgifte_buiten_eu',
		'technische_maatregelen',
		'organisatorische_maatregelen',
		'verwerkingsverantwoordelijke',
		'contactgegevens_fg',
	];

	private const NEW = [
		'name',
		'description',
		'purpose',
		'legal_basis',
		'data_subject_categories',
		'personal_data_categories',
		'retention_period',
		'recipients',
		'international_transfers',
		'technical_measures',
		'organisational_measures',
		'controller',
		'dpo_contact_details',
	];

	/**
	 * Statements sent, with their parameters.
	 *
	 * @var array<int, array{0: string, 1: array}>
	 */
	private array $statements = [];

	public function testChangeSchemaWithoutTheTableChangesNothing(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with(self::TABLE)->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$migration = new Version1Date20260818230000($this->createMock(IDBConnection::class));
		$this->assertSame($schema, $migration->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	public function testChangeSchemaAddsOnlyTheMissingEnglishColumnsWithTheOldTypes(): void {
		$added = [];
		$table = $this->table(columns: array_merge(self::OLD, ['name', 'purpose']));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use (&$added) {
			$added[$name] = [$type, $options];
			return $this->createColumnMock();
		});

		$migration = new Version1Date20260818230000($this->createMock(IDBConnection::class));
		$migration->changeSchema($this->createMock(IOutput::class), fn () => $this->schema($table), []);

		$this->assertSame(array_values(array_diff(self::NEW, ['name', 'purpose'])), array_keys($added));
		$this->assertSame([Types::STRING, ['notnull' => false, 'length' => 64]], $added['legal_basis']);
		$this->assertSame([Types::STRING, ['notnull' => false, 'length' => 64]], $added['retention_period']);
		$this->assertSame([Types::TEXT, ['notnull' => false]], $added['description']);
		$this->assertSame([Types::JSON, ['notnull' => false]], $added['controller']);
		$this->assertSame([Types::JSON, ['notnull' => false]], $added['recipients']);
	}

	public function testPostSchemaChangeWithoutTheTableSendsNothing(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->never())->method('executeStatement');

		(new Version1Date20260818230000($connection))->postSchemaChange($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	public function testEveryOldColumnIsCopiedThenDropped(): void {
		$this->runPost(columns: array_merge(self::OLD, self::NEW), unmapped: 0);

		$copies = array_values(array_filter($this->statementSql(), static fn (string $sql): bool => str_contains($sql, '` = `')));
		$this->assertCount(12, $copies);
		$this->assertSame('UPDATE `*PREFIX*openregister_verwerkingsactiviteiten` SET `name` = `naam`', $copies[0]);
		$this->assertContains('UPDATE `*PREFIX*openregister_verwerkingsactiviteiten` SET `dpo_contact_details` = `contactgegevens_fg`', $copies);
		$this->assertNotContains('UPDATE `*PREFIX*openregister_verwerkingsactiviteiten` SET `legal_basis` = `rechtsgrond`', $copies);

		$drops = array_values(array_filter($this->statementSql(), static fn (string $sql): bool => str_contains($sql, 'DROP COLUMN')));
		$this->assertSame(
			array_map(static fn (string $old): string => 'ALTER TABLE `*PREFIX*openregister_verwerkingsactiviteiten` DROP COLUMN `' . $old . '`', self::OLD),
			$drops
		);
		$this->assertStringContainsString('DROP COLUMN', end($this->statements)[0]);
	}

	public function testTheLegalBasisValuesAreRemapped(): void {
		$this->runPost(columns: ['rechtsgrond', 'legal_basis'], unmapped: 0);

		$remaps = array_values(array_filter($this->statements, static fn (array $s): bool => $s[1] !== []));
		$this->assertSame(
			[
				['consent', 'toestemming'],
				['contract', 'overeenkomst'],
				['legal_obligation', 'wettelijke_verplichting'],
				['vital_interests', 'vitaal_belang'],
				['public_task', 'publieke_taak'],
				['legitimate_interest', 'gerechtvaardigd_belang'],
			],
			array_column($remaps, 1)
		);
		$this->assertSame(
			'UPDATE `*PREFIX*openregister_verwerkingsactiviteiten` SET `legal_basis` = ? WHERE `rechtsgrond` = ?',
			$remaps[0][0]
		);
		$this->assertSame(
			[
				'ALTER TABLE `*PREFIX*openregister_verwerkingsactiviteiten` DROP COLUMN `rechtsgrond`',
			],
			array_values(array_filter($this->statementSql(), static fn (string $sql): bool => str_contains($sql, 'DROP COLUMN')))
		);
	}

	public function testAnUnknownLegalBasisIsCopiedAcrossUnchangedWithAWarning(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')
			->with(
				'2 row(s) had a rechtsgrond value outside the known 6 legal-basis values. '
				. 'Copying it across unchanged into legal_basis rather than dropping it.'
			);

		$this->runPost(columns: ['rechtsgrond', 'legal_basis'], unmapped: '2', output: $output);

		$this->assertContains(
			'UPDATE `*PREFIX*openregister_verwerkingsactiviteiten` SET `legal_basis` = `rechtsgrond` '
			. 'WHERE `legal_basis` IS NULL AND `rechtsgrond` IS NOT NULL',
			$this->statementSql()
		);
	}

	public function testNoUnknownLegalBasisNeedsNoFallback(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');

		$this->runPost(columns: ['rechtsgrond', 'legal_basis'], unmapped: '0', output: $output);

		$this->assertCount(7, $this->statements);
	}

	public function testAnOldColumnWithoutItsNewColumnIsDroppedUncopiedAndAnAbsentOneIsLeft(): void {
		$this->runPost(columns: ['naam', 'beschrijving', 'description'], unmapped: 0);

		$this->assertSame(
			[
				'UPDATE `*PREFIX*openregister_verwerkingsactiviteiten` SET `description` = `beschrijving`',
				'ALTER TABLE `*PREFIX*openregister_verwerkingsactiviteiten` DROP COLUMN `naam`',
				'ALTER TABLE `*PREFIX*openregister_verwerkingsactiviteiten` DROP COLUMN `beschrijving`',
			],
			$this->statementSql()
		);
	}

	/**
	 * Run postSchemaChange against a table holding the given columns.
	 *
	 * @param array<int, string> $columns  Columns the table has.
	 * @param int|string         $unmapped The count of rows with an unknown legal basis.
	 * @param IOutput|null       $output   Output double.
	 *
	 * @return void
	 */
	private function runPost(array $columns, int|string $unmapped, ?IOutput $output = null): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('executeStatement')->willReturnCallback(function (string $sql, array $params = []): int {
			$this->statements[] = [$sql, $params];
			return 1;
		});
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn($unmapped);
		$connection->method('executeQuery')->willReturn($result);

		$schema = $this->schema($this->table(columns: $columns));
		(new Version1Date20260818230000($connection))->postSchemaChange($output ?? $this->createMock(IOutput::class), static fn () => $schema, []);
	}

	/**
	 * The SQL of every statement sent.
	 *
	 * @return array<int, string> The statements.
	 */
	private function statementSql(): array {
		return array_column($this->statements, 0);
	}

	/**
	 * A schema holding the processing-activity table.
	 *
	 * @param mixed $table The table double.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schema(mixed $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with(self::TABLE)->willReturn(true);
		$schema->method('getTable')->with(self::TABLE)->willReturn($table);
		return $schema;
	}

	/**
	 * A table double holding the given columns.
	 *
	 * @param array<int, string> $columns Columns the table has.
	 *
	 * @return mixed The table double.
	 */
	private function table(array $columns): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		return $table;
	}
}
