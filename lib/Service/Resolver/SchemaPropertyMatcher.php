<?php

/**
 * OpenRegister SchemaPropertyMatcher
 *
 * Finds the schema property a resolver config key names: by its key in the
 * property map first, then by slug, name or id. Split out of
 * RegisterResolverService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Resolver
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Resolver;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Resolver\Exception\PropertyNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey;

/**
 * Match a configured property identifier against a schema's properties.
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */
final class SchemaPropertyMatcher {

	/**
	 * Locate the property on a schema by key, then by slug / name / id.
	 *
	 * @param Schema            $schema     The resolved schema.
	 * @param string            $propertyId The configured property identifier.
	 * @param ResolverConfigKey $config The app and config key the identifier came from, for the failure.
	 *
	 * @return array{0: string, 1: array<string, mixed>} The property key and definition.
	 *
	 * @throws PropertyNotFoundException If no property matches.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 */
	public function find(Schema $schema, string $propertyId, ResolverConfigKey $config): array {
		$match = $this->matchProperty(properties: $schema->getProperties(), propertyId: $propertyId);
		if ($match !== null) {
			return $match;
		}

		throw new PropertyNotFoundException(
			config: $config,
			resolvedValue: $propertyId,
			schemaIdentifier: (string)($schema->getSlug() ?? $schema->getUuid() ?? ''),
		);
	}//end find()

	/**
	 * Match a property by array key first (canonical name in property maps), then by slug / name / id.
	 *
	 * @param array<mixed> $properties The schema's property map.
	 * @param string       $propertyId The configured property identifier.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null The match, or null.
	 */
	private function matchProperty(array $properties, string $propertyId): ?array {
		if (isset($properties[$propertyId]) === true && is_array($properties[$propertyId]) === true) {
			return [$propertyId, $properties[$propertyId]];
		}

		foreach ($properties as $key => $definition) {
			if (is_array($definition) === true && in_array($propertyId, $this->identifiers(definition: $definition), true) === true) {
				return [(string)$key, $definition];
			}
		}

		return null;
	}//end matchProperty()

	/**
	 * The slug, name and id of a property definition, as strings.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 *
	 * @return array<int, string> The candidate identifiers.
	 */
	private function identifiers(array $definition): array {
		return [
			(string)($definition['slug'] ?? ''),
			(string)($definition['name'] ?? ''),
			(string)($definition['id'] ?? ''),
		];
	}//end identifiers()
}//end class
