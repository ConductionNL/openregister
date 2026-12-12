<?php

/**
 * One objects API request the lean entry point can serve (ADR-015).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

/**
 * The controller action, its URL parameters and the normal-stack path of a lean request.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanRoute {

	/**
	 * Build the route.
	 *
	 * @param string                $action    The `ObjectsController` method: index, show or create.
	 * @param array<string, string> $urlParams The route parameters (register, schema and, for show, id).
	 * @param string                $v1Path    The path of the same request on the normal stack, below `/index.php`.
	 */
	public function __construct(
		public readonly string $action,
		public readonly array $urlParams,
		public readonly string $v1Path,
	) {
	}//end __construct()

	/**
	 * Whether the route writes.
	 *
	 * @return bool True for create.
	 */
	public function writes(): bool {
		return $this->action === 'create';
	}//end writes()

	/**
	 * The Nextcloud route name of the action's `/api/v1/` alias, as the normal router sets it.
	 *
	 * @return string The route name.
	 */
	public function routeName(): string {
		return 'openregister.objects.' . $this->action . 'v1';
	}//end routeName()
}//end class
