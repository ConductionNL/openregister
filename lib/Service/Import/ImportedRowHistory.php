<?php

/**
 * OpenRegister ImportedRowHistory
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use DateTime;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

/**
 * The `@self.history` of an import row: the row's own past changes, read and checked.
 *
 * A historic import may carry, per row, a list of `{action, at, user, userName?, changed?}`.
 * Each entry becomes one audit row with `occurredAt` set to `at`. This class only reads and
 * checks the list; the audit recorder writes it.
 *
 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
 */
final class ImportedRowHistory {

	/**
	 * The `@self` key that carries a row's history.
	 */
	public const KEY = 'history';

	/**
	 * The raw history of one source row, or null when it has none.
	 *
	 * @param array<string, mixed> $raw The source row.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
	 */
	public static function of(array $raw): mixed {
		$self = ($raw['@self'] ?? null);
		if (is_array($self) === false) {
			return null;
		}

		return ($self[self::KEY] ?? null);
	}//end of()

	/**
	 * The checked entries of one row's history, oldest first.
	 *
	 * @param mixed $history The row's `@self.history`.
	 *
	 * @return list<array{action: string, user: string|null, userName: string|null, changed: array<mixed>, occurredAt: DateTime}>
	 *
	 * @throws InvalidArgumentException When the history is not a list or an entry lacks an action or a parseable moment.
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
	 */
	public static function entries(mixed $history): array {
		if (is_array($history) === false || array_is_list($history) === false) {
			throw new InvalidArgumentException('@self.history must be a list of entries.');
		}

		$entries = [];
		foreach ($history as $index => $entry) {
			$entries[] = self::entry(entry: $entry, index: $index);
		}

		usort(
			$entries,
			static fn (array $left, array $right): int => $left['occurredAt'] <=> $right['occurredAt']
		);

		return $entries;
	}//end entries()

	/**
	 * One checked entry.
	 *
	 * @param mixed $entry The entry.
	 * @param int   $index Its position in the list, for the error.
	 *
	 * @return array{action: string, user: string|null, userName: string|null, changed: array<mixed>, occurredAt: DateTime}
	 *
	 * @throws InvalidArgumentException When the entry lacks an action or a parseable moment.
	 */
	private static function entry(mixed $entry, int $index): array {
		if (is_array($entry) === false) {
			throw new InvalidArgumentException('@self.history entry '.$index.' is not an object.');
		}

		return [
			'action' => self::action(value: ($entry['action'] ?? null), index: $index),
			'user' => self::text(value: ($entry['user'] ?? null)),
			'userName' => self::text(value: ($entry['userName'] ?? null)),
			'changed' => self::changed(value: ($entry['changed'] ?? [])),
			'occurredAt' => self::moment(value: ($entry['at'] ?? null), index: $index),
		];
	}//end entry()

	/**
	 * The entry's action, trimmed.
	 *
	 * @param mixed $value The entry's `action`.
	 * @param int   $index Its position in the list, for the error.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the action is missing or blank.
	 */
	private static function action(mixed $value, int $index): string {
		if (is_string($value) === false || trim($value) === '') {
			throw new InvalidArgumentException('@self.history entry '.$index.' has no action.');
		}

		return trim($value);
	}//end action()

	/**
	 * The entry's changed fields; an empty list when it carries something else.
	 *
	 * @param mixed $value The entry's `changed`.
	 *
	 * @return array<mixed>
	 */
	private static function changed(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end changed()

	/**
	 * A non-empty string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function text(mixed $value): ?string {
		if (is_scalar($value) === false || trim((string) $value) === '') {
			return null;
		}

		return trim((string) $value);
	}//end text()

	/**
	 * The entry's moment, in UTC.
	 *
	 * @param mixed $value The entry's `at`.
	 * @param int   $index Its position in the list, for the error.
	 *
	 * @return DateTime
	 *
	 * @throws InvalidArgumentException When the moment is missing or cannot be parsed.
	 */
	private static function moment(mixed $value, int $index): DateTime {
		if (is_string($value) === false || trim($value) === '') {
			throw new InvalidArgumentException('@self.history entry '.$index.' has no moment (at).');
		}

		try {
			$moment = new DateTime(trim($value));
		} catch (Throwable) {
			throw new InvalidArgumentException('@self.history entry '.$index.' has a moment that cannot be read: '.$value);
		}

		return $moment->setTimezone(new DateTimeZone('UTC'));
	}//end moment()
}//end class
