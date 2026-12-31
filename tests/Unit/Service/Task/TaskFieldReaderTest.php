<?php

/**
 * The date and checklist reading TaskBuilder hands to TaskFieldReader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use DateTime;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Task\TaskFieldReader;
use PHPUnit\Framework\TestCase;

/**
 * Pins what a date field and a checklist accept and what they refuse by name.
 */
class TaskFieldReaderTest extends TestCase {

	/**
	 * An absent or empty date reads as null.
	 *
	 * @return void
	 */
	public function testAbsentDateIsNull(): void {
		$this->assertNull(actual: TaskFieldReader::date(value: null, field: 'dueAt'));
		$this->assertNull(actual: TaskFieldReader::date(value: '', field: 'dueAt'));
	}//end testAbsentDateIsNull()

	/**
	 * A DateTime passes as it is and an ISO string parses to the same instant.
	 *
	 * @return void
	 */
	public function testDateTimeAndIsoStringParse(): void {
		$given = new DateTime('2026-12-28T10:00:00+00:00');

		$this->assertSame(expected: $given, actual: TaskFieldReader::date(value: $given, field: 'dueAt'));
		$this->assertSame(
			expected: $given->getTimestamp(),
			actual: TaskFieldReader::date(value: '2026-12-28T10:00:00+00:00', field: 'dueAt')->getTimestamp()
		);
	}//end testDateTimeAndIsoStringParse()

	/**
	 * Junk and non-string values refuse, and the message names the field.
	 *
	 * @return void
	 */
	public function testUnparsableDateRefusesNamingTheField(): void {
		foreach (['not a date', 42, ['2026-12-28']] as $junk) {
			try {
				TaskFieldReader::date(value: $junk, field: 'expiresAt');
				$this->fail(message: 'A value that is not a date must be refused.');
			} catch (TaskValidationException $exception) {
				$this->assertSame(expected: "Field 'expiresAt' does not parse as a date.", actual: $exception->getMessage());
			}
		}
	}//end testUnparsableDateRefusesNamingTheField()

	/**
	 * No checklist reads as null; items are typed with defaults for the optional keys.
	 *
	 * @return void
	 */
	public function testChecklistItemsAreTyped(): void {
		$this->assertNull(actual: TaskFieldReader::checklist(value: null));
		$this->assertSame(expected: [], actual: TaskFieldReader::checklist(value: []));
		$this->assertSame(
			expected: [
				['id' => '1', 'label' => 'Call', 'description' => null, 'checked' => false],
				['id' => '2', 'label' => 'Mail', 'description' => 'text', 'checked' => true],
			],
			actual: TaskFieldReader::checklist(
				value: [
					'a' => ['id' => 1, 'label' => 'Call'],
					'b' => ['id' => '2', 'label' => 'Mail', 'description' => 'text', 'checked' => 1],
				]
			)
		);
	}//end testChecklistItemsAreTyped()

	/**
	 * A string holding JSON is refused by name.
	 *
	 * @return void
	 */
	public function testChecklistStringIsRefused(): void {
		$this->expectException(exception: TaskValidationException::class);
		$this->expectExceptionMessage(message: 'not a string containing JSON');

		TaskFieldReader::checklist(value: '[{"id":"1","label":"Call"}]');
	}//end testChecklistStringIsRefused()

	/**
	 * A scalar that is not an array is refused.
	 *
	 * @return void
	 */
	public function testChecklistScalarIsRefused(): void {
		$this->expectException(exception: TaskValidationException::class);
		$this->expectExceptionMessage(message: 'must be a typed array');

		TaskFieldReader::checklist(value: 5);
	}//end testChecklistScalarIsRefused()

	/**
	 * An item without an id or a label is refused.
	 *
	 * @return void
	 */
	public function testChecklistItemWithoutIdOrLabelIsRefused(): void {
		foreach ([['label' => 'Call'], ['id' => '1'], ['id' => ' ', 'label' => 'Call'], 'text'] as $item) {
			try {
				TaskFieldReader::checklist(value: [$item]);
				$this->fail(message: 'An item without an id and a label must be refused.');
			} catch (TaskValidationException $exception) {
				$this->assertSame(expected: 'Every checklist item requires an id and a label.', actual: $exception->getMessage());
			}
		}
	}//end testChecklistItemWithoutIdOrLabelIsRefused()
}//end class
