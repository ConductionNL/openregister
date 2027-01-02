<?php

/**
 * OpenRegister access link domain
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\AccessLinkReaderInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkActsInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;

/**
 * The domain services of the access link API.
 *
 * @spec openspec/specs/public-access-links/spec.md
 * @spec openspec/specs/public-access-links/spec.md#requirement-whoever-may-publish-a-subject-sees-and-revokes-every-link-on-it-req-abl-005
 */
final class AccessLinkDomain {
	/**
	 * Bundle the services.
	 *
	 * @param AccessLinkServiceInterface $links      The link lifecycle.
	 * @param AccessLinkReaderInterface  $reader     Serves what a link opens.
	 * @param AccessLinkActsInterface    $acts       Performs the comment and the upload, as the link.
	 * @param AccessLinkPublishing       $publishing Who may publish a subject, its links and the journey of an `edit` link.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function __construct(
		public readonly AccessLinkServiceInterface $links,
		public readonly AccessLinkReaderInterface $reader,
		public readonly AccessLinkActsInterface $acts,
		public readonly AccessLinkPublishing $publishing,
	) {
	}//end __construct()
}//end class
