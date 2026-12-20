<?php

/**
 * Finds a property of a schema by the identifier an app configured.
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * RegisterResolverService's property match: the map key first, then a
 * definition's slug, name or id.
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */
final class SchemaPropertyMatch {

	/**
	 * Match a property by array key first (canonical name in property maps), then by slug / name / id.
	 *
	 * @param array<mixed> $properties The schema's property map.
	 * @param string       $propertyId The configured property identifier.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null The match, or null.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 */
	public function match(array $properties, string $propertyId): ?array {
		if (isset($properties[$propertyId]) === true && is_array($properties[$propertyId]) === true) {
			return [$propertyId, $properties[$propertyId]];
		}

		return $this->scanProperties(properties: $properties, propertyId: $propertyId);
	}//end match()

	/**
	 * Fall back to scanning the property definitions by slug / name / id.
	 *
	 * @param array<mixed> $properties The schema's property map.
	 * @param string       $propertyId The configured property identifier.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null The match, or null.
	 */
	private function scanProperties(array $properties, string $propertyId): ?array {
		foreach ($properties as $key => $definition) {
			if (is_array($definition) === false) {
				continue;
			}

			if (in_array($propertyId, $this->propertyIdentifiers(definition: $definition), true) === true) {
				return [(string)$key, $definition];
			}
		}

		return null;
	}//end scanProperties()

	/**
	 * The slug, name and id of a property definition, as strings.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 *
	 * @return array<int, string> The candidate identifiers.
	 */
	private function propertyIdentifiers(array $definition): array {
		return [
			(string)($definition['slug'] ?? ''),
			(string)($definition['name'] ?? ''),
			(string)($definition['id'] ?? ''),
		];
	}//end propertyIdentifiers()
}//end class
