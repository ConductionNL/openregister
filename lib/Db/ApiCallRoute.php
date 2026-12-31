<?php

/**
 * ApiCallRoute: the route pattern and HTTP method one API call was made on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * The route pattern and the HTTP method of one API call, the part of an ApiCallKey that names what was called.
 *
 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
 */
final readonly class ApiCallRoute {
	/**
	 * Constructor.
	 *
	 * @param string $route  The route pattern.
	 * @param string $method The HTTP method.
	 */
	public function __construct(
		public string $route,
		public string $method,
	) {
	}//end __construct()
}//end class
