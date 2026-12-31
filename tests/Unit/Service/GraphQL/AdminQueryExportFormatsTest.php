<?php

/**
 * What the admin query console downloads: the table it flattens a result to,
 * and that table as CSV (BOM, header, formula guard, column order) and JSON.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\GraphQL
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/admin-query-console/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\GraphQL;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\GraphQL\AdminQueryExport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * AdminQueryExport::tableOf, toCsv and toJson.
 */
#[CoversClass(\OCA\OpenRegister\Service\GraphQL\AdminQueryExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\SpreadsheetCell::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CsvCell::class)]
class AdminQueryExportFormatsTest extends TestCase {

	public function testEdgesAreUnwrappedToTheirNodes(): void {
		$table = (new AdminQueryExport())->tableOf(['data' => ['zaken' => ['edges' => [
			['node' => ['id' => 1]],
			['id' => 2],
			'loose',
		]]]]);

		$this->assertSame([['id' => 1], ['id' => 2], ['' => 'loose']], $table['rows']);
	}//end testEdgesAreUnwrappedToTheirNodes()

	public function testNestedRecordsFlattenToDottedColumnsInFirstSeenOrder(): void {
		$table = (new AdminQueryExport())->tableOf(['data' => ['count' => 2, 'zaken' => [
			['id' => 1, 'owner' => ['name' => 'Anna', 'org' => ['kvk' => '123']]],
			['id' => 2, 'tags' => ['a', 'b'], 'owner' => ['name' => 'Bert']],
		]]]);

		$this->assertSame(['id', 'owner.name', 'owner.org.kvk', 'tags'], $table['columns']);
		$this->assertSame(
			[
				['id' => 1, 'owner.name' => 'Anna', 'owner.org.kvk' => '123'],
				['id' => 2, 'tags' => '["a","b"]', 'owner.name' => 'Bert'],
			],
			$table['rows']
		);
	}//end testNestedRecordsFlattenToDottedColumnsInFirstSeenOrder()

	public function testTheCsvStartsWithABomAndOrdersEveryRowByTheColumns(): void {
		$csv = (new AdminQueryExport())->toCsv([
			'columns' => ['id', 'name'],
			'rows'    => [['name' => 'Anna', 'id' => 1], ['id' => 2]],
		]);

		$this->assertSame("\xEF\xBB\xBFid,name\n1,Anna\n2,\n", $csv);
	}//end testTheCsvStartsWithABomAndOrdersEveryRowByTheColumns()

	public function testTheCsvGuardsFormulaCellsAndHeaders(): void {
		$csv = (new AdminQueryExport())->toCsv([
			'columns' => ['=cmd'],
			'rows'    => [['=cmd' => '=HYPERLINK("x")'], ['=cmd' => '-5']],
		]);

		$this->assertSame("\xEF\xBB\xBF'=cmd\n\"'=HYPERLINK(\"\"x\"\")\"\n-5\n", $csv);
	}//end testTheCsvGuardsFormulaCellsAndHeaders()

	public function testTheJsonIsTheRowsWithSlashesAndUnicodeKept(): void {
		$json = (new AdminQueryExport())->toJson([
			'columns' => ['url', 'name'],
			'rows'    => [['url' => 'https://a.nl/b', 'name' => 'Zoë']],
		]);

		$this->assertSame('[{"url":"https://a.nl/b","name":"Zoë"}]', $json);
	}//end testTheJsonIsTheRowsWithSlashesAndUnicodeKept()

	public function testAnEmptyTableIsAnEmptyJsonList(): void {
		$this->assertSame('[]', (new AdminQueryExport())->toJson(['columns' => [], 'rows' => []]));
	}//end testAnEmptyTableIsAnEmptyJsonList()
}//end class
