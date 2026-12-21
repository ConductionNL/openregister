<?php

/**
 * What an owner asks to mint an access link over, when they may.
 *
 * Split out of AccessLinkController so the controller keeps its endpoints and
 * this class keeps one concern.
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
use OCA\OpenRegister\Service\Sharing\AccessLinkMintGuardInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use OCA\OpenRegister\Service\Sharing\LinkJourneyGuard;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use OCP\IRequest;
use OCP\IUser;

/**
 * Reads a mint request from the request and asks the guards whether it may go.
 *
 * THE MINT GUARD IS THE WHOLE ACCESS DECISION for a link: every read through
 * it afterwards runs without a session, so this is where a subject the caller
 * may not publish is turned away.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
 */
final class AccessLinkMintReader {
	/**
	 * Hold the guards.
	 *
	 * @param AccessLinkMintGuardInterface $mintGuard Decides whether a caller may publish a subject.
	 * @param LinkJourneyGuard|null        $journeys  Decides whether an `edit` link may open its journey; null refuses every `edit` link.
	 */
	public function __construct(
		private readonly AccessLinkMintGuardInterface $mintGuard,
		private readonly ?LinkJourneyGuard $journeys,
	) {
	}//end __construct()

	/**
	 * The mint request for the requested subject, when the caller may publish it.
	 *
	 * @param IRequest $request The current request
	 * @param IUser    $user    The caller
	 *
	 * @return LinkMintRequest|null The request, or null when the caller may not mint for the subject
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function requestFor(IRequest $request, IUser $user): ?LinkMintRequest {
		$subjectType = (string)$request->getParam('subjectType', '');
		$subjectId = (string)$request->getParam('subjectId', '');
		if ($this->mintGuard->mayMint(subjectType: $subjectType, subjectId: $subjectId) === false) {
			return null;
		}

		return new LinkMintRequest(
			minter: $user->getUID(),
			subjectType: $subjectType,
			subjectId: $subjectId,
			terms: self::requestedTerms(request: $request)
		);
	}//end requestFor()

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
	 * @spec openspec/changes/or-form-and-journey-registry/tasks.md#task-6-1
	 */
	public function journeyRefusal(LinkMintRequest $mintRequest): ?string {
		$journey = trim((string)$mintRequest->terms->journey);
		if ($journey === '' || self::editsAnObject(mintRequest: $mintRequest) === false) {
			return null;
		}

		if ($this->journeys === null) {
			return 'Links that change a record are not available.';
		}

		return $this->journeys->mintRefusal(objectUuid: trim($mintRequest->subjectId), journeyId: $journey);
	}//end journeyRefusal()

	/**
	 * The capabilities named on a mint request.
	 *
	 * @param IRequest $request The current request
	 *
	 * @return array<int, string> The requested capabilities.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public static function capabilitiesParam(IRequest $request): array {
		$value = $request->getParam('capabilities', []);

		if (is_string($value) === true) {
			$value = explode(',', $value);
		}

		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_string'));
	}//end capabilitiesParam()

	/**
	 * Whether the request mints an `edit` link over an object.
	 *
	 * @param LinkMintRequest $mintRequest What to mint
	 *
	 * @return bool
	 */
	private static function editsAnObject(LinkMintRequest $mintRequest): bool {
		$names = array_map(static fn (string $name): string => strtolower(trim($name)), $mintRequest->terms->capabilities);

		return in_array(AccessLink::CAP_EDIT, $names, true) === true && $mintRequest->subjectType === AccessLink::SUBJECT_OBJECT;
	}//end editsAnObject()

	/**
	 * The terms the caller asks the new link to carry.
	 *
	 * @param IRequest $request The current request
	 *
	 * @return AccessLinkTerms Capabilities, expiry, password and label
	 */
	private static function requestedTerms(IRequest $request): AccessLinkTerms {
		return new AccessLinkTerms(
			capabilities: self::capabilitiesParam(request: $request),
			expiresAt: TrimmedRequestParam::read(request: $request, name: 'expiresAt'),
			password: TrimmedRequestParam::read(request: $request, name: 'password'),
			label: TrimmedRequestParam::read(request: $request, name: 'label'),
			journey: TrimmedRequestParam::read(request: $request, name: 'journey')
		);
	}//end requestedTerms()
}//end class
