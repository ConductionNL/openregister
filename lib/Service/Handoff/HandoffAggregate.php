<?php

/**
 * OpenRegister Handoff Aggregate
 *
 * The parsed `aggregate` block of a handoff entry: which objects are members (`select`), how they
 * split into groups (`groupBy`) and where each member's delivery status goes (`statusField`). An entry
 * without the block is a single-object handoff and gets no instance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

/**
 * An aggregate handoff source.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
 */
final class HandoffAggregate {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $select      Property to value; a member equals every one.
	 * @param list<string>         $groupBy     Properties whose values split the members into groups.
	 * @param string|null          $statusField Property that receives each member's delivery status.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
	 */
	public function __construct(
		public readonly array $select,
		public readonly array $groupBy,
		public readonly ?string $statusField=null,
	) {

	}//end __construct()

	/**
	 * Read the block from a handoff entry.
	 *
	 * @param array<string, mixed> $entry One `x-openregister-handoff` entry.
	 *
	 * @return self|null The aggregate, or null for a single-object handoff or a malformed block.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
	 */
	public static function fromEntry(array $entry): ?self {
		$block = ($entry['aggregate'] ?? null);
		if (is_array($block) === false) {
			return null;
		}

		$select  = ($block['select'] ?? []);
		$groupBy = ($block['groupBy'] ?? null);
		$status  = ($block['statusField'] ?? null);
		if (is_array($select) === false || ($select !== [] && array_is_list($select) === true)) {
			return null;
		}

		if (self::isNameList(value: $groupBy) === false) {
			return null;
		}

		if ($status !== null && (is_string($status) === false || $status === '')) {
			return null;
		}

		return new self(select: $select, groupBy: $groupBy, statusField: $status);

	}//end fromEntry()

	/**
	 * Whether a value is a non-empty list of non-empty property names.
	 *
	 * @param mixed $value The declared `groupBy`.
	 *
	 * @return bool True when it is usable.
	 */
	private static function isNameList(mixed $value): bool {
		if (is_array($value) === false || $value === [] || array_is_list($value) === false) {
			return false;
		}

		foreach ($value as $name) {
			if (is_string($name) === false || $name === '') {
				return false;
			}
		}

		return true;

	}//end isNameList()
}//end class
