<?php

/**
 * FailedRowExport: boolean cells are written as words.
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
class FailedRowExportBooleansTest extends TestCase {

	/**
	 * A failed row whose reader gave booleans carries them as true and false.
	 *
	 * @return void
	 */
	public function testBooleansAreWrittenAsWords(): void {
		$reader = $this->createMock(RecordFileReader::class);
		$reader->method('columns')->with('/tmp/in.json', 'json')->willReturn(['active', 'archived']);
		$reader->method('rows')->willReturnCallback(
			static function (): \Generator {
				yield ['line' => 1, 'values' => ['active' => true, 'archived' => false]];
				yield ['line' => 2, 'values' => ['active' => false, 'archived' => false]];
			}
		);

		$result = (new FailedRowExport($reader))->export('/tmp/in.json', 'json', [['line' => 1, 'reason' => 'no owner']]);

		$this->assertSame("active,archived,reason\ntrue,false,\"no owner\"\n", $result['csv']);
		$this->assertSame(1, $result['rows']);
	}//end testBooleansAreWrittenAsWords()
}//end class
