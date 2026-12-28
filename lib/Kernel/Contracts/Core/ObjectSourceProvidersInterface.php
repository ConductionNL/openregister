<?php

/**
 * ObjectSourceProvidersInterface: what another area asks of the object source registry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Adds object-source providers to Core's shared registry, at once or on its first read.
 *
 * Bound to ObjectSourceRegistry in ObjectSourceWiring, so an area that brings
 * its own providers asks for this port rather than naming the registry class.
 *
 * @spec openspec/changes/object-source-providers/tasks.md#task-1.2
 */
interface ObjectSourceProvidersInterface {

	/**
	 * Add a provider; a second provider with the same id is ignored.
	 *
	 * @param ObjectSourceProviderInterface $provider The provider.
	 *
	 * @return bool True when it was added.
	 */
	public function addProvider(ObjectSourceProviderInterface $provider): bool;

	/**
	 * Run a loader on the registry's first read instead of now.
	 *
	 * @param callable(ObjectSourceProvidersInterface): void $loader Receives the registry.
	 *
	 * @return void
	 */
	public function addLoader(callable $loader): void;
}//end interface
