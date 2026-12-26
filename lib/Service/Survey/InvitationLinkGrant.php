<?php

/**
 * Who an answering link is minted for and when its invitation expires.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survey;

use DateTimeImmutable;

/**
 * The user an answering link is minted for and the expiry of the invitation it belongs to.
 *
 * @spec openspec/specs/survey-object/spec.md
 */
final class InvitationLinkGrant {

	/**
	 * Name the minter and the expiry.
	 *
	 * @param string            $minter The user the link is minted for.
	 * @param DateTimeImmutable $expiry When the invitation expires.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $minter,
		public readonly DateTimeImmutable $expiry,
	) {
	}//end __construct()
}//end class
