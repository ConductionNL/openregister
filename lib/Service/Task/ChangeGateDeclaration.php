<?php

/**
 * A declared change gate (`gate.change`) of an approval chain, normalised.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

/**
 * The gated properties, operations and exempt groups of a chain entry that
 * holds a change instead of a transition, declared as
 * `gate: {change: {properties: [...], on: ["update", "create"], exempt: [groups]}}`.
 * An empty or absent property list gates any change; an absent `on` gates
 * updates only. A declaration that cannot be read is malformed rather than
 * silently narrowed, so the chain that carries it fails closed.
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */
final class ChangeGateDeclaration {

	/**
	 * The operation that creates a record.
	 *
	 * @var string
	 */
	public const ON_CREATE = 'create';

	/**
	 * The operation that changes a stored record.
	 *
	 * @var string
	 */
	public const ON_UPDATE = 'update';

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $properties   The gated properties; empty means any.
	 * @param array<int, string> $operations   The gated operations.
	 * @param array<int, string> $exemptGroups The groups whose writes are not held.
	 */
	private function __construct(
		public readonly array $properties,
		public readonly array $operations,
		public readonly array $exemptGroups,
	) {

	}//end __construct()

	/**
	 * Whether a chain entry declares a change gate at all.
	 *
	 * @param array<string, mixed> $chain The declared chain entry.
	 *
	 * @return bool True when `gate.change` is present, well-formed or not.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public static function declaredIn(array $chain): bool {
		$gate = ($chain['gate'] ?? null);

		return is_array($gate) === true && array_key_exists('change', $gate) === true;

	}//end declaredIn()

	/**
	 * Read the change gate of a chain entry.
	 *
	 * @param array<string, mixed> $chain The declared chain entry.
	 *
	 * @return self|null The gate, or null when none is declared or it is malformed.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public static function fromChain(array $chain): ?self {
		$change = self::declaredChange(chain: $chain);
		if ($change === null) {
			return null;
		}

		$declared   = self::withDefaults(change: $change);
		$properties = self::names(value: $declared['properties']);
		$operations = self::knownOperations(declared: $declared['on']);
		$exempt     = self::names(value: $declared['exempt']);
		if (in_array(null, [$properties, $operations, $exempt], true) === true) {
			return null;
		}

		return new self(
			properties: $properties,
			operations: $operations,
			exemptGroups: $exempt
		);

	}//end fromChain()

	/**
	 * The chain's `gate.change` block, when the chain declares one.
	 *
	 * @param array<string, mixed> $chain The declared chain entry.
	 *
	 * @return array<mixed>|null The block, or null when none is declared or it is not a map.
	 */
	private static function declaredChange(array $chain): ?array {
		if (self::declaredIn(chain: $chain) === false) {
			return null;
		}

		$change = $chain['gate']['change'];
		if (is_array($change) === false) {
			return null;
		}

		return $change;

	}//end declaredChange()

	/**
	 * The block's three lists, an absent or null one replaced by its default.
	 *
	 * @param array<mixed> $change The `gate.change` block.
	 *
	 * @return array{properties: mixed, on: mixed, exempt: mixed}
	 */
	private static function withDefaults(array $change): array {
		return [
			'properties' => ($change['properties'] ?? []),
			'on' => ($change['on'] ?? [self::ON_UPDATE]),
			'exempt' => ($change['exempt'] ?? []),
		];

	}//end withDefaults()

	/**
	 * The gated operations in their canonical order, or null when the list is empty, malformed or names another operation.
	 *
	 * @param mixed $declared The declared `on` list.
	 *
	 * @return array<int, string>|null
	 */
	private static function knownOperations(mixed $declared): ?array {
		$known      = [self::ON_CREATE, self::ON_UPDATE];
		$operations = self::names(value: $declared);
		if (in_array($operations, [null, []], true) === true || array_diff($operations, $known) !== []) {
			return null;
		}

		return array_values(array_intersect($known, $operations));

	}//end knownOperations()

	/**
	 * Whether the gate holds the given operation.
	 *
	 * @param string $operation `create` or `update`.
	 *
	 * @return bool True when that operation is gated.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function gates(string $operation): bool {
		return in_array($operation, $this->operations, true);

	}//end gates()

	/**
	 * Whether a change to the given property is held.
	 *
	 * @param string $property The property name.
	 *
	 * @return bool True when the property is listed, or when no property is listed.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function coversProperty(string $property): bool {
		return $this->properties === [] || in_array($property, $this->properties, true);

	}//end coversProperty()

	/**
	 * Whether a caller in the given groups writes without approval.
	 *
	 * @param array<int, string> $groups The caller's group ids.
	 *
	 * @return bool True when one of them is declared exempt.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function isExempt(array $groups): bool {
		return array_intersect($this->exemptGroups, $groups) !== [];

	}//end isExempt()

	/**
	 * The gate as it is compiled onto a chain's template.
	 *
	 * @return array{properties: array<int, string>, on: array<int, string>, exempt: array<int, string>}
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function toArray(): array {
		return [
			'properties' => $this->properties,
			'on' => $this->operations,
			'exempt' => $this->exemptGroups,
		];

	}//end toArray()

	/**
	 * A list of distinct non-empty trimmed names.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return array<int, string>|null The names, or null when the value is not a list of non-empty strings.
	 */
	private static function names(mixed $value): ?array {
		if (self::isList(value: $value) === false) {
			return null;
		}

		$names = [];
		foreach ($value as $entry) {
			$name = self::name(entry: $entry);
			if ($name === null) {
				return null;
			}

			$names[] = $name;
		}

		return array_values(array_unique($names));

	}//end names()

	/**
	 * Whether a declared value is a list.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true list<mixed> $value
	 */
	private static function isList(mixed $value): bool {
		return is_array($value) === true && array_is_list($value) === true;

	}//end isList()

	/**
	 * One declared name, trimmed, or null when it is not a non-empty string.
	 *
	 * @param mixed $entry The declared entry.
	 *
	 * @return string|null
	 */
	private static function name(mixed $entry): ?string {
		if (is_string($entry) === false || trim($entry) === '') {
			return null;
		}

		return trim($entry);

	}//end name()
}//end class
