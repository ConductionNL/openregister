<?php

/**
 * TaskChecklistShape: items get their typed shape, a JSON string and malformed items are refused.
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

use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Task\TaskChecklistShape;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Task\TaskChecklistShape
 */
class TaskChecklistShapeTest extends TestCase {

	public function testAbsentIsNull(): void {
		$this->assertNull((new TaskChecklistShape())->validate(value: null));
	}

	public function testItemsGetTheirTypedShapeAndDefaults(): void {
		$list = (new TaskChecklistShape())->validate(value: [
			'a' => ['id' => 'one', 'label' => 'First', 'description' => 'Why', 'checked' => 1],
			['id' => 2, 'label' => 'Second'],
		]);

		$this->assertSame(
			[
				['id' => 'one', 'label' => 'First', 'description' => 'Why', 'checked' => true],
				['id' => '2', 'label' => 'Second', 'description' => null, 'checked' => false],
			],
			$list
		);
	}

	public function testAStringHoldingJsonIsRefusedByName(): void {
		$this->expectException(TaskValidationException::class);
		$this->expectExceptionMessage('not a string containing JSON');
		(new TaskChecklistShape())->validate(value: '[{"id":"a","label":"A"}]');
	}

	public function testANonArrayIsRefused(): void {
		$this->expectException(TaskValidationException::class);
		$this->expectExceptionMessage('must be a typed array');
		(new TaskChecklistShape())->validate(value: 7);
	}

	public function testAnItemWithoutALabelIsRefused(): void {
		$this->expectException(TaskValidationException::class);
		$this->expectExceptionMessage('Every checklist item requires an id and a label.');
		(new TaskChecklistShape())->validate(value: [['id' => 'a', 'label' => '  ']]);
	}

	public function testAnItemThatIsNotAnArrayIsRefused(): void {
		$this->expectException(TaskValidationException::class);
		(new TaskChecklistShape())->validate(value: ['text']);
	}
}
