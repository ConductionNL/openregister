<?php

/**
 * NotificationFaultsTest: the notification validators' faults are read from their JSON file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationFaults;
use PHPUnit\Framework\TestCase;

/**
 * The FAULTS tables of the four notification validators, now in notification-faults.json.
 */
class NotificationFaultsTest extends TestCase {

	/**
	 * The file's tables as they are stored.
	 *
	 * @return array<string, array<string, array{0: string, 1: string}>>
	 */
	private function tables(): array {
		$file = dirname(__DIR__, 5) . '/lib/Notifications/Service/Notification/notification-faults.json';

		return json_decode((string) file_get_contents($file), true, 4, JSON_THROW_ON_ERROR);
	}//end tables()

	/**
	 * Every fault describe() returns equals the constants they replaced, in order.
	 *
	 * @return void
	 */
	public function testTheFaultsEqualTheConstantsTheyReplaced(): void {
		$described = [];
		foreach ($this->tables() as $table => $faults) {
			foreach (array_keys($faults) as $fault) {
				$described[$table][$fault] = NotificationFaults::describe(table: $table, fault: $fault);
			}
		}

		$this->assertSame(expected: 45, actual: array_sum(array_map('count', $described)));
		$hash = hash(algo: 'sha256', data: json_encode(value: $described, flags: JSON_THROW_ON_ERROR));
		$this->assertSame(expected: '2c6f99d9913981694101d3562fc837dc0404022650aeb747cba9cdc001964b1d', actual: $hash);
	}//end testTheFaultsEqualTheConstantsTheyReplaced()

	/**
	 * Every fault a validator names in its source is in that validator's table.
	 *
	 * @return void
	 */
	public function testEveryFaultAValidatorNamesIsInItsTable(): void {
		$tables = $this->tables();
		$dir    = dirname(__DIR__, 5) . '/lib/Notifications/Service/Notification/';
		foreach (['Annotation' => 'annotation', 'Digest' => 'digest', 'Transport' => 'transport', 'Trigger' => 'trigger'] as $validator => $table) {
			$source = (string) file_get_contents($dir . 'Notification' . $validator . 'Validator.php');
			preg_match_all("/(?<![A-Za-z])fault\(fault: '([a-z-]+)'/", $source, $named);
			$this->assertNotSame(expected: [], actual: $named[1], message: $validator);
			$this->assertSame(expected: [], actual: array_values(array_diff($named[1], array_keys($tables[$table]))), message: $validator);
		}
	}//end testEveryFaultAValidatorNamesIsInItsTable()
}//end class
