<?php

/**
 * Unit tests for TaskFieldValues.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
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

namespace OCA\OpenRegister\Tests\Unit\Service\Task;


use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Task\TaskFieldValues;
use PHPUnit\Framework\TestCase;

/**
 * The typed fields of a task payload.
 *
 * @covers \OCA\OpenRegister\Service\Task\TaskFieldValues
 * @uses \OCA\OpenRegister\Exception\TaskValidationException
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
 */
class TaskFieldValuesTest extends TestCase {

	/**
	 * A blank string is null and a value is trimmed.
	 *
	 * @return void
	 */
	public function testABlankStringIsNullAndAValueIsTrimmed(): void {
		$values = new TaskFieldValues();

		$this->assertNull($values->stringOrNull(value: '   '));
		$this->assertNull($values->stringOrNull(value: null));
		$this->assertSame('Review', $values->stringOrNull(value: ' Review '));
	}//end testABlankStringIsNullAndAValueIsTrimmed()

	/**
	 * A checklist given as a JSON string is refused.
	 *
	 * @return void
	 */
	public function testAChecklistAsAJsonStringIsRefused(): void {
		$this->expectException(TaskValidationException::class);
		(new TaskFieldValues())->validChecklist(value: '[{"label":"a"}]');
	}//end testAChecklistAsAJsonStringIsRefused()

	/**
	 * A missing checklist stays null.
	 *
	 * @return void
	 */
	public function testAMissingChecklistIsNull(): void {
		$this->assertNull((new TaskFieldValues())->validChecklist(value: null));
	}//end testAMissingChecklistIsNull()
}//end class
