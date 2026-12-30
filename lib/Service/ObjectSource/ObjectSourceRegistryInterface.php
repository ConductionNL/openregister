<?php

/**
 * ObjectSourceRegistryInterface: what the object read, save, render and delete paths use of ObjectSourceRegistry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderInterface;

/**
 * Look up the provider that serves a schema's objects.
 *
 * The lookup role of the registry. Adding providers is the other role,
 * ObjectSourceProvidersInterface; both are answered by the same shared
 * instance.
 *
 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
 */
interface ObjectSourceRegistryInterface {

	/**
	 * Look up a provider by id.
	 *
	 * @param string $id The provider id (e.g. 'caldav-vtodo').
	 *
	 * @return ObjectSourceProviderInterface|null Provider, or null when unknown.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
	 */
	public function get(string $id): ?ObjectSourceProviderInterface;
}//end interface
