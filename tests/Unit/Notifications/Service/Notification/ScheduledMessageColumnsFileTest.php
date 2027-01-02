<?php

/**
 * The column maps ScheduledMessageStore reads from scheduled-message-columns.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageStore;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins scheduled-message-columns.json: each field's column is the field's
 * name in snake case, for the fields the sweep writes and the row it reads.
 */
class ScheduledMessageColumnsFileTest extends TestCase {

	/**
	 * The decoded file.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function maps(): array {
		$file = dirname((new ReflectionClass(ScheduledMessageStore::class))->getFileName()) . '/scheduled-message-columns.json';

		return json_decode((string) file_get_contents($file), true, 3, JSON_THROW_ON_ERROR);
	}//end maps()

	/**
	 * The fields of each map, in the order the constants listed them.
	 *
	 * @return void
	 */
	public function testFieldsPerMap(): void {
		$this->assertSame(
			expected: [
				'written' => ['state', 'attempts', 'claimedBy', 'claimedAt', 'lastError', 'messageId', 'response'],
				'row'     => ['id', 'state', 'attempts', 'sendAt', 'claimedAt', 'source', 'path', 'body', 'headers', 'messageId'],
			],
			actual: array_map('array_keys', $this->maps())
		);
	}//end testFieldsPerMap()

	/**
	 * Every column is its field's name in snake case.
	 *
	 * @return void
	 */
	public function testEveryColumnIsTheSnakeCaseField(): void {
		foreach ($this->maps() as $map) {
			foreach ($map as $field => $column) {
				$this->assertSame(expected: strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $field)), actual: $column);
			}
		}
	}//end testEveryColumnIsTheSnakeCaseField()
}//end class
