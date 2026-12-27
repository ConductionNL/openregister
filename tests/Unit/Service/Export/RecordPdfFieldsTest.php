<?php

/**
 * Unit tests for RecordPdfFields.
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

use OCA\OpenRegister\Service\Export\RecordPdfFields;
use PHPUnit\Framework\TestCase;

/**
 * The field reads of one record's PDF pass the read check and the value through.
 *
 * @covers \OCA\OpenRegister\Service\Export\RecordPdfFields
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfFieldsTest extends TestCase {

	/**
	 * The read check and the value are asked for the field named, and answered as given.
	 *
	 * @return void
	 */
	public function testReadsAreAskedPerField(): void {
		$fields = new RecordPdfFields(
			readable: static fn (string $name): bool => $name === 'titel',
			value: static fn (string $name): ?string => ['titel' => 'Bouwvergunning'][$name] ?? null
		);

		$this->assertTrue($fields->readable(name: 'titel'));
		$this->assertFalse($fields->readable(name: 'bsn'));
		$this->assertSame('Bouwvergunning', $fields->value(name: 'titel'));
		$this->assertNull($fields->value(name: 'bsn'));
	}//end testReadsAreAskedPerField()

	/**
	 * A read check that answers anything but exactly true leaves the field unreadable.
	 *
	 * @return void
	 */
	public function testOnlyExactlyTrueIsReadable(): void {
		$fields = new RecordPdfFields(
			readable: static fn (string $name): mixed => match ($name) {
				'one' => 1,
				'yes' => 'yes',
				default => null,
			},
			value: static fn (string $name): ?string => null
		);

		$this->assertFalse($fields->readable(name: 'one'));
		$this->assertFalse($fields->readable(name: 'yes'));
		$this->assertFalse($fields->readable(name: 'other'));
	}//end testOnlyExactlyTrueIsReadable()
}//end class
