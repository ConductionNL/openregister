<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Import\DryRunBatch;
use PHPUnit\Framework\TestCase;

/**
 * A dry-run batch shapes the error of a refused row like a real import's validation error.
 */
class DryRunBatchTest extends TestCase {
	/**
	 * A batch from a source with rows names the row first, then the object, the message and the type.
	 *
	 * @return void
	 */
	public function testAnErrorFromARowSourceNamesItsRow(): void {
		$batch = new DryRunBatch(objects: [['title' => 'A'], ['title' => '']], schema: new Schema(), startTime: 0.0, rows: [0 => 2, 1 => 3]);

		$error = $batch->errorFor(index: 1, message: 'title is required');

		$this->assertSame(
			expected: ['row' => 3, 'object' => ['title' => ''], 'error' => 'title is required', 'type' => 'ValidationException'],
			actual: $error
		);
	}//end testAnErrorFromARowSourceNamesItsRow()

	/**
	 * A batch without rows (a JSON source) leaves `row` out.
	 *
	 * @return void
	 */
	public function testAnErrorWithoutRowsHasNoRow(): void {
		$batch = new DryRunBatch(objects: [['title' => '']], schema: new Schema(), startTime: 0.0);

		$error = $batch->errorFor(index: 0, message: 'title is required');

		$this->assertArrayNotHasKey(key: 'row', array: $error);
		$this->assertSame(expected: ['title' => ''], actual: $error['object']);
	}//end testAnErrorWithoutRowsHasNoRow()

	/**
	 * An index outside the batch gives an empty object rather than failing.
	 *
	 * @return void
	 */
	public function testAnUnknownIndexGivesAnEmptyObject(): void {
		$batch = new DryRunBatch(objects: [], schema: new Schema(), startTime: 0.0, rows: [0 => 2]);

		$error = $batch->errorFor(index: 5, message: 'gone');

		$this->assertSame(expected: ['object' => [], 'error' => 'gone', 'type' => 'ValidationException'], actual: $error);
	}//end testAnUnknownIndexGivesAnEmptyObject()
}//end class
