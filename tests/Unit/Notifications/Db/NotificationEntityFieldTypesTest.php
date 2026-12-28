<?php

/**
 * Unit tests for the column types of TimelineEntry and NotificationHistory, read from JSON files.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

use OCA\OpenRegister\Db\FieldTypesFile;
use OCA\OpenRegister\Notifications\Db\NotificationHistory;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use PHPUnit\Framework\TestCase;

/**
 * Each entity registers exactly the column types its old FIELD_TYPES constant held, in order.
 */
final class NotificationEntityFieldTypesTest extends TestCase {

	/**
	 * The timeline entry's types equal the constant they replaced, and the entity registers them.
	 *
	 * @return void
	 */
	public function testTimelineEntryRegistersTheTypesOfItsFile(): void {
		$types = FieldTypesFile::read(path: $this->dir() . 'timeline-entry-field-types.json');
		$hash  = hash(algo: 'sha256', data: json_encode(value: $types, flags: JSON_THROW_ON_ERROR));

		$this->assertSame(expected: 'e8cb157dd3b7943d49b7a4369ad5ae82fee93bd5f9d0316937c7bb045e9b1da6', actual: $hash);
		$this->assertSame(expected: $types, actual: array_intersect_key((new TimelineEntry())->getFieldTypes(), $types));
	}//end testTimelineEntryRegistersTheTypesOfItsFile()

	/**
	 * The notification history's types equal the constant they replaced, and the entity registers them.
	 *
	 * @return void
	 */
	public function testNotificationHistoryRegistersTheTypesOfItsFile(): void {
		$types = FieldTypesFile::read(path: $this->dir() . 'notification-history-field-types.json');
		$hash  = hash(algo: 'sha256', data: json_encode(value: $types, flags: JSON_THROW_ON_ERROR));

		$this->assertSame(expected: 'dc34715108fd0c24e4adfeae0558b34bc0d26379aa35967b3205a2b175a29686', actual: $hash);
		$this->assertSame(expected: $types, actual: array_intersect_key((new NotificationHistory())->getFieldTypes(), $types));
	}//end testNotificationHistoryRegistersTheTypesOfItsFile()

	/**
	 * The directory holding the entities and their files.
	 *
	 * @return string
	 */
	private function dir(): string {
		return dirname(__DIR__, 4) . '/lib/Notifications/Db/';
	}//end dir()
}//end class
