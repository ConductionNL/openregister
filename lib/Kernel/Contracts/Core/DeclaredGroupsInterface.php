<?php

/**
 * Core port: the RBAC groups a configuration document declares.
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
 * What the configuration import and export ask of the declared-group reading.
 *
 * Implemented by Service/Authorization/RbacGroupCollector.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface DeclaredGroupsInterface {

	/**
	 * The provisionable group ids a configuration document declares.
	 *
	 * @param array<string, mixed> $document The decoded configuration document.
	 *
	 * @return string[] Unique group ids, reserved principals removed.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function fromDocument(array $document): array;

	/**
	 * The group ids named in the authorization blocks of a map of definitions.
	 *
	 * @param mixed $owners A map of definitions each optionally carrying `authorization`.
	 *
	 * @return string[] Group ids (unfiltered).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function fromAuthorizationOwners(mixed $owners): array;

	/**
	 * The group ids named in a map of schema definitions and their properties.
	 *
	 * @param mixed $schemas The document's `components.schemas` map.
	 *
	 * @return string[] Group ids (unfiltered).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function fromSchemaDefinitions(mixed $schemas): array;

	/**
	 * The group ids that may become Nextcloud groups.
	 *
	 * @param mixed[] $groups The raw collected group ids.
	 *
	 * @return string[] Provisionable group ids.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function provisionable(array $groups): array;
}//end interface
