<?php

/**
 * Unit tests for FieldChangeCondition: `changed` and `equals` (with an
 * optional `from`) on one field between the old and new object data.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\FieldChangeCondition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FieldChangeConditionTest extends TestCase {
	/**
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>, 3: bool}>
	 */
	public static function cases(): array {
		$open   = ['status' => 'open', 'count' => 1];
		$toFrom = static fn (string $from): array => ['field' => 'status', 'operator' => 'equals', 'value' => 'closed', 'from' => $from];
		$closed = ['status' => 'closed', 'count' => 1];

		return [
			'changed, value differs'            => [['field' => 'status'], $open, $closed, true],
			'changed, value equal'              => [['field' => 'count', 'operator' => 'changed'], $open, $closed, false],
			'changed, int and string are same'  => [['field' => 'count'], ['count' => 1], ['count' => '1'], false],
			'changed, appears'                  => [['field' => 'status'], [], $closed, true],
			'changed, non-scalar reads empty'   => [['field' => 'status'], ['status' => ['x']], ['status' => ''], false],
			'equals, new value matches'         => [['field' => 'status', 'operator' => 'equals', 'value' => 'closed'], $open, $closed, true],
			'equals, new value differs'         => [['field' => 'status', 'operator' => 'equals', 'value' => 'open'], $open, $closed, false],
			'equals with from, transition'      => [$toFrom('open'), $open, $closed, true],
			'equals with from, other old value' => [$toFrom('draft'), $open, $closed, false],
			'unknown operator'                  => [['field' => 'status', 'operator' => 'gt'], $open, $closed, false],
			'no field'                          => [['operator' => 'changed'], $open, $closed, false],
		];
	}//end cases()

	/**
	 * @param array<string, mixed> $condition The condition.
	 * @param array<string, mixed> $old       The old object data.
	 * @param array<string, mixed> $new       The new object data.
	 * @param bool                 $expected  Whether the change occurred.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testDeclaredChangeIsDetected(array $condition, array $old, array $new, bool $expected): void {
		$this->assertSame($expected, (new FieldChangeCondition())->matches($condition, ['old' => $old, 'new' => $new]));
	}//end testDeclaredChangeIsDetected()
}//end class
