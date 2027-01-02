<?php

/**
 * The terms a mint request asks for, and whether its journey may open.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use OCA\OpenRegister\Service\Sharing\LinkJourneyGuard;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;

/**
 * Reads the terms of a mint request and refuses an `edit` link whose
 * journey may not open over its object.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class AccessLinkMintTerms {
	/**
	 * Constructor.
	 *
	 * @param AccessLinkHolderRequest $holderRequest The request reads.
	 * @param LinkJourneyGuard|null   $journeys      Decides whether an `edit` link may open its journey; null refuses every `edit` link with a journey.
	 */
	public function __construct(
		private readonly AccessLinkHolderRequest $holderRequest,
		private readonly ?LinkJourneyGuard $journeys,
	) {
	}//end __construct()

	/**
	 * The terms the request asks for.
	 *
	 * @return AccessLinkTerms The terms.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function requested(): AccessLinkTerms {
		return new AccessLinkTerms(
			capabilities: $this->holderRequest->capabilitiesParam(),
			expiresAt: $this->holderRequest->stringParam(name: 'expiresAt'),
			password: $this->holderRequest->stringParam(name: 'password'),
			label: $this->holderRequest->stringParam(name: 'label'),
			journey: $this->holderRequest->stringParam(name: 'journey')
		);
	}//end requested()

	/**
	 * Why an `edit` link over this object may not open the requested journey, or null.
	 *
	 * Asked only when the request names both `edit` and a journey on an object
	 * link; any other combination is refused by the link service's own rules.
	 *
	 * @param LinkMintRequest $mintRequest What to mint
	 *
	 * @return string|null The refusal, or null
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md
	 */
	public function journeyRefusal(LinkMintRequest $mintRequest): string|null {
		$journey = trim((string)$mintRequest->terms->journey);
		$names = array_map(static fn (string $name): string => strtolower(trim($name)), $mintRequest->terms->capabilities);
		$edits = in_array(AccessLink::CAP_EDIT, $names, true);
		if ($journey === '' || $edits === false || $mintRequest->subjectType !== AccessLink::SUBJECT_OBJECT) {
			return null;
		}

		if ($this->journeys === null) {
			return 'Links that change a record are not available.';
		}

		return $this->journeys->mintRefusal(objectUuid: trim($mintRequest->subjectId), journeyId: $journey);
	}//end journeyRefusal()
}//end class
