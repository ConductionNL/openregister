<?php
/**
 * RouteUrls: Open Register's route URLs through the shared template cache.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\RouteUrlsInterface;
use OCP\IURLGenerator;

/**
 * Builds each URL with a RouteUrlTemplate over the cache and scope of RouteTemplateSource.
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-save-builds-the-objects-uri-without-loading-the-route-table
 */
final class RouteUrls implements RouteUrlsInterface {
	/**
	 * Bundle the URL generator and the template cache.
	 *
	 * @param IURLGenerator       $urls   The URL generator.
	 * @param RouteTemplateSource $source The shared cache and the scope of the templates.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-save-builds-the-objects-uri-without-loading-the-route-table
	 */
	public function __construct(
		private readonly IURLGenerator $urls,
		private readonly RouteTemplateSource $source,
	) {
	}//end __construct()

	/**
	 * The absolute URL of a route without parameters.
	 *
	 * @param string $route The route name.
	 *
	 * @return string The absolute URL.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-save-builds-the-objects-uri-without-loading-the-route-table
	 */
	#[\Override]
	public function absolute(string $route): string {
		return (new RouteUrlTemplate(
			urls: $this->urls,
			templates: $this->source->cache(),
			scope: $this->source->scope()
		))->absolute(route: $route);
	}//end absolute()
}//end class
