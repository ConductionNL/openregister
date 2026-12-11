<?php

/**
 * RecordFileReaderTailTest: an empty CSV file has no columns.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import\RecordImport;

use OCA\OpenRegister\Service\Import\RecordImport\RecordFileReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * RecordFileReader::columns() for a file with no lines.
 */
#[CoversClass(RecordFileReader::class)]
class RecordFileReaderTailTest extends TestCase {

	/**
	 * A tabular file with no lines has no header, so no columns.
	 *
	 * @return void
	 */
	public function testAnEmptyCsvHasNoColumns(): void {
		$path = tempnam(sys_get_temp_dir(), 'rec') . '.csv';
		file_put_contents($path, '');

		try {
			$this->assertSame([], (new RecordFileReader())->columns(path: $path, format: RecordFileReader::CSV));
		} finally {
			@unlink($path);
		}
	}//end testAnEmptyCsvHasNoColumns()
}//end class
