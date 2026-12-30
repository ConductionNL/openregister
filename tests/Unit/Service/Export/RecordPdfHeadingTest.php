<?php

/**
 * Unit tests for RecordPdfHeading.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use OCA\OpenRegister\Service\Export\RecordPdfHeading;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A record's PDF table is titled by its name, else its id, else `Record`.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
#[CoversClass(RecordPdfHeading::class)]
final class RecordPdfHeadingTest extends TestCase {

	/**
	 * The name titles the table; the id is kept for the first row.
	 *
	 * @return void
	 */
	public function testNameTitlesTheTable(): void {
		$heading = new RecordPdfHeading(name: 'Z-2026-0042', uuid: 'uuid-42');

		$this->assertSame(expected: 'Z-2026-0042', actual: $heading->title());
		$this->assertSame(expected: 'uuid-42', actual: $heading->uuid);
	}//end testNameTitlesTheTable()

	/**
	 * Without a name the id titles the table.
	 *
	 * @return void
	 */
	public function testIdTitlesTheTableWithoutAName(): void {
		$this->assertSame(expected: 'uuid-42', actual: (new RecordPdfHeading(name: null, uuid: 'uuid-42'))->title());
	}//end testIdTitlesTheTableWithoutAName()

	/**
	 * Without a name or an id the table is titled `Record`.
	 *
	 * @return void
	 */
	public function testRecordTitlesTheTableWithoutNameOrId(): void {
		$this->assertSame(expected: 'Record', actual: (new RecordPdfHeading(name: null, uuid: null))->title());
	}//end testRecordTitlesTheTableWithoutNameOrId()
}//end class
