<?php

/**
 * The terms an owner asks a new access link to carry, read from the request.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use OCA\OpenRegister\Service\Sharing\LinkJourneyGuard;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use OCP\IRequest;

/**
 * Reads and checks the terms of a link about to be minted.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class AccessLinkMintTerms {

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request  Current request.
	 * @param LinkJourneyGuard|null $journeys Decides whether an `edit` link may open its journey; null refuses every `edit` link.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ?LinkJourneyGuard $journeys,
	) {
	}//end __construct()

	/**
	 * The terms the request asks for.
	 *
	 * @return AccessLinkTerms
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function requested(): AccessLinkTerms {
		return new AccessLinkTerms(
			capabilities: $this->capabilities(),
			expiresAt: TrimmedRequestParam::read(request: $this->request, name: 'expiresAt'),
			password: TrimmedRequestParam::read(request: $this->request, name: 'password'),
			label: TrimmedRequestParam::read(request: $this->request, name: 'label'),
			journey: TrimmedRequestParam::read(request: $this->request, name: 'journey')
		);
	}//end requested()

	/**
	 * Why the journey on an `edit` link may not be opened; null when nothing stops it.
	 *
	 * @param LinkMintRequest $mintRequest The request to mint.
	 *
	 * @return string|null The refusal message, or null.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function journeyRefusal(LinkMintRequest $mintRequest): ?string {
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

	/**
	 * The requested capability names, as a list of strings.
	 *
	 * @return array<int, string>
	 */
	private function capabilities(): array {
		$value = $this->request->getParam('capabilities', []);

		if (is_string($value) === true) {
			$value = explode(',', $value);
		}

		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_string'));
	}//end capabilities()
}//end class
