<?php

/**
 * Reads a schema's party declaration into a PartyDefinition.
 *
 * Split out of PartyDefinition, so the classes that only read a declaration
 * off a schema (PartyService and PartyParent) depend on this reader, and the
 * definition keeps the questions asked of it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/party-model/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

use OCA\OpenRegister\Db\Schema;

/**
 * Reads `x-openregister-party` into a PartyDefinition, every key defaulted.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
 */
final class PartyDefinitionReader {

	/**
	 * Read a schema's declaration, null when the schema is not a party schema.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return PartyDefinition|null The declaration.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public static function fromSchema(Schema $schema): ?PartyDefinition {
		$annotation = $schema->getPartyAnnotation();
		if ($annotation === []) {
			return null;
		}

		return self::fromAnnotation(annotation: $annotation);
	}//end fromSchema()

	/**
	 * Read a declaration from the raw annotation.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-party` value.
	 *
	 * @return PartyDefinition The declaration, every key defaulted.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public static function fromAnnotation(array $annotation): PartyDefinition {
		return new PartyDefinition(
			kind: (self::text(value: ($annotation['kind'] ?? null)) ?? PartyDefinition::DEFAULT_KIND),
			properties: self::propertyNames(annotation: $annotation),
			maxDepth: self::depth(value: ($annotation['maxDepth'] ?? null)),
			merge: self::mergeRules(annotation: $annotation),
		);
	}//end fromAnnotation()

	/**
	 * The properties a party's name, addresses, indicators and parent live in.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-party` value.
	 *
	 * @return PartyPropertyNames The property names, defaulted.
	 */
	private static function propertyNames(array $annotation): PartyPropertyNames {
		return new PartyPropertyNames(
			nameProperty: self::text(value: ($annotation['nameProperty'] ?? null)),
			addressesProperty: (self::text(value: ($annotation['addressesProperty'] ?? null)) ?? 'addresses'),
			indicatorsProperty: (self::text(value: ($annotation['indicatorsProperty'] ?? null)) ?? 'indicators'),
			parentProperty: self::text(value: ($annotation['parentProperty'] ?? null)),
		);
	}//end propertyNames()

	/**
	 * How two parties merge: which properties survive and whether addresses are united.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-party` value.
	 *
	 * @return PartyMergeRules The rules, defaulted.
	 */
	private static function mergeRules(array $annotation): PartyMergeRules {
		$merge = ($annotation['merge'] ?? []);
		if (is_array($merge) === false) {
			$merge = [];
		}

		return new PartyMergeRules(
			survivingProperties: self::survivorsIn(merge: $merge),
			unionAddresses: (($merge['unionAddresses'] ?? true) !== false),
		);
	}//end mergeRules()

	/**
	 * The merge block's surviving properties, trimmed and without empties.
	 *
	 * @param array<string, mixed> $merge The merge block.
	 *
	 * @return array<int, string> The properties.
	 */
	private static function survivorsIn(array $merge): array {
		$surviving = [];
		foreach ((array)($merge['survivingProperties'] ?? []) as $property) {
			$property = trim((string)$property);
			if ($property !== '') {
				$surviving[] = $property;
			}
		}

		return $surviving;
	}//end survivorsIn()

	/**
	 * A trimmed non-empty string, or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null The text.
	 */
	private static function text(mixed $value): ?string {
		$text = trim((string)($value ?? ''));
		if ($text === '') {
			return null;
		}

		return $text;
	}//end text()

	/**
	 * A positive depth bound, defaulted.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return int The bound.
	 */
	private static function depth(mixed $value): int {
		$depth = (int)($value ?? 0);
		if ($depth < 1) {
			return PartyDefinition::DEFAULT_MAX_DEPTH;
		}

		return $depth;
	}//end depth()
}//end class
