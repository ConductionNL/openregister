<?php

/**
 * Two small value objects of the formats: a recurrence window and a property with its format
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Formats
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Formats;


use DateTimeImmutable;
use OCA\OpenRegister\Formats\FormattedProperty;
use OCA\OpenRegister\Formats\RecurrenceWindow;
use PHPUnit\Framework\TestCase;

/**
 * `RecurrenceWindow` and `FormattedProperty` tested on their own rather than
 * only through the extended field-type validator.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class FormatValueObjectsTest extends TestCase {

	/**
	 * A recurrence window keeps its rule, count and start; without a start
	 * it has none.
	 *
	 * @return void
	 */
	public function testARecurrenceWindowKeepsRuleCountAndStart(): void {
		$start  = new DateTimeImmutable('2026-12-07T09:00:00Z');
		$window = new RecurrenceWindow('FREQ=WEEKLY;COUNT=4', 4, $start);
		$open   = new RecurrenceWindow('FREQ=DAILY', 0);

		$this->assertSame('FREQ=WEEKLY;COUNT=4', $window->rrule);
		$this->assertSame(4, $window->count);
		$this->assertSame($start, $window->start);
		$this->assertNull($open->start);
	}//end testARecurrenceWindowKeepsRuleCountAndStart()

	/**
	 * A formatted property keeps its name and format; without a format it
	 * has none.
	 *
	 * @return void
	 */
	public function testAFormattedPropertyKeepsNameAndFormat(): void {
		$withFormat = new FormattedProperty('telefoon', 'nl-phone');
		$plain      = new FormattedProperty('naam');

		$this->assertSame('telefoon', $withFormat->name);
		$this->assertSame('nl-phone', $withFormat->format);
		$this->assertSame('naam', $plain->name);
		$this->assertNull($plain->format);
	}//end testAFormattedPropertyKeepsNameAndFormat()
}//end class
