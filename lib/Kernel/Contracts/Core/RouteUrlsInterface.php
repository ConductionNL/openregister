<?php
/**
 * RouteUrlsInterface: Open Register's own route URLs, kept in the shared route cache.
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
 * Core's way for another area to build an Open Register URL without the route table.
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-save-builds-the-objects-uri-without-loading-the-route-table
 */
interface RouteUrlsInterface {
	/**
	 * The absolute URL of a route without parameters, as IURLGenerator::linkToRouteAbsolute() gives it.
	 *
	 * @param string $route The route name.
	 *
	 * @return string The absolute URL.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-save-builds-the-objects-uri-without-loading-the-route-table
	 */
	public function absolute(string $route): string;
}//end interface
