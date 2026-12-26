<?php

/**
 * OpenRegister Objects Identity Filter
 *
 * Narrows the schemas a unified search covers to the provider identity its
 * `provider` filter asks for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

/**
 * Keeps the searchable schemas whose register/schema pair belongs to one provider identity.
 *
 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
 */
final class ObjectsIdentityFilter {
	/**
	 * Constructor.
	 *
	 * @param SearchProviderIdentities $identities   The identities the provider presents itself under, one per claiming app.
	 * @param SearchScopeCatalog       $scopeCatalog The searchable schemas described the way a scope names them.
	 */
	public function __construct(
		private readonly SearchProviderIdentities $identities,
		private readonly SearchScopeCatalog $scopeCatalog,
	) {
	}//end __construct()

	/**
	 * The schema ids narrowed to the pairs of one provider identity.
	 *
	 * No `provider` filter keeps the ids as they are, so a search of
	 * everything is unchanged. An identity id that names no identity narrows
	 * to nothing: searching an app that claimed nothing is an empty answer,
	 * never a widening back to everything. Narrowed before the chunk loop,
	 * like the scopes (D-4 of content-search-index).
	 *
	 * @param array<int, int> $schemaIds The searchable schema ids, already narrowed by the scopes.
	 * @param mixed           $identity  The `provider` filter value, or null for none.
	 *
	 * @return array<int, int> The schema ids of the identity's pairs.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	public function narrowed(array $schemaIds, mixed $identity): array {
		if ($this->namesIdentity(identity: $identity) === false || empty($schemaIds) === true) {
			return $schemaIds;
		}

		$owned = $this->identitySchemaIds(identity: (string)$identity);
		return array_values(array_intersect($schemaIds, $owned));
	}//end narrowed()


	/**
	 * Whether an explicitly filtered schema belongs to the requested identity.
	 *
	 * No `provider` filter keeps the schema. A schema reference this provider
	 * cannot resolve is kept too, so the search path refuses it by name.
	 *
	 * @param mixed    $identity The `provider` filter value, or null for none.
	 * @param int|null $schemaId The resolved schema id, or null when it did not resolve.
	 *
	 * @return bool True when the schema is searched.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	public function keepsSchema(mixed $identity, ?int $schemaId): bool {
		if ($this->namesIdentity(identity: $identity) === false || $schemaId === null) {
			return true;
		}

		return in_array($schemaId, $this->identitySchemaIds(identity: (string)$identity), true);
	}//end keepsSchema()


	/**
	 * Whether a `provider` filter value asks for one identity.
	 *
	 * @param mixed $identity The filter value.
	 *
	 * @return bool True when it is a non-empty string.
	 */
	private function namesIdentity(mixed $identity): bool {
		return is_string($identity) === true && trim($identity) !== '';
	}//end namesIdentity()


	/**
	 * The searchable schema ids whose pair belongs to an identity.
	 *
	 * A pair belongs to the app that claimed it, and an unclaimed pair to the
	 * OpenRegister identity, so the identities split the searchable schemas
	 * without overlap.
	 *
	 * @param string $identity The identity id.
	 *
	 * @return array<int, int> The schema ids; empty when the id names no identity.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	private function identitySchemaIds(string $identity): array {
		$wanted = $this->identities->byId(id: $identity);
		if ($wanted === null) {
			return [];
		}

		$ids = [];
		foreach ($this->scopeCatalog->describe() as $row) {
			$owner = $this->identities->forPair(registerSlug: $row['register'], schemaSlug: $row['slug']);
			if ($owner->id === $wanted->id) {
				$ids[] = $row['id'];
			}
		}

		return $ids;
	}//end identitySchemaIds()

}//end class
