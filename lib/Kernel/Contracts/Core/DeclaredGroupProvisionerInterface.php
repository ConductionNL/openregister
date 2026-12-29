<?php

/**
 * Core port: create the Nextcloud groups a configuration declares.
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
 * What Configuration asks of group provisioning when it imports a configuration.
 *
 * Implemented by Service/Authorization/GroupProvisioner.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface DeclaredGroupProvisionerInterface {

	/**
	 * Create every declared group that does not yet exist. Never throws for one group's failure.
	 *
	 * @param string[] $groups     Provisionable group ids.
	 * @param string   $declaredBy The declaring app id, for log attribution.
	 *
	 * @return array{created: string[], existing: string[], failed: string[]} What happened, per group.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function provision(array $groups, string $declaredBy): array;
}//end interface
