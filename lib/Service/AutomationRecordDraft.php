<?php

/**
 * OpenRegister AutomationRecordDraft
 *
 * A new automation record of a kind for an object, not yet written.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/automation-run-records/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\AutomationRecord;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * A new automation record of a kind for an object, not yet written.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * lifecycle action recorder (listed in phpmd.xml StaticAccess). Split out of
 * AutomationRecordWriter, which stores the records and whose draft() delegates
 * here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @spec openspec/changes/automation-run-records/design.md
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class AutomationRecordDraft {

	/**
	 * A new record of a kind for an object, not yet written.
	 *
	 * @param string            $kind   The record kind.
	 * @param mixed             $key    The declaration's key (anything but text counts as none).
	 * @param string            $name   The notification slug or the action name.
	 * @param ObjectEntity|null $object The object the run was for.
	 *
	 * @return AutomationRecord The record.
	 *
	 * @spec openspec/changes/automation-run-records/design.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function of(string $kind, mixed $key, string $name, ?ObjectEntity $object): AutomationRecord {
		$record = new AutomationRecord();
		$record->setKind($kind);
		$record->setAutomationKey(self::keyOf(key: $key));
		$record->setName($name);
		if ($object !== null) {
			$record->setSchemaId(self::idOf(value: $object->getSchema()));
			$record->setRegisterId(self::idOf(value: $object->getRegister()));
			$record->setObjectUuid(self::idOf(value: $object->getUuid()));
		}

		return $record;
	}//end of()

	/**
	 * A declaration's key as stored: text, trimmed, at most 191 characters.
	 *
	 * @param mixed $key The declared key.
	 *
	 * @return string The key, '' when none.
	 */
	private static function keyOf(mixed $key): string {
		if (is_string($key) === false) {
			return '';
		}

		return mb_substr(trim($key), 0, 191);
	}//end keyOf()

	/**
	 * An id as stored, or null when empty.
	 *
	 * @param mixed $value The id.
	 *
	 * @return string|null The id.
	 */
	private static function idOf(mixed $value): ?string {
		if ($value === null || $value === '' || is_scalar($value) === false) {
			return null;
		}

		return (string)$value;
	}//end idOf()
}//end class
