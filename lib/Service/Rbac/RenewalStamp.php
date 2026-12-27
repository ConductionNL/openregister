<?php

/**
 * Who renewed a token grant, and when.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The `by` and `at` of one renewal entry {@see TokenGrantRenewals::after()} appends.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
final readonly class RenewalStamp {

	/**
	 * Bundle the stamp.
	 *
	 * @param string $actor Who wrote the grant.
	 * @param string $at    When, as an ATOM date.
	 */
	public function __construct(
		public string $actor,
		public string $at,
	) {
	}//end __construct()
}//end class
