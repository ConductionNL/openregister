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
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffAggregate {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $select      Property to value; a member equals every one.
	 * @param list<string>         $groupBy     Properties whose values split the members into groups.
	 * @param string|null          $statusField Property that receives each member's delivery status.
	 * @param string               $handoffId   The handoff entry id, part of every idempotency key.
	 * @param array<string, mixed> $mapping     The entry's mapping, applied to each member.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function __construct(
		public readonly array $select,
		public readonly array $groupBy,
		public readonly ?string $statusField=null,
		public readonly string $handoffId='',
		public readonly array $mapping=[],
	) {

	}//end __construct()

	/**
	 * Read the block from a handoff entry.
	 *
	 * @param array<string, mixed> $entry One `x-openregister-handoff` entry.
	 *
	 * @return self|null The aggregate, or null for a single-object handoff or a malformed block.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public static function fromEntry(array $entry): ?self {
		$block = ($entry['aggregate'] ?? null);
		if (is_array($block) === false || self::isWellFormed(block: $block) === false) {
			return null;
		}

		return self::fromCheckedBlock(entry: $entry, block: $block);

	}//end fromEntry()

	/**
	 * Whether a block has a usable `groupBy`, `select` and `statusField`.
	 *
	 * @param array<string, mixed> $block The `aggregate` block.
	 *
	 * @return bool True when all three are usable.
	 */
	private static function isWellFormed(array $block): bool {
		return self::isNameList(value: ($block['groupBy'] ?? null)) === true
			&& self::isMap(value: ($block['select'] ?? [])) === true
			&& self::isOptionalName(value: ($block['statusField'] ?? null)) === true;

	}//end isWellFormed()

	/**
	 * The aggregate of an entry whose block passed the checks.
	 *
	 * @param array<string, mixed> $entry The handoff entry.
	 * @param array<string, mixed> $block Its checked `aggregate` block.
	 *
	 * @return self The aggregate.
	 */
	private static function fromCheckedBlock(array $entry, array $block): self {
		return new self(
			select: ($block['select'] ?? []),
			groupBy: $block['groupBy'],
			statusField: ($block['statusField'] ?? null),
			handoffId: (string) ($entry['id'] ?? ''),
			mapping: self::mapOrEmpty(value: ($entry['mapping'] ?? []))
		);

	}//end fromCheckedBlock()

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

		$names = array_filter(array: $value, callback: static fn (mixed $name): bool => self::isName(value: $name));

		return count($names) === count($value);

	}//end isNameList()

	/**
	 * Whether a value is a map (an empty array counts).
	 *
	 * @param mixed $value The declared `select`.
	 *
	 * @return bool True when it is a map.
	 */
	private static function isMap(mixed $value): bool {
		return is_array($value) === true && ($value === [] || array_is_list($value) === false);

	}//end isMap()

	/**
	 * Whether a value is null or a non-empty string.
	 *
	 * @param mixed $value The declared name.
	 *
	 * @return bool True when it is usable.
	 */
	private static function isOptionalName(mixed $value): bool {
		return $value === null || self::isName(value: $value) === true;

	}//end isOptionalName()

	/**
	 * Whether a value is a non-empty string.
	 *
	 * @param mixed $value The candidate name.
	 *
	 * @return bool True when it is a name.
	 */
	private static function isName(mixed $value): bool {
		return is_string($value) === true && $value !== '';

	}//end isName()

	/**
	 * The value when it is an array, else an empty map.
	 *
	 * @param mixed $value The declared mapping.
	 *
	 * @return array<string, mixed> The mapping.
	 */
	private static function mapOrEmpty(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];

	}//end mapOrEmpty()
}//end class
