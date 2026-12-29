<?php

/**
 * RegisterQualifiedNames: root field names two schemas share are qualified by register.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-a-schema-name-two-registers-share-is-qualified-by-register
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema as RegisterSchema;

/**
 * Renames the root fields of schemas whose slug another schema shares (#2591).
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-a-schema-name-two-registers-share-is-qualified-by-register
 */
final class RegisterQualifiedNames {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface|null $registerMapper Names the register a schema is in; null qualifies by schema id.
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-a-schema-name-two-registers-share-is-qualified-by-register
	 */
	public function __construct(private readonly ?RegisterMapperInterface $registerMapper=null) {
	}//end __construct()

	/**
	 * The entries, with register-qualified field names where two schemas share one (#2591).
	 *
	 * Root fields are named after the schema slug. Two registers that each
	 * declare an `employee` schema used to produce one `employee` field, the
	 * last schema loaded silently winning: a query written for one register read
	 * the other's data. Every entry whose singular or plural name another entry
	 * also has is now named `<register slug>_<name>` (the register it is first
	 * found in; `schema<id>` when it is in none, or when the register slug does
	 * not tell them apart), and the bare name is not offered at all, so an
	 * ambiguous query fails validation instead of answering from the wrong
	 * register.
	 *
	 * @param array<int, SchemaEntry> $entries One entry per schema.
	 *
	 * @return array<int, SchemaEntry> The entries to expose.
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-a-schema-name-two-registers-share-is-qualified-by-register
	 */
	public function entries(array $entries): array {
		$uses   = self::nameUses(entries: $entries);
		$state  = ['slugs' => null, 'taken' => []];
		$result = [];
		foreach ($entries as $entry) {
			if (self::isShared(entry: $entry, uses: $uses) === false) {
				$result[] = $entry;
				continue;
			}

			$result[] = $this->qualifyShared(entry: $entry, state: $state);
		}

		return $result;
	}//end entries()

	/**
	 * A shared entry qualified by its register, or by its schema id when that name is taken already.
	 *
	 * The register slugs are read once, on the first shared entry.
	 *
	 * @param SchemaEntry                                                      $entry The entry.
	 * @param array{slugs: array<int|string, string>|null, taken: array<string, true>} $state The slugs read so far and the names given out.
	 *
	 * @return SchemaEntry
	 */
	private function qualifyShared(SchemaEntry $entry, array &$state): SchemaEntry {
		$state['slugs'] ??= $this->registerSlugs();
		$prefix = $this->qualifierFor(schema: $entry->schema, slugs: $state['slugs']);
		if (isset($state['taken'][$prefix.'_'.$entry->plural]) === true) {
			$prefix = 'schema'.$entry->schema->getId();
		}

		$state['taken'][$prefix.'_'.$entry->plural] = true;
		return self::qualified(entry: $entry, prefix: $prefix);
	}//end qualifyShared()

	/**
	 * How many schemas use each name, as singular or plural (a schema whose two are equal counts once).
	 *
	 * @param array<int, SchemaEntry> $entries One entry per schema.
	 *
	 * @return array<string, int> Uses per name.
	 */
	private static function nameUses(array $entries): array {
		$uses = [];
		foreach ($entries as $entry) {
			foreach (array_unique([$entry->singular, $entry->plural]) as $name) {
				$uses[$name] = ($uses[$name] ?? 0) + 1;
			}
		}

		return $uses;
	}//end nameUses()

	/**
	 * Whether another schema also uses the entry's singular or plural name.
	 *
	 * @param SchemaEntry        $entry The entry.
	 * @param array<string, int> $uses  Uses per name.
	 *
	 * @return bool
	 */
	private static function isShared(SchemaEntry $entry, array $uses): bool {
		return ($uses[$entry->singular] ?? 0) >= 2 || ($uses[$entry->plural] ?? 0) >= 2;
	}//end isShared()

	/**
	 * The entry under names prefixed with its qualifier.
	 *
	 * @param SchemaEntry $entry  The entry.
	 * @param string      $prefix The qualifier.
	 *
	 * @return SchemaEntry
	 */
	private static function qualified(SchemaEntry $entry, string $prefix): SchemaEntry {
		return new SchemaEntry(
			schema: $entry->schema,
			singular: $prefix.'_'.$entry->singular,
			plural: $prefix.'_'.$entry->plural,
			objectType: $entry->objectType
		);
	}//end qualified()

	/**
	 * The field-name prefix naming the register a schema belongs to.
	 *
	 * @param RegisterSchema        $schema The schema.
	 * @param array<int|string, string> $slugs Register slug per register id.
	 *
	 * @return string The prefix.
	 */
	private function qualifierFor(RegisterSchema $schema, array $slugs): string {
		$registerId = null;
		if ($this->registerMapper !== null && $schema->getId() !== null) {
			$registerId = $this->registerMapper->getFirstRegisterWithSchema(schemaId: (int)$schema->getId());
		}

		$slug = ($slugs[$registerId] ?? '');
		if ($registerId === null || $slug === '') {
			return 'schema'.$schema->getId();
		}

		return (new GraphQLNames())->toFieldName(slug: (string)$slug);
	}//end qualifierFor()

	/**
	 * Register slug per register id; empty without a register mapper.
	 *
	 * @return array<int|string, string>
	 */
	private function registerSlugs(): array {
		if ($this->registerMapper === null) {
			return [];
		}

		return $this->registerMapper->getIdToSlugMap();
	}//end registerSlugs()
}//end class
