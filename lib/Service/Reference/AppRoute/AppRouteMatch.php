<?php

/**
 * OpenRegister App Route Match
 *
 * What a link resolved to through an app route: the route, the object
 * identifier and the register and schema slugs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference\AppRoute;


/**
 * A link matched against one app route.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
final class AppRouteMatch {

	/**
	 * Constructor.
	 *
	 * @param AppRoute    $route        The route that matched.
	 * @param string|null $identifier   The object uuid or id, null for a page route.
	 * @param string|null $registerSlug The register slug, literal or from the path.
	 * @param string|null $schemaSlug   The schema slug, literal or from the path.
	 */
	public function __construct(
		public readonly AppRoute $route,
		public readonly ?string $identifier,
		public readonly ?string $registerSlug,
		public readonly ?string $schemaSlug,
	) {
	}//end __construct()

	/**
	 * Whether the link names an object rather than a page.
	 *
	 * @return bool
	 */
	public function isObject(): bool {
		return $this->route->kind === AppRoute::KIND_OBJECT;
	}//end isObject()
}//end class
