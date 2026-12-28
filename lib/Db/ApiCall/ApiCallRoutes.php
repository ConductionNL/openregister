<?php

/**
 * OpenRegister ApiCallRoutes
 *
 * The route prefixes and the earliest last call of one read of who called those routes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\ApiCall
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\ApiCall;

use DateTime;

/**
 * Which caller records a callers-of-routes read selects: a route matching one of the prefixes, last called since a moment.
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-the-breaking-change-gate-shows-who-will-be-affected
 */
final class ApiCallRoutes {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $prefixes The route prefixes; a route matches one when it is the prefix or continues it with `/`.
	 * @param DateTime           $from     The earliest last call.
	 */
	public function __construct(
		public readonly array $prefixes,
		public readonly DateTime $from,
	) {
	}//end __construct()
}//end class
