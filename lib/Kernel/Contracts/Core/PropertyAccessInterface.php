<?php

/**
 * Core port: which properties of an object a caller may read or write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\SchemaProperty;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRulesInterface;

/**
 * What a caller outside Core asks of the property rules (core.md section 3.2).
 *
 * Implemented by Service/PropertyRbacHandler with its own methods.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface PropertyAccessInterface {

	/**
	 * What a stored audit entry keeps in place of a writeOnly value.
	 */
	public const WRITE_ONLY_MARKER = '[writeOnly changed]';

	/**
	 * The audit change-set key listing the declared nested writeOnly paths that changed.
	 */
	public const WRITE_ONLY_CHANGED_PATHS = '@writeOnlyChanged';

	/**
	 * Whether the current user can read a property of this object.
	 *
	 * @param SchemaProperty        $property The schema and the property name to check.
	 * @param PropertyAccessRequest $request  The object data (for conditional matching).
	 *
	 * @return bool True if the user can read the property.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
	 */
	public function canReadProperty(SchemaProperty $property, PropertyAccessRequest $request): bool;

	/**
	 * The object with the properties the caller may not read removed.
	 *
	 * @param Schema $schema The schema.
	 * @param array  $object The object data.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function filterReadableProperties(Schema $schema, array $object): array;

	/**
	 * The properties of a write the caller may not make: hidden by the object's state, or refused by the property rules.
	 *
	 * @param Schema        $schema The schema the object belongs to.
	 * @param PropertyWrite $write  The stored object, the create flag and the incoming data.
	 *
	 * @return array<int, string> The refused property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
	 */
	public function unauthorizedWrites(Schema $schema, PropertyWrite $write): array;

	/**
	 * The object with the write-only properties removed.
	 *
	 * @param Schema $schema The schema.
	 * @param array  $object The object data.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function stripWriteOnlyProperties(Schema $schema, array $object): array;

	/**
	 * An audit change set without its writeOnly values, as every reader gets it.
	 *
	 * @param Schema $schema  The schema of the audited object.
	 * @param array  $changed The change set.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function stripWriteOnlyChanges(Schema $schema, array $changed): array;

	/**
	 * An audit change set as it is stored: a marker in place of every writeOnly value.
	 *
	 * @param Schema $schema  The schema of the audited object.
	 * @param array  $changed The change set.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function storedWriteOnlyChanges(Schema $schema, array $changed): array;

	/**
	 * The field rules of the lifecycle state the object is in.
	 *
	 * @param Schema $schema The schema.
	 * @param array  $object The object data.
	 *
	 * @return StateFieldRulesInterface
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function stateFieldRulesFor(Schema $schema, array $object): StateFieldRulesInterface;

	/**
	 * Whether a summary over this property's values (a grouping, a count per value) may be shown to the caller.
	 *
	 * Refused for a property shown only on an explicit reveal outside a trusted context, and for a governed
	 * property the caller's read rule does not admit; fails closed.
	 *
	 * @param Schema|null $schema   The schema the property belongs to; null for a metadata field.
	 * @param string      $property The property name.
	 *
	 * @return bool Whether the summary may be shown.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function maySummariseValues(?Schema $schema, string $property): bool;
}//end interface
