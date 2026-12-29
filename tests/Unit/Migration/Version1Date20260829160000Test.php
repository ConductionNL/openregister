<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260829160000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The schema-level drop of the thirteen old Dutch processing-activity columns.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260829160000::class)]
class Version1Date20260829160000Test extends TestCase {
	use SchemaTableMockTrait;

	private const DUTCH = [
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

	public function testEveryDutchColumnIsDroppedAndCounted(): void {
		$dropped = [];
		$schema  = $this->schemaWith(array_merge(self::DUTCH, ['name', 'purpose']), $dropped);
		$output  = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with(
			'Dropped 13 Dutch column(s) from openregister_verwerkingsactiviteiten that '
			. 'postSchemaChange could not reach on a schema-only install.'
		);

		$this->assertSame($schema, (new Version1Date20260829160000())->changeSchema($output, static fn () => $schema, []));
		$this->assertSame(self::DUTCH, $dropped);
	}

	public function testOnlyTheDutchColumnsStillThereAreDropped(): void {
		$dropped = [];
		$schema  = $this->schemaWith(['name', 'doelbinding', 'contactgegevens_fg'], $dropped);
		$output  = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringStartsWith('Dropped 2 Dutch column(s)'));

		(new Version1Date20260829160000())->changeSchema($output, static fn () => $schema, []);
		$this->assertSame(['doelbinding', 'contactgegevens_fg'], $dropped);
	}

	public function testAnEnglishOnlyTableIsLeftQuietly(): void {
		$dropped = [];
		$schema  = $this->schemaWith(['name', 'description', 'purpose'], $dropped);
		$output  = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->assertSame($schema, (new Version1Date20260829160000())->changeSchema($output, static fn () => $schema, []));
		$this->assertSame([], $dropped);
	}

	public function testAMissingTableIsLeft(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20260829160000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	/**
	 * A schema whose processing-activity table holds the given columns, recording drops.
	 *
	 * @param array<int, string> $columns The columns present.
	 * @param array<int, string> $dropped Drops, collected.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schemaWith(array $columns, array &$dropped): ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('dropColumn')->willReturnCallback(static function (string $name) use (&$dropped, $table) {
			$dropped[] = $name;
			return $table;
		});
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_verwerkingsactiviteiten')->willReturn(true);
		$schema->method('getTable')->with('openregister_verwerkingsactiviteiten')->willReturn($table);
		return $schema;
	}
}
