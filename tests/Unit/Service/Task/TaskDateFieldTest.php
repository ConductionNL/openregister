<?php

/**
 * TaskDateField: absent passes as null, dates and ISO strings parse, junk is refused by field name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use DateTime;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Task\TaskDateField;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Task\TaskDateField
 */
class TaskDateFieldTest extends TestCase {

	public function testAbsentValuesAreNull(): void {
		$field = new TaskDateField();
		$this->assertNull($field->parse(value: null, field: 'dueAt'));
		$this->assertNull($field->parse(value: '', field: 'dueAt'));
	}

	public function testADateTimePassesUnchanged(): void {
		$date = new DateTime('2026-12-28T10:00:00+00:00');
		$this->assertSame($date, (new TaskDateField())->parse(value: $date, field: 'dueAt'));
	}

	public function testAnIsoStringParses(): void {
		$parsed = (new TaskDateField())->parse(value: '2026-12-28T10:00:00+00:00', field: 'dueAt');
		$this->assertSame('2026-12-28T10:00:00+00:00', $parsed->format('c'));
	}

	public function testAStringThatIsNoDateIsRefusedByFieldName(): void {
		$this->expectException(TaskValidationException::class);
		$this->expectExceptionMessage("Field 'expiresAt' does not parse as a date.");
		(new TaskDateField())->parse(value: 'not a date', field: 'expiresAt');
	}

	public function testANonStringNonDateIsRefused(): void {
		$this->expectException(TaskValidationException::class);
		$this->expectExceptionMessage("Field 'startAt' does not parse as a date.");
		(new TaskDateField())->parse(value: 12345, field: 'startAt');
	}
}
