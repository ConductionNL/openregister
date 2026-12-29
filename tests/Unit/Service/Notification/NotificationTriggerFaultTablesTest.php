<?php

/**
 * The `trigger` and `triggerAppEvent` tables NotificationTriggerValidator reads through NotificationFaults from notification-faults.json.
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

use PHPUnit\Framework\TestCase;

/**
 * @spec exclude refactor: the tables moved out of NotificationTriggerValidator unchanged, no capability of their own
 */
class NotificationTriggerFaultTablesTest extends TestCase {

	/**
	 * Read one of the validator's tables from the shared fault file it reads through NotificationFaults.
	 *
	 * @param string $name The table: `faults` (the `trigger` table) or `appEventFaults` (the `triggerAppEvent` table).
	 *
	 * @return array<string, array{0: string, 1: string}> The table.
	 */
	private static function table(string $name): array {
		$file   = dirname(__DIR__, 4).'/lib/Notifications/Service/Notification/notification-faults.json';
		$tables = json_decode((string) file_get_contents($file), true, 4, JSON_THROW_ON_ERROR);

		return $tables[['faults' => 'trigger', 'appEventFaults' => 'triggerAppEvent'][$name]];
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
