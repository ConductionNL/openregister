<?php

/**
 * NocoDbBaseReader reads the cell shapes and odd metadata a base export can carry.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseTable;
use OCA\OpenRegister\Service\Import\NocoDbBaseReader;
use PHPUnit\Framework\TestCase;

/**
 * Cell values and table metadata no NocoDbConnectionTest export carries.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class NocoDbBaseReaderCellsTest extends TestCase {

	/** @var list<string> */
	private array $files = [];

	protected function tearDown(): void {
		foreach ($this->files as $path) {
			@unlink($path);
		}
	}

	/**
	 * Read a one-table export holding the given columns, records and views.
	 *
	 * @param list<mixed>  $columns The table's columns.
	 * @param list<mixed>  $records The table's records.
	 * @param mixed        $views   The table's views.
	 */
	private function table(array $columns, array $records, mixed $views=[]): BaseTable {
		$path = tempnam(sys_get_temp_dir(), 'or_noco_cells_');
		file_put_contents($path, (string) json_encode([
			'title'  => 'Basis',
			'tables' => [['id' => 'mt', 'title' => 'Meldingen', 'columns' => $columns, 'views' => $views, 'records' => $records]],
		]));
		$this->files[] = $path;

		return (new NocoDbBaseReader())->read(filePath: $path)->tables['Meldingen'];
	}

	public function testAColumnThatIsNoObjectIsLeftOut(): void {
		$table = $this->table(['Naam', null, ['id' => 'c1', 'title' => 'Naam', 'uidt' => 'SingleLineText']], [['Id' => 1, 'Naam' => 'Anna']]);

		$this->assertSame(['Naam'], array_map(static fn (BaseColumn $column): string => $column->name, $table->columns));
		$this->assertSame(['1' => ['Naam' => 'Anna']], $table->rows);
	}

	public function testViewsThatAreNoListReadAsNoViews(): void {
		$this->assertSame([], $this->table([], [['Id' => 1]], 'Grid')->views);
	}

	public function testDecimalCurrencyPercentAndDurationCellsAreFractionalNumbers(): void {
		$columns = [];
		foreach (['Decimal', 'Currency', 'Percent', 'Duration'] as $type) {
			$columns[] = ['id' => $type, 'title' => $type, 'uidt' => $type];
		}

		$table = $this->table($columns, [['Id' => 1, 'Decimal' => '2.5', 'Currency' => 10, 'Percent' => '12', 'Duration' => 'lang']]);

		$this->assertSame(['Decimal' => 2.5, 'Currency' => 10.0, 'Percent' => 12.0, 'Duration' => 'lang'], $table->rows['1']);
		$this->assertSame(BaseColumn::TYPE_NUMBER, $table->columns[0]->type);
	}

	public function testAWholeNumberCellThatIsNotNumericIsKeptAsGiven(): void {
		$table = $this->table([['id' => 'c', 'title' => 'Inwoners', 'uidt' => 'Number']], [['Id' => 1, 'Inwoners' => 'onbekend'], ['Id' => 2, 'Inwoners' => '42']]);

		$this->assertSame(['onbekend', 42], [$table->rows['1']['Inwoners'], $table->rows['2']['Inwoners']]);
	}

	public function testAMultiSelectGivenAsAListKeepsItsLabelsAsText(): void {
		$table = $this->table([['id' => 'c', 'title' => 'Labels', 'uidt' => 'MultiSelect']], [['Id' => 1, 'Labels' => ['spoed', 7]], ['Id' => 2, 'Labels' => 'a, ,b']]);

		$this->assertSame([['spoed', '7'], ['a', 'b']], [$table->rows['1']['Labels'], $table->rows['2']['Labels']]);
	}

	public function testALinkCellThatIsABareCountLinksNothing(): void {
		$columns = [['id' => 'c', 'title' => 'Wijk', 'uidt' => 'Links', 'colOptions' => ['type' => 'mm', 'fk_related_model_id' => 'mt']]];

		$table = $this->table($columns, [['Id' => 1, 'Wijk' => 3], ['Id' => 2, 'Wijk' => ['Id' => 1]], ['Id' => 3, 'Wijk' => [['id' => 2], 5, ['x' => 1]]]]);

		$this->assertSame([[], ['1'], ['2', '5']], array_column(array_values($table->rows), 'Wijk'));
	}
}
