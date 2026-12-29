<?php

/**
 * NotificationFaults: the error codes and messages of the notification annotation validators.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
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

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * Every fault a notification validator reports, kept in notification-faults.json beside
 * this class: per validator (annotation, digest, transport, trigger and triggerAppEvent),
 * each fault's error code and its sprintf message format.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class NotificationFaults {
	/**
	 * The tables, read once per process.
	 *
	 * @var array<string, array<string, array{0: string, 1: string}>>|null
	 */
	private static ?array $tables = null;

	/**
	 * One fault's error code and message format.
	 *
	 * @param string $table The validator's table: annotation, digest, transport, trigger or triggerAppEvent.
	 * @param string $fault The fault's key in that table.
	 *
	 * @return array{0: string, 1: string} The code, then the sprintf format.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public static function describe(string $table, string $fault): array {
		if (self::$tables === null) {
			self::$tables = json_decode((string) file_get_contents(__DIR__ . '/notification-faults.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return self::$tables[$table][$fault];
	}//end describe()
}//end class
