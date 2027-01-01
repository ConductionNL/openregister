<?php

/**
 * The `digest` table NotificationDigestValidator reads through NotificationFaults from notification-faults.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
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

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use PHPUnit\Framework\TestCase;

/**
 * @spec exclude refactor: the table moved out of NotificationDigestValidator unchanged, no capability of its own
 */
class NotificationDigestFaultTableTest extends TestCase {

	/**
	 * Read the digest table from the shared fault file the validator reads through NotificationFaults.
	 *
	 * @return array<string, array{0: string, 1: string}> The table.
	 */
	private static function faults(): array {
		$file = dirname(__DIR__, 5).'/lib/Notifications/Service/Notification/notification-faults.json';

		return json_decode((string) file_get_contents($file), true, 4, JSON_THROW_ON_ERROR)['digest'];
	}

	public function testTheTableNamesEveryDigestFault(): void {
		$this->assertSame(
			[
				'digest-malformed',
				'digest-and-coalesce',
				'digest-bad-schedule',
				'digest-bad-time',
				'digest-bad-timezone',
				'digest-weekday-not-allowed',
				'digest-weekly-missing-weekday',
			],
			array_keys(self::faults())
		);
	}

	public function testEveryFaultIsADigestCodeAndAFormatNamingTheRule(): void {
		foreach (self::faults() as $fault => $entry) {
			$this->assertTrue(array_is_list($entry), $fault);
			$this->assertCount(2, $entry, $fault);
			$this->assertStringStartsWith('notification-digest-', $entry[0], $fault);
			$this->assertStringStartsWith('Notification "%s"', $entry[1], $fault);
		}
	}
}
