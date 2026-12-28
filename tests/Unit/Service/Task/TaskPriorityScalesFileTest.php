<?php

/**
 * The priority scales TaskPriority reads from task-priority-scales.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\TaskPriority;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the scales moved out of TaskPriority unchanged, no capability of their own
 */
final class TaskPriorityScalesFileTest extends TestCase {
	/**
	 * The scales as TaskPriority reads them.
	 *
	 * @return array<string, mixed>
	 */
	private static function scales(): array {
		return (new ReflectionMethod(TaskPriority::class, 'scales'))->invoke(null);
	}

	public function testTheStringScalesAreTheOnesTheClassUsedToDeclare(): void {
		$this->assertSame(
			['low' => 'low', 'normal' => 'normal', 'high' => 'high', 'urgent' => 'urgent', 'medium' => 'normal', 'critical' => 'urgent'],
			self::scales()['strings']
		);
	}

	public function testTheIcalMappingCoversZeroToNineByPosition(): void {
		$this->assertSame(
			[0 => 'normal', 1 => 'urgent', 2 => 'high', 3 => 'high', 4 => 'high', 5 => 'normal', 6 => 'low', 7 => 'low', 8 => 'low', 9 => 'low'],
			self::scales()['ical']
		);
	}

	public function testEveryScaleLandsOnTheCanonicalFour(): void {
		$canonical = ['low', 'normal', 'high', 'urgent'];
		$targets   = array_unique(array_merge(array_values(self::scales()['strings']), array_values(self::scales()['ical'])));

		$this->assertSame([], array_values(array_diff($targets, $canonical)));
	}
}
