<?php

/**
 * PropertyDefinitionDiff — the typed changes between two definitions of one schema property.
 *
 * Compares the type, the numeric bounds, the enum, the pattern and the
 * format of a property that both schema versions declare, and says for each
 * change whether it tightens (breaking) or relaxes (compatible) the property.
 * Pure and dependency-free, like the SchemaDiffService that uses it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

/**
 * Per-property constraint diff for the schema change classification.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class PropertyDefinitionDiff {

	/**
	 * Constraint keywords whose tightening is breaking and whose
	 * relaxation is compatible. The boolean is the "direction" hint:
	 * true  = a larger numeric value tightens (e.g. minLength, minItems),
	 * false = a smaller numeric value tightens (e.g. maxLength, maxItems).
	 *
	 * @var array<string, bool>
	 */
	private const NUMERIC_BOUND_TIGHTENS_UP = [
		'minLength' => true,
		'minItems' => true,
		'minimum' => true,
		'minProperties' => true,
		'maxLength' => false,
		'maxItems' => false,
		'maximum' => false,
		'maxProperties' => false,
	];

	/**
	 * Diff a single property definition.
	 *
	 * Changes come in a fixed order: type, numeric bounds, enum, pattern, format.
	 *
	 * @param PropertyDefinitionPair $pair The property's old and new definition.
	 *
	 * @return array<int, array<string, mixed>> Typed changes for this property.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function diff(PropertyDefinitionPair $pair): array {
		$changes = [$this->diffType(pair: $pair)];
		foreach (array_keys(self::NUMERIC_BOUND_TIGHTENS_UP) as $keyword) {
			$changes[] = $this->diffNumericBound(pair: $pair, keyword: $keyword);
		}

		$changes[] = $this->diffEnum(pair: $pair);
		foreach (['pattern', 'format'] as $keyword) {
			$changes[] = $this->diffPatternOrFormat(pair: $pair, keyword: $keyword);
		}

		return array_values(array_filter($changes, static fn (?array $change): bool => $change !== null));
	}//end diff()

	/**
	 * Diff the type of a property; a list type compares regardless of order.
	 *
	 * @param PropertyDefinitionPair $pair The property's old and new definition.
	 *
	 * @return array<string, mixed>|null The type_changed change, or null when the type is the same.
	 */
	private function diffType(PropertyDefinitionPair $pair): ?array {
		$oldType = $pair->old['type'] ?? null;
		$newType = $pair->new['type'] ?? null;
		if ($this->normaliseType(type: $oldType) === $this->normaliseType(type: $newType)) {
			return null;
		}

		return [
			'property' => $pair->name,
			'kind' => 'type_changed',
			'old' => $oldType,
			'new' => $newType,
		];
	}//end diffType()

	/**
	 * Diff a numeric bound keyword such as minLength or maximum.
	 *
	 * @param PropertyDefinitionPair $pair    The property's old and new definition.
	 * @param string                 $keyword A key of NUMERIC_BOUND_TIGHTENS_UP.
	 *
	 * @return array<string, mixed>|null The change, or null when the bound is unchanged.
	 */
	private function diffNumericBound(PropertyDefinitionPair $pair, string $keyword): ?array {
		if ($pair->hasBoth(keyword: $keyword) === false) {
			return $this->diffPresence(pair: $pair, keyword: $keyword);
		}

		$old = [$keyword => $pair->old[$keyword]];
		$new = [$keyword => $pair->new[$keyword]];
		if ($old === $new) {
			return null;
		}

		if ($this->boundTightened(pair: $pair, keyword: $keyword) === true) {
			return $pair->tightened(old: $old, new: $new);
		}

		return $pair->relaxed(old: $old, new: $new);
	}//end diffNumericBound()

	/**
	 * Diff a pattern or format keyword; any changed value is conservatively breaking.
	 *
	 * @param PropertyDefinitionPair $pair    The property's old and new definition.
	 * @param string                 $keyword Either 'pattern' or 'format'.
	 *
	 * @return array<string, mixed>|null The change, or null when the keyword is unchanged.
	 */
	private function diffPatternOrFormat(PropertyDefinitionPair $pair, string $keyword): ?array {
		if ($pair->hasBoth(keyword: $keyword) === false) {
			return $this->diffPresence(pair: $pair, keyword: $keyword);
		}

		if ($pair->old[$keyword] === $pair->new[$keyword]) {
			return null;
		}

		return $pair->tightened(old: [$keyword => $pair->old[$keyword]], new: [$keyword => $pair->new[$keyword]]);
	}//end diffPatternOrFormat()

	/**
	 * Diff a keyword that at most one side declares: introducing it tightens, dropping it relaxes.
	 *
	 * @param PropertyDefinitionPair $pair    The property's old and new definition.
	 * @param string                 $keyword The constraint keyword, not declared on both sides.
	 *
	 * @return array<string, mixed>|null The change, or null when neither side declares it.
	 */
	private function diffPresence(PropertyDefinitionPair $pair, string $keyword): ?array {
		if ($pair->hasNew(keyword: $keyword) === true) {
			return $pair->tightened(old: null, new: [$keyword => $pair->new[$keyword]]);
		}

		if ($pair->hasOld(keyword: $keyword) === true) {
			return $pair->relaxed(old: [$keyword => $pair->old[$keyword]], new: null);
		}

		return null;
	}//end diffPresence()

	/**
	 * Diff an enum constraint.
	 *
	 * @param PropertyDefinitionPair $pair The property's old and new definition.
	 *
	 * @return array<string, mixed>|null The change, or null if no enum change.
	 */
	private function diffEnum(PropertyDefinitionPair $pair): ?array {
		$oldEnum = $pair->old['enum'] ?? null;
		$newEnum = $pair->new['enum'] ?? null;

		if ($oldEnum === null && $newEnum === null) {
			return null;
		}

		if (is_array($oldEnum) !== is_array($newEnum)) {
			return $this->diffEnumPresence(pair: $pair);
		}

		return $this->diffEnumMembers(pair: $pair);

	}//end diffEnum()

	/**
	 * Diff an enum that only one side declares as a list.
	 *
	 * @param PropertyDefinitionPair $pair The property's old and new definition.
	 *
	 * @return array<string, mixed> The change.
	 */
	private function diffEnumPresence(PropertyDefinitionPair $pair): array {
		$oldEnum = $pair->old['enum'] ?? null;
		$newEnum = $pair->new['enum'] ?? null;
		if (is_array($newEnum) === true) {
			// Newly constrained to a fixed set = tightening.
			return $pair->tightened(old: null, new: ['enum' => $newEnum]);
		}

		// Enum dropped = relaxation.
		return $pair->relaxed(old: ['enum' => $oldEnum], new: null);

	}//end diffEnumPresence()

	/**
	 * Diff the membership of an enum both sides declare.
	 *
	 * A side that declares a non-list enum raises a TypeError, as before.
	 *
	 * @param PropertyDefinitionPair $pair The property's old and new definition.
	 *
	 * @return array<string, mixed>|null The change, or null when the members are the same.
	 */
	private function diffEnumMembers(PropertyDefinitionPair $pair): ?array {
		$oldEnum = $pair->old['enum'] ?? null;
		$newEnum = $pair->new['enum'] ?? null;
		$removed = array_diff($oldEnum, $newEnum);
		$added = array_diff($newEnum, $oldEnum);

		if (count($removed) === 0 && count($added) === 0) {
			return null;
		}

		if (count($removed) > 0) {
			// Removing allowed values can invalidate existing data.
			return $pair->tightened(old: ['enum' => $oldEnum], new: ['enum' => $newEnum]);
		}

		// Only widened.
		return $pair->relaxed(old: ['enum' => $oldEnum], new: ['enum' => $newEnum]);

	}//end diffEnumMembers()

	/**
	 * Whether a numeric bound declared on both sides moved in the tightening direction.
	 *
	 * @param PropertyDefinitionPair $pair    The property's old and new definition.
	 * @param string                 $keyword A key of NUMERIC_BOUND_TIGHTENS_UP.
	 *
	 * @return bool True when the bound tightened.
	 */
	private function boundTightened(PropertyDefinitionPair $pair, string $keyword): bool {
		$oldVal = (float)$pair->old[$keyword];
		$newVal = (float)$pair->new[$keyword];
		if (self::NUMERIC_BOUND_TIGHTENS_UP[$keyword] === true) {
			return $newVal > $oldVal;
		}

		return $newVal < $oldVal;
	}//end boundTightened()

	/**
	 * Normalise a JSON-schema type for comparison.
	 *
	 * @param mixed $type The type value (string or array).
	 *
	 * @return string The normalised type signature.
	 */
	private function normaliseType($type): string {
		if (is_array($type) === true) {
			$copy = $type;
			sort($copy);
			return implode('|', array_map('strval', $copy));
		}

		if ($type === null) {
			return '';
		}

		return (string)$type;
	}//end normaliseType()
}//end class
