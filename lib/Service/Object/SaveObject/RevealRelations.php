<?php

/**
 * OpenRegister RevealRelations
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

/**
 * Which values of a stored relations index belong to explicit-reveal properties.
 *
 * The property names come from the caller (RevealInterface::explicitProperties), so this helper names no Core class.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
final class RevealRelations {

	/**
	 * Constructor.
	 *
	 * @param list<string> $properties The explicit-reveal property names.
	 * @param list<string> $values     The string values the row holds in those properties.
	 */
	public function __construct(
		private readonly array $properties,
		private readonly array $values,
	) {
	}//end __construct()

	/**
	 * A relations index without the explicit-reveal values, or null when it holds none.
	 *
	 * @param array|null $relations The stored index, by path or as a list.
	 *
	 * @return array|null The index to store, or null when nothing changes.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function withoutRevealValues(array|null $relations): array|null {
		if ($relations === null || $relations === []) {
			return null;
		}

		$kept = match (array_is_list($relations)) {
			true => self::listWithoutValues(relations: $relations, values: $this->values),
			false => self::indexWithoutProperties(relations: $relations, properties: $this->properties),
		};

		if (count($kept) === count($relations)) {
			return null;
		}

		return $kept;
	}//end withoutRevealValues()

	/**
	 * A list-shaped relations index without the given values.
	 *
	 * @param list<mixed>  $relations The stored index as a list.
	 * @param list<string> $values    The values to leave out.
	 *
	 * @return list<mixed> The remaining entries, reindexed.
	 */
	private static function listWithoutValues(array $relations, array $values): array {
		return array_values(array_filter($relations, static fn (mixed $value): bool => in_array($value, $values, true) === false));
	}//end listWithoutValues()

	/**
	 * A path-keyed relations index without the paths under the given properties.
	 *
	 * @param array<int|string, mixed> $relations  The stored index, by path.
	 * @param list<string>             $properties The property names whose paths are left out.
	 *
	 * @return array<int|string, mixed> The remaining entries, keyed by path.
	 */
	private static function indexWithoutProperties(array $relations, array $properties): array {
		return array_filter(
			$relations,
			static fn (int|string $path): bool => in_array(explode('.', (string)$path, 2)[0], $properties, true) === false,
			ARRAY_FILTER_USE_KEY
		);
	}//end indexWithoutProperties()

}//end class
