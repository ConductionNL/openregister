<?php

/**
 * Unit tests for ScheduledFilterOperands.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterOperands;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterPosition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each operator family accepts the operand it needs and refuses the rest with its own error code.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
#[CoversClass(ScheduledFilterOperands::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterPosition::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterPosition::class)]
final class ScheduledFilterOperandsTest extends TestCase {

	/**
	 * Operand cases: operator object, then the error code expected (null for accepted).
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: ?string}>
	 */
	public static function operandCases(): array {
		return [
			'membership list accepted'     => [['operator' => 'in', 'values' => ['a', 'b']], null],
			'membership empty refused'     => [['operator' => 'notIn', 'values' => []], 'notification-scheduled-bad-filter-values'],
			'membership scalar refused'    => [['operator' => 'in', 'values' => 'a'], 'notification-scheduled-bad-filter-values'],
			'duration accepted'            => [['operator' => 'withinNext', 'value' => 'P7D'], null],
			'duration negative accepted'   => [['operator' => 'olderThan', 'value' => '-PT24H'], null],
			'duration garbage refused'     => [['operator' => 'withinNext', 'value' => 'next week'], 'notification-scheduled-bad-filter-duration'],
			'duration empty refused'       => [['operator' => 'olderThan', 'value' => ''], 'notification-scheduled-bad-filter-duration'],
			'instant now accepted'         => [['operator' => 'before', 'value' => 'now'], null],
			'instant date accepted'        => [['operator' => 'after', 'value' => '2026-12-30'], null],
			'instant signed duration'      => [['operator' => 'before', 'value' => '-P7D'], null],
			'instant garbage refused'      => [['operator' => 'after', 'value' => 'not a date'], 'notification-scheduled-bad-filter-instant'],
			'instant non-string refused'   => [['operator' => 'before', 'value' => 5], 'notification-scheduled-bad-filter-instant'],
			'scalar accepted'              => [['operator' => 'equals', 'value' => 'open'], null],
			'scalar array refused'         => [['operator' => 'equals', 'value' => ['open']], 'notification-scheduled-bad-filter-value'],
		];
	}//end operandCases()

	/**
	 * An operand is accepted or refused with the code its operator family reports.
	 *
	 * @param array<string, mixed> $spec     The operator object.
	 * @param string|null          $expected The error code, or null when accepted.
	 *
	 * @return void
	 */
	#[DataProvider('operandCases')]
	public function testOperandsAreCheckedPerOperatorFamily(array $spec, ?string $expected): void {
		$position = new ScheduledFilterPosition(ruleKey: 'rule', path: 'trigger.filter.status', depth: 0, key: 'status');
		$errors   = (new ScheduledFilterOperands())->validate(spec: $spec, position: $position);

		if ($expected === null) {
			$this->assertSame(expected: [], actual: $errors);
			return;
		}

		$this->assertCount(expectedCount: 1, haystack: $errors);
		$this->assertSame(expected: $expected, actual: $errors[0]['code'] ?? null);
	}//end testOperandsAreCheckedPerOperatorFamily()
}//end class
