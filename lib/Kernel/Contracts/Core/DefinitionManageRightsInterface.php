<?php

/**
 * Core port: who may manage a register or schema definition.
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
 * What a caller outside Core asks of the definition write rights of the signed-in user.
 *
 * Implemented by Service/Rbac/DefinitionWriteRights. Service/Rbac/DefinitionWriteRightsInterface
 * extends this port, so its existing readers decide unchanged.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface DefinitionManageRightsInterface {

	/**
	 * Whether the signed-in user is an administrator.
	 *
	 * @return bool False without a signed-in user.
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-a-definition-tool-holds-the-caller-to-the-rights-of-the-rest-routes
	 */
	public function isAdmin(): bool;

	/**
	 * Whether the signed-in user may manage a definition with this authorization.
	 *
	 * Without a `manage` rule only an administrator may. An entry is a group id
	 * or an array with a `group`.
	 *
	 * @param array|null $authorization The authorization block of the definition.
	 *
	 * @return bool True for an administrator or a member of a named group.
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-a-definition-tool-holds-the-caller-to-the-rights-of-the-rest-routes
	 */
	public function mayManage(?array $authorization): bool;
}//end interface
