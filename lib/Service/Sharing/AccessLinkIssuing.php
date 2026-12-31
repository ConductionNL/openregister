<?php

/**
 * What issuing an access link to its holder takes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCP\IURLGenerator;

/**
 * The two secrets a link carries and the URL generator for the address its holder is given.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
 */
final readonly class AccessLinkIssuing {

	/**
	 * Bundle the collaborators.
	 *
	 * @param AccessLinkSecrets $secrets      The RNG for the anchor and the password hasher.
	 * @param IURLGenerator     $urlGenerator The URL generator, for the link a holder is given.
	 */
	public function __construct(
		public AccessLinkSecrets $secrets,
		public IURLGenerator $urlGenerator,
	) {
	}//end __construct()
}//end class
