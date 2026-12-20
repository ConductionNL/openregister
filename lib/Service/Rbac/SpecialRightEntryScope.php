<?php

/**
 * OpenRegister special right entry scope
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Whether a special-right entry covers a record: a plain group id covers every
 * record, an entry narrowed by `register` and `schemas` only the records whose
 * register and schema it names (by slug, uuid or id). A narrowing that is
 * present and unreadable admits nobody. Split out of OrganisationSpecialRights.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class SpecialRightEntryScope {
	/**
	 * Hold the readers of a register's and a schema's names.
	 *
	 * @param Closure(string): list<string> $registerNames The id, slug and uuid of a register id; none when it cannot be loaded.
	 * @param Closure(string): list<string> $schemaNames   The id, slug and uuid of a schema id; none when it cannot be loaded.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function __construct(
		private readonly Closure $registerNames,
		private readonly Closure $schemaNames,
	) {
	}//end __construct()

	/**
	 * Whether one of the entries covers the record's register and schema, asked in order.
	 *
	 * @param array<int|string, mixed> $entries The caller's entries of the right.
	 * @param ObjectEntity             $object  The record.
	 *
	 * @return bool True at the first entry that covers it.
	 */
	public function anyCovers(array $entries, ObjectEntity $object): bool {
		foreach ($entries as $entry) {
			if ($this->entryCovers(entry: $entry, object: $object) === true) {
				return true;
			}
		}

		return false;
	}//end anyCovers()

	/**
	 * Whether one entry reaches this record: a plain group reaches every record, a narrowed one only its register and schemas.
	 *
	 * @param mixed        $entry  The entry as stored.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when it does.
	 */
	private function entryCovers(mixed $entry, ObjectEntity $object): bool {
		if (is_array($entry) === false) {
			return true;
		}

		return $this->registerCovers(entry: $entry, object: $object) === true
			&& $this->schemasCover(entry: $entry, object: $object) === true;
	}//end entryCovers()

	/**
	 * Whether a narrowed entry's register, when it names one, is the record's register.
	 *
	 * @param array<string, mixed> $entry  The entry as stored.
	 * @param ObjectEntity         $object The record.
	 *
	 * @return bool True when the entry names no register or names this one.
	 */
	private function registerCovers(array $entry, ObjectEntity $object): bool {
		if (array_key_exists('register', $entry) === false) {
			return true;
		}

		return $this->names(wanted: [$entry['register']], names: ($this->registerNames)((string)$object->getRegister()));
	}//end registerCovers()

	/**
	 * Whether a narrowed entry's schema list, when it has one, names the record's schema.
	 *
	 * @param array<string, mixed> $entry  The entry as stored.
	 * @param ObjectEntity         $object The record.
	 *
	 * @return bool True when the entry has no schema list or it names this schema; false for a list that is not a list.
	 */
	private function schemasCover(array $entry, ObjectEntity $object): bool {
		if (array_key_exists('schemas', $entry) === false) {
			return true;
		}

		if (is_array($entry['schemas']) === false) {
			return false;
		}

		return $this->names(wanted: $entry['schemas'], names: ($this->schemaNames)((string)$object->getSchema()));
	}//end schemasCover()

	/**
	 * Whether one of the wanted references is among the names a record answers to.
	 *
	 * @param array<int|string, mixed> $wanted The references an entry lists.
	 * @param string[] $names The slug, uuid and id of the record's register or schema.
	 *
	 * @return bool True on a match. An empty list on either side matches nothing.
	 */
	private function names(array $wanted, array $names): bool {
		foreach ($wanted as $reference) {
			if ($this->isReference(reference: $reference) === true
				&& in_array(needle: (string)$reference, haystack: $names, strict: true) === true
			) {
				return true;
			}
		}

		return false;
	}//end names()

	/**
	 * Whether a listed value can name a register or schema: a non-empty string or an int.
	 *
	 * @param mixed $reference The value an entry lists.
	 *
	 * @return bool True when it can.
	 */
	private function isReference(mixed $reference): bool {
		return (is_string($reference) === true && $reference !== '') || is_int($reference) === true;
	}//end isReference()
}//end class
