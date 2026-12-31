<?php

/**
 * FailedRowExport: missing, numeric and structured cells.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import\RecordImport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Import\RecordImport;

use OCA\OpenRegister\Service\Import\RecordImport\FailedRowExport;
use OCA\OpenRegister\Service\Import\RecordImport\RecordFileReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\RecordImport\FailedRowExport::class)]
class FailedRowExportCellsTest extends TestCase {

	/**
	 * A missing or null value is empty, a number its text, an object JSON; no failed line reads no rows.
	 *
	 * @return void
	 */
	public function testCellsOfEachKindAndNoRowsWithoutAPlacedFailure(): void {
		$reader = $this->createMock(RecordFileReader::class);
		$reader->method('columns')->willReturn(['a', 'b', 'c', 'd']);
		$reader->method('rows')->willReturnCallback(
			static function (): \Generator {
				yield ['line' => 3, 'values' => ['a' => null, 'b' => 4.5, 'c' => (object) ['k' => 'é/x']]];
			}
		);

		$export = new FailedRowExport($reader);
		$failures = [['line' => 3, 'reason' => 'bad'], ['line' => 3, 'reason' => 'worse'], ['line' => null, 'reason' => 'x']];
		$result = $export->export('/tmp/in.json', 'json', $failures);
		$this->assertSame("a,b,c,d,reason\n,4.5,\"{\"\"k\"\":\"\"é/x\"\"}\",,\"bad; worse\"\n", $result['csv']);
		$this->assertSame(['rows' => 1, 'unplaced' => 1], ['rows' => $result['rows'], 'unplaced' => $result['unplaced']]);

		$none = $export->export('/tmp/in.json', 'json', [['line' => null, 'reason' => 'x']]);
		$this->assertSame("a,b,c,d,reason\n", $none['csv']);
		$this->assertSame(0, $none['rows']);
	}//end testCellsOfEachKindAndNoRowsWithoutAPlacedFailure()
}//end class
