<?php

/**
 * OpenRegister access link publishing services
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

use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkMintGuardInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubjectLinks;
use OCA\OpenRegister\Service\Sharing\LinkJourneyGuard;

/**
 * The services the access link API needs only to publish a subject: who may mint,
 * the links already on a subject, and the journey an `edit` link opens.
 *
 * @spec openspec/specs/public-access-links/spec.md
 * @spec openspec/specs/public-access-links/spec.md#requirement-whoever-may-publish-a-subject-sees-and-revokes-every-link-on-it-req-abl-005
 */
final class AccessLinkPublishing {
	/**
	 * Bundle the publishing services.
	 *
	 * @param AccessLinkMintGuardInterface $mintGuard    Decides whether a caller may publish a subject.
	 * @param AccessLinkSubjectLinks       $subjectLinks Lists and revokes every link on a subject the caller may publish.
	 * @param LinkJourneyGuard|null        $journeys     Decides whether an `edit` link may open its journey; null refuses every `edit` link.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function __construct(
		public readonly AccessLinkMintGuardInterface $mintGuard,
		public readonly AccessLinkSubjectLinks $subjectLinks,
		public readonly ?LinkJourneyGuard $journeys = null,
	) {
	}//end __construct()
}//end class
