<?php

/**
 * OpenRegister NotificationDigestValidator
 *
 * Schema-save validation for the `digest` block of a notification rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use DateTimeZone;

/**
 * Validates the optional fixed-time `digest` schedule block of a notification rule.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class NotificationDigestValidator {

	/**
	 * Every diagnostic this class reports, read once from notification-digest-faults.json:
	 * `faults` maps fault => [error code, sprintf format].
	 *
	 * @var array<string, array<string, array{0: string, 1: string}>>|null
	 */
	private static ?array $faultTables = null;

	/**
	 * One error as the annotation reports it.
	 *
	 * @param string $fault A key of the `faults` table.
	 * @param string $name  The rule key the format interpolates.
	 *
	 * @return array{code: string, message: string}
	 */
	private function fault(string $fault, string $name): array {
		[$code, $format] = self::faultTable(name: 'faults')[$fault];

		return ['code' => $code, 'message' => sprintf($format, $name)];
	}//end fault()

	/**
	 * Errors for a declared `digest` block, and for pairing it with a `coalesce` window.
	 *
	 * @param array<string, mixed> $spec The rule declaration; it declares `digest`.
	 * @param string               $name Notification name (for diagnostics).
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function validate(array $spec, string $name): array {
		if (is_array($spec['digest']) === false) {
			return [$this->fault(fault: 'digest-malformed', name: $name)];
		}

		$errors = $this->digestErrors(digest: $spec['digest'], name: $name);
		// A rule picks one "hold and batch" mechanism, not both.
		if (is_array($spec['coalesce'] ?? null) === true) {
			$errors[] = $this->fault(fault: 'digest-and-coalesce', name: $name);
		}

		return $errors;
	}//end validate()

	/**
	 * Errors for a `digest` block: schedule, time, weekday and timezone, in that order.
	 *
	 * @param array<string, mixed> $digest The digest block.
	 * @param string               $name   Notification name (for diagnostics).
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function digestErrors(array $digest, string $name): array {
		$errors = [];
		if (in_array(($digest['schedule'] ?? null), ['daily', 'weekly'], true) === false) {
			$errors[] = $this->fault(fault: 'digest-bad-schedule', name: $name);
		}

		if ($this->isDigestTime(time: ($digest['at'] ?? null)) === false) {
			$errors[] = $this->fault(fault: 'digest-bad-time', name: $name);
		}

		$errors = array_merge($errors, $this->digestWeekdayErrors(digest: $digest, name: $name));
		if (isset($digest['timezone']) === true && $this->isValidTimezone(timezone: $digest['timezone']) === false) {
			$errors[] = $this->fault(fault: 'digest-bad-timezone', name: $name);
		}

		return $errors;
	}//end digestErrors()

	/**
	 * Whether a value is an `HH:MM` 24h time string.
	 *
	 * @param mixed $time The declared `digest.at`.
	 *
	 * @return bool
	 */
	private function isDigestTime(mixed $time): bool {
		return is_string($time) === true && preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/D', $time) === 1;
	}//end isDigestTime()

	/**
	 * Errors for `digest.weekday`: required (0-6) for a weekly schedule, forbidden otherwise.
	 *
	 * @param array<string, mixed> $digest The digest block.
	 * @param string               $name   Notification name (for diagnostics).
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function digestWeekdayErrors(array $digest, string $name): array {
		$hasWeekday = array_key_exists('weekday', $digest);
		if (($digest['schedule'] ?? null) !== 'weekly') {
			if ($hasWeekday === false) {
				return [];
			}

			return [$this->fault(fault: 'digest-weekday-not-allowed', name: $name)];
		}

		if ($hasWeekday === true && $this->isWeekday(weekday: $digest['weekday']) === true) {
			return [];
		}

		return [$this->fault(fault: 'digest-weekly-missing-weekday', name: $name)];
	}//end digestWeekdayErrors()

	/**
	 * Whether a value is a weekday number, 0 to 6.
	 *
	 * @param mixed $weekday The declared `digest.weekday`.
	 *
	 * @return bool
	 */
	private function isWeekday(mixed $weekday): bool {
		return is_int($weekday) === true && $weekday >= 0 && $weekday <= 6;
	}//end isWeekday()

	/**
	 * Whether a value is a timezone name `DateTimeZone` accepts.
	 *
	 * @param mixed $timezone The raw value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function isValidTimezone(mixed $timezone): bool {
		if (is_string($timezone) === false || $timezone === '') {
			return false;
		}

		try {
			new DateTimeZone($timezone);
			return true;
		} catch (\Throwable $e) {
			return false;
		}
	}//end isValidTimezone()

	/**
	 * One of the tables read from notification-digest-faults.json.
	 *
	 * @param string $name The table: faults.
	 *
	 * @return array<string, array{0: string, 1: string}> The table.
	 *
	 * @spec exclude reader of tables moved out of this class into JSON, no capability of its own
	 */
	private static function faultTable(string $name): array {
		if (self::$faultTables === null) {
			$json = (string) file_get_contents(__DIR__.'/notification-digest-faults.json');
			self::$faultTables = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
		}

		return self::$faultTables[$name];
	}//end faultTable()
}//end class
