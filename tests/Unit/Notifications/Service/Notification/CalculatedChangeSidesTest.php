<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One side of a calculatedChange crossing holds as the dispatch reads it.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\CalculatedChangeSides;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for CalculatedChangeSides.
 */
#[CoversClass(CalculatedChangeSides::class)]
final class CalculatedChangeSidesTest extends TestCase {

	/**
	 * Operators, values and whether the side holds.
	 *
	 * @return array<string, array{mixed, mixed, bool}>
	 */
	public static function sides(): array {
		return [
			'undeclared side holds'   => [null, 20, true],
			'at the bound'            => [['lte' => 14], 14, true],
			'above the bound'         => [['lte' => 14], 15, false],
			'every operator must hold' => [['gt' => 3, 'lte' => 14], 2, false],
			'equality on a label'     => [['eq' => 'reminder'], 'reminder', true],
			'not equal'               => [['ne' => 'reminder'], 'none', true],
		];
	}//end sides()

	/**
	 * Each side holds or not, and the same as NotificationTriggerMatcher reads it.
	 *
	 * @param mixed $operators The side's operators.
	 * @param mixed $value     The value.
	 * @param bool  $expected  Whether it holds.
	 *
	 * @return void
	 */
	#[DataProvider('sides')]
	public function testASideHoldsAsTheDispatchReadsIt(mixed $operators, mixed $value, bool $expected): void {
		$this->assertSame($expected, (new CalculatedChangeSides())->holds(operators: $operators, value: $value));

		$data    = ['f' => $value];
		$matcher = new NotificationTriggerMatcher(trigger: 'calculatedChange', context: ['_newData' => $data, '_oldData' => $data]);
		$this->assertSame($expected, $matcher->matches(['type' => 'calculatedChange', 'field' => 'f', 'condition' => $operators]));
	}//end testASideHoldsAsTheDispatchReadsIt()
}//end class
