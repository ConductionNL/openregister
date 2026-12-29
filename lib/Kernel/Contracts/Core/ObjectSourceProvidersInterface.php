<?php
/**
 * ObjectSourceProvidersInterface: where another area adds its object-source providers.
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
 * The registration side of the shared object-source registry.
 *
 * The registry (Core) serves schema objects from the providers it holds;
 * another area (Integrations) adds its providers at boot through this port,
 * so it never names the registry class. Core binds the registry to it in its
 * own bindings, as the same shared instance.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
 */
interface ObjectSourceProvidersInterface {

	/**
	 * Register a provider; on a duplicate id the first registration wins.
	 *
	 * @param ObjectSourceProviderInterface $provider The provider to register.
	 *
	 * @return bool True when accepted, false when rejected (duplicate id).
	 *
	 * @spec openspec/changes/object-source-providers/tasks.md#task-1.2
	 */
	public function addProvider(ObjectSourceProviderInterface $provider): bool;

	/**
	 * Add a loader that registers providers on the first read, never at registration.
	 *
	 * @param callable(ObjectSourceProvidersInterface): void $loader Receives the registry.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-source-providers/tasks.md#task-1.2
	 */
	public function addLoader(callable $loader): void;
}//end interface
