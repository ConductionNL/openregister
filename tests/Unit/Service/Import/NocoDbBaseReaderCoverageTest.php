<?php

/**
 * NocoDbBaseReader: the cell shapes a hand-built or API-read export may carry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\NocoDbBaseReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NocoDbBaseReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseExportDocuments::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseViewNames::class)]
final class NocoDbBaseReaderCoverageTest extends TestCase {

	private ?string $path = null;

	protected function tearDown(): void {
		if ($this->path !== null) {
			@unlink($this->path);
		}
	}

	public function testOddCellsAndColumnsReadAsNeutralValues(): void {
		$this->path = (string) tempnam(sys_get_temp_dir(), 'or_nocotest_');
		file_put_contents($this->path, json_encode([
			'title' => 'Proef',
			'tables' => [[
				'id' => 'm1',
				'title' => 'Metingen',
				'columns' => [
					'not a column',
					['title' => 'Id', 'uidt' => 'ID', 'pk' => true],
					['title' => 'Tags', 'uidt' => 'MultiSelect'],
					['title' => 'Aantal', 'uidt' => 'Number'],
					['title' => 'Gewicht', 'uidt' => 'Decimal'],
					['title' => 'Buren', 'uidt' => 'Links', 'colOptions' => ['type' => 'mm', 'fk_related_model_id' => 'm1']],
				],
				'views' => 'not a list',
				'records' => [
					['Id' => 1, 'Tags' => ['a', 2], 'Aantal' => 'n.v.t.', 'Gewicht' => '2.5', 'Buren' => 3],
					['Id' => 2, 'Tags' => 'x, ,y', 'Aantal' => '7', 'Gewicht' => 'zwaar', 'Buren' => [['Id' => 1]]],
				],
			]],
		]));

		$table = (new NocoDbBaseReader())->read($this->path)->table('Metingen');

		$this->assertSame(['Tags', 'Aantal', 'Gewicht', 'Buren'], array_map(static fn ($column): string => $column->name, $table->columns));
		$this->assertSame([], $table->views, 'views that are not a list read as none');
		$this->assertSame(['Tags' => ['a', '2'], 'Aantal' => 'n.v.t.', 'Gewicht' => 2.5, 'Buren' => []], $table->rows['1']);
		$this->assertSame(['Tags' => ['x', 'y'], 'Aantal' => 7, 'Gewicht' => 'zwaar', 'Buren' => ['1']], $table->rows['2']);
	}

	public function testRowsWithoutAPrimaryKeyAndLinkShapesReadAsRowIds(): void {
		$this->path = (string) tempnam(sys_get_temp_dir(), 'or_nocotest_');
		file_put_contents($this->path, json_encode([
			'title' => 'Proef',
			'tables' => [[
				'id' => 'm1',
				'title' => 'Buren',
				'columns' => [
					['title' => 'Naam', 'uidt' => 'SingleLineText'],
					['title' => 'Buur', 'uidt' => 'LinkToAnotherRecord', 'colOptions' => ['type' => 'bt', 'fk_related_model_id' => 'm1']],
					['title' => 'Terug', 'uidt' => 'Links', 'colOptions' => ['type' => 'hm', 'fk_related_model_id' => 'm1']],
				],
				'records' => [
					'not a record',
					['Naam' => 'a', 'Buur' => ['id' => 7]],
					['Naam' => 'b', 'Buur' => [5, ['Id' => null], ['nested' => true], 'x']],
				],
			]],
		]));

		$set   = (new NocoDbBaseReader())->read($this->path);
		$table = $set->table('Buren');

		$this->assertSame('Proef', $set->name);
		$this->assertSame(['Naam', 'Buur'], array_map(static fn ($column): string => $column->name, $table->columns));
		$this->assertSame(['0', '1'], array_map('strval', array_keys($table->rows)), 'without a primary key a row is keyed by its position');
		$this->assertSame(['Naam' => 'a', 'Buur' => ['7']], $table->rows['0']);
		$this->assertSame(['Naam' => 'b', 'Buur' => ['5', 'x']], $table->rows['1']);
	}

	public function testAFileWithoutABaseIsRefused(): void {
		$this->path = (string) tempnam(sys_get_temp_dir(), 'or_nocotest_');
		file_put_contents($this->path, json_encode(['title' => 'Geen basis', 'tables' => ['m1' => ['columns' => []]]]));

		$this->expectException(\InvalidArgumentException::class);
		(new NocoDbBaseReader())->read($this->path);
	}
}
