<?php

/**
 * ObjectSourceProviderLoaderInterface: how another component adds its object-source providers.
 *
 * The providers join the shared registry on its first read, after the built-in ones, so booting
 * builds none of them. A provider that cannot be resolved is logged and skipped.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Adds a component's object-source providers to the shared registry.
 */
interface ObjectSourceProviderLoaderInterface {

	/**
	 * Add providers, resolved by class from the container, when the registry is first read.
	 *
	 * @param list<class-string> $providerClasses The provider classes, in order.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function addProviders(array $providerClasses): void;
}//end interface
