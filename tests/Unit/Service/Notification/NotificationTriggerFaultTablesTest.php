<?php

/**
 * The fault tables NotificationTriggerValidator reads from notification-trigger-faults.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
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

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerValidator;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the tables moved out of NotificationTriggerValidator unchanged, no capability of their own
 */
class NotificationTriggerFaultTablesTest extends TestCase {

	/**
	 * Read one table through the validator's own reader.
	 *
	 * @param string $name The table.
	 *
	 * @return array<string, array{0: string, 1: string}> The table.
	 */
	private static function table(string $name): array {
		$reader = new ReflectionMethod(NotificationTriggerValidator::class, 'faultTable');

		return $reader->invoke(null, $name);
	}

	public function testTheFileHoldsTheTwoTablesWithEveryFaultTheValidatorRaises(): void {
		$this->assertSame(
			[
				'bad-trigger',
				'bad-interval',
				'threshold-aggregation',
				'threshold-op',
				'threshold-value',
				'calculated-field',
				'calculated-clause',
				'calculated-op',
			],
			array_keys(self::table('faults'))
		);
		$this->assertSame(['not-a-string', 'reserved', 'shape'], array_keys(self::table('appEventFaults')));
	}

	public function testEveryFaultIsANotificationCodeAndAFormat(): void {
		foreach (array_merge(self::table('faults'), self::table('appEventFaults')) as $fault => $entry) {
			$this->assertTrue(array_is_list($entry), $fault);
			$this->assertCount(2, $entry, $fault);
			$this->assertStringStartsWith('notification-', $entry[0], $fault);
			$this->assertStringContainsString('%s', $entry[1], $fault);
		}
	}

	public function testTheAppEventFormatsTakeTheirArgumentsInOrder(): void {
		[, $reserved] = self::table('appEventFaults')['reserved'];

		$this->assertSame(
			'Notification "r" names "created" as an app event, but that is a reserved trigger type; use the object form {"type": "created"} instead.',
			sprintf($reserved, 'r', 'created', 'created')
		);
	}
}
