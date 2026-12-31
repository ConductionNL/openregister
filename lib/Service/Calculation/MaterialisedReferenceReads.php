<?php

/**
 * OpenRegister Materialised Reference Reads
 *
 * Which fields of a target schema another schema's materialised calculations
 * read, through the `x-openregister-references` (mode `relatedObject`) it
 * declares. ReferencedCalculationRefresher asks it which referrers a changed
 * field makes stale.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

use OCA\OpenRegister\Db\Schema;

/**
 * Reads a schema's declared references and materialised expressions for the target fields they read.
 *
 * Pure: it reads only the two schemas it is given.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
 */
final class MaterialisedReferenceReads {

	/**
	 * The fields of the target schema a schema's materialised calculations read, by the field that points at it.
	 *
	 * @param Schema $schema The schema that may point at the target.
	 * @param Schema $target The updated object's schema.
	 *
	 * @return array<string, array<int, string>> The pointing field => the target fields read.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	public function dependencies(Schema $schema, Schema $target): array {
		$references = self::listOrEmpty(value: (($schema->getConfiguration() ?? [])['x-openregister-references'] ?? []));
		if ($references === []) {
			return [];
		}

		$text  = (string) json_encode(self::materialisedExpressions(schema: $schema));
		$found = [];
		foreach ($references as $name => $spec) {
			$field = self::pointingField(spec: $spec, target: $target);
			if ($field !== null) {
				$found = self::withFieldReads(found: $found, reads: [$field => self::refReads(name: (string) $name, text: $text)]);
			}
		}

		return $found;
	}//end dependencies()

	/**
	 * The target fields an encoded expression text reads through one reference, as `@ref.<name>.<field>`.
	 *
	 * @param string $name The reference name.
	 * @param string $text The JSON-encoded materialised expressions.
	 *
	 * @return array<int, string> The fields read, in order of appearance.
	 */
	private static function refReads(string $name, string $text): array {
		preg_match_all('/"@ref\.'.preg_quote($name, '/').'\.([A-Za-z0-9_]+)/', $text, $matches);
		return $matches[1];
	}//end refReads()

	/**
	 * Merge fields read, by pointing field, into the found map; a field with no reads adds nothing.
	 *
	 * @param array<string, array<int, string>> $found The reads found so far.
	 * @param array<string, array<int, string>> $reads The pointing field => the target fields it reads.
	 *
	 * @return array<string, array<int, string>> The merged map, each list distinct.
	 */
	private static function withFieldReads(array $found, array $reads): array {
		foreach ($reads as $field => $read) {
			if ($read !== []) {
				$found[$field] = array_values(array_unique([...($found[$field] ?? []), ...$read]));
			}
		}

		return $found;
	}//end withFieldReads()

	/**
	 * A configured value when it is an array, else an empty list.
	 *
	 * @param mixed $value The configured value.
	 *
	 * @return array<mixed>
	 */
	private static function listOrEmpty(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end listOrEmpty()

	/**
	 * The expressions of a schema's enabled materialised calculations.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, mixed>
	 */
	private static function materialisedExpressions(Schema $schema): array {
		$annotation = self::listOrEmpty(value: (($schema->getConfiguration() ?? [])['x-openregister-calculations'] ?? []));
		$properties = self::listOrEmpty(value: $schema->getProperties());

		$expressions = [];
		foreach ((new PropertyCalculations())->merge(annotation: $annotation, properties: $properties) as $spec) {
			if (self::isEnabledMaterialised(spec: $spec) === true) {
				$expressions[] = ($spec['expression'] ?? null);
			}
		}

		return $expressions;
	}//end materialisedExpressions()

	/**
	 * Whether a calculation declaration is materialised and not disabled.
	 *
	 * @param mixed $spec The calculation declaration.
	 *
	 * @return bool
	 */
	private static function isEnabledMaterialised(mixed $spec): bool {
		return is_array($spec) === true && ($spec['materialise'] ?? false) === true && ($spec['enabled'] ?? true) !== false;
	}//end isEnabledMaterialised()

	/**
	 * The field a declared reference follows to the target schema, null when it does not point there.
	 *
	 * @param mixed  $spec   The reference declaration.
	 * @param Schema $target The updated object's schema.
	 *
	 * @return string|null
	 */
	private static function pointingField(mixed $spec, Schema $target): ?string {
		if (self::isRelatedObjectReference(spec: $spec) === false) {
			return null;
		}

		$names = array_filter([strtolower((string) $target->getSlug()), (string) $target->getId(), (string) $target->getUuid()]);
		if (in_array(strtolower((string) ($spec['schema'] ?? '')), $names, true) === false) {
			return null;
		}

		return $spec['field'];
	}//end pointingField()

	/**
	 * Whether a reference declaration follows a related object through a named field.
	 *
	 * @param mixed $spec The reference declaration.
	 *
	 * @return bool
	 */
	private static function isRelatedObjectReference(mixed $spec): bool {
		return is_array($spec) === true && ($spec['mode'] ?? '') === 'relatedObject' && is_string($spec['field'] ?? null) === true;
	}//end isRelatedObjectReference()
}//end class
