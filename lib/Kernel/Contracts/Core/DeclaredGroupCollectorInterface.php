<?php

/**
 * Core port: the group ids a configuration document or export declares.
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

/**
 * What Configuration asks of the declared-group collector when it imports or exports a configuration.
 *
 * Implemented by Service/Authorization/RbacGroupCollector.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface DeclaredGroupCollectorInterface {

	/**
	 * Every group id a configuration document declares, in its registers, schemas and scope map.
	 *
	 * @param array<string, mixed> $document The decoded configuration document.
	 *
	 * @return string[] Unique group ids, in first-seen order, reserved principals removed.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function fromDocument(array $document): array;

	/**
	 * Every group id named in the authorization blocks of a list of owners (registers).
	 *
	 * @param mixed $owners The owners, each with an optional authorization block.
	 *
	 * @return string[] The raw group ids, reserved principals included.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function fromAuthorizationOwners($owners): array;

	/**
	 * Every group id named in a list of schema definitions.
	 *
	 * @param mixed $schemas The schema definitions.
	 *
	 * @return string[] The raw group ids, reserved principals included.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function fromSchemaDefinitions($schemas): array;

	/**
	 * The group ids that may be provisioned: reserved principals and invalid ids removed, deduplicated.
	 *
	 * @param string[] $groups The raw group ids.
	 *
	 * @return string[] The provisionable group ids.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function provisionable(array $groups): array;
}//end interface
