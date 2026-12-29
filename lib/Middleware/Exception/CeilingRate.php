<?php

/**
 * A caller's administered ceiling and the window it applies over.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Exception;

/**
 * The number of calls a caller may make, and the window in seconds that number applies over.
 *
 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
 */
final readonly class CeilingRate {

	/**
	 * Constructor.
	 *
	 * @param int $limit         The administered ceiling.
	 * @param int $windowSeconds The window the ceiling applies over.
	 */
	public function __construct(
		public int $limit,
		public int $windowSeconds,
	) {
	}//end __construct()
}//end class
