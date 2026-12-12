<?php
/**
 * SchemaReferenceResolverInterface: a property's `$ref` resolved to a schema id, as Core resolves it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Resolves a schema reference (id, uuid, slug, path or URL) to the id of a schema.
 *
 * Core owns the resolution on its save path; areas above Core that compare a
 * property's `$ref` with a schema (the referenced-address notifier) ask through
 * this contract, bound in Core's own map.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
interface SchemaReferenceResolverInterface {

	/**
	 * The lookup scope of a caller that compares identities only: no RBAC, no tenancy.
	 */
	public const SYSTEM_SCOPE = ['_rbac' => false, '_multitenancy' => false];

	/**
	 * Resolve a schema reference to a schema id.
	 *
	 * @param string               $reference The schema reference to resolve.
	 * @param array<string, mixed> $scope     Named arguments for the schema lookup; {@see self::SYSTEM_SCOPE} for identity comparisons.
	 *
	 * @return null|numeric-string The resolved schema id, or null when none matches.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function resolveSchemaReference(string $reference, array $scope = []): ?string;
}//end interface
