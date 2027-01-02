<?php

/**
 * PropertyRulesInterface: one role of PropertyRbacHandlerInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Object\Permission
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\Permission;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\StateFieldRulesInterface;

/**
 * The property rules of a schema: its read-only properties, its property authorisations and its state-field rules.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface}, which extends it.
 */
interface PropertyRulesInterface {

	/**
	 * The properties the current user may read but may not change, for one object.
	 *
	 * @param Schema               $schema The object's schema.
	 * @param array<string, mixed> $object The object data, for a rule's `match` condition.
	 *
	 * @return array<int, string> The read-only property names, in schema order.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-the-client-knows-which-fields-it-may-not-change
	 */
	public function readOnlyProperties(Schema $schema, array $object = []): array;

	/**
	 * Every property of the schema that declares an authorization block, by name.
	 *
	 * The same map as the deprecated `Schema::getPropertiesWithAuthorization()`,
	 * so an area above Core reads it without the entity constructing a Core class.
	 *
	 * @param Schema $schema The schema whose properties are read.
	 *
	 * @return array<string, array<string, mixed>> The authorization block per property name.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function propertyAuthorizations(Schema $schema): array;

	/**
	 * The lifecycle state's field rules for one object.
	 *
	 * @param Schema $schema Schema containing the lifecycle annotation
	 * @param array  $object Object data to resolve against
	 *
	 * @return StateFieldRulesInterface The hidden, read-only and required lists
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function stateFieldRulesFor(Schema $schema, array $object): StateFieldRulesInterface;
}//end interface
