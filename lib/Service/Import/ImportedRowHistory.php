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
	 * Whether any row of a decoded import file carries `@self.history`.
	 *
	 * Looks at the top-level rows and, for an envelope, at the rows of each list it holds.
	 *
	 * @param mixed $decoded The decoded import file.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-only-a-historic-import-may-carry-a-history
	 */
	public static function anyRowCarriesHistory(mixed $decoded): bool {
		if (is_array($decoded) === false) {
			return false;
		}

		if (array_is_list($decoded) === true) {
			return self::listCarriesHistory(rows: $decoded);
		}

		foreach ($decoded as $value) {
			if (is_array($value) === true && array_is_list($value) === true && self::listCarriesHistory(rows: $value) === true) {
				return true;
			}
		}

		return false;
	}//end anyRowCarriesHistory()

	/**
	 * The raw history of one source row, or null when it has none.
	 *
	 * @param array<string, mixed> $raw The source row.
	 *
	 * @return mixed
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
	 * Whether one list of rows has a row with `@self.history`.
	 *
	 * @param list<mixed> $rows The rows.
	 *
	 * @return bool
	 */
	private static function listCarriesHistory(array $rows): bool {
		foreach ($rows as $row) {
			if (is_array($row) === true && self::of(raw: $row) !== null) {
				return true;
			}
		}

		return false;
	}//end listCarriesHistory()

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

		$action = ($entry['action'] ?? null);
		if (is_string($action) === false || trim($action) === '') {
			throw new InvalidArgumentException('@self.history entry '.$index.' has no action.');
		}

		$changed = ($entry['changed'] ?? []);
		if (is_array($changed) === false) {
			$changed = [];
		}

		return [
			'action' => trim($action),
			'user' => self::text(value: ($entry['user'] ?? null)),
			'userName' => self::text(value: ($entry['userName'] ?? null)),
			'changed' => $changed,
			'occurredAt' => self::moment(value: ($entry['at'] ?? null), index: $index),
		];
	}//end entry()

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
