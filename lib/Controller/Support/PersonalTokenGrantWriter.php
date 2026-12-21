<?php

/**
 * OpenRegister PersonalTokenGrantWriter
 *
 * Checks a grant sent for one of the caller's tokens and stores it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Rbac\PersonalTokenRef;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\TokenGrantWrite;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * PUT /api/tokens/{tokenId}/grant after the sign-in and interactive checks:
 * 422 for a grant that is not an object or cannot be issued, 403 for one beyond
 * the issuer's own rights, else the stored and described record.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
final class PersonalTokenGrantWriter {

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request     The request carrying the grant and label.
	 * @param PersonalTokenGrantsServices $services    Store and issuing.
	 * @param PersonalTokenGrantView      $view        Describes the stored record.
	 * @param PersonalTokenGrantCeilingCheck $ceiling Refuses a grant beyond the issuer's own rights (REQ-RAH-002).
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly PersonalTokenGrantsServices $services,
		private readonly PersonalTokenGrantView $view,
		private readonly PersonalTokenGrantCeilingCheck $ceiling,
	) {
	}//end __construct()

	/**
	 * Store the grant sent for the token, or refuse it.
	 *
	 * @param string $uid     The signed-in, interactive caller.
	 * @param string $tokenId The token id.
	 *
	 * @return JSONResponse The described record; 403 or 422 when refused.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function respond(string $uid, string $tokenId): JSONResponse {
		$now     = new DateTimeImmutable();
		$grant   = $this->request->getParam(TokenGrant::KEY);
		$refusal = $this->grantRefusal(grant: $grant, now: $now);
		if ($refusal !== null) {
			return $refusal;
		}

		$record = $this->services->store->write(
			token: new PersonalTokenRef(uid: $uid, tokenId: $tokenId),
			issue: new TokenGrantWrite(grant: $grant, actor: $uid, now: $now, label: $this->view->labelOf(label: $this->request->getParam('label')))
		);

		return new JSONResponse(data: $this->view->describe(tokenId: $tokenId, record: $record));
	}//end respond()

	/**
	 * Refuse a grant that is not an object or cannot be issued (422), or that exceeds the issuer's own rights (403).
	 *
	 * @param mixed             $grant The grant as sent.
	 * @param DateTimeImmutable $now   The moment of issue.
	 *
	 * @return JSONResponse|null The refusal, or null when the grant may be stored.
	 */
	private function grantRefusal(mixed $grant, DateTimeImmutable $now): ?JSONResponse {
		if (is_array($grant) === false) {
			return new JSONResponse(data: ['error' => 'a grant must be an object'], statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$refusal = $this->services->issuing->validator->refusalFor(
			issue: new TokenGrantIssue(grant: $grant, issuerVerbs: $this->services->issuing->catalogue->verbs(), now: $now)
		);
		if ($refusal !== null) {
			return new JSONResponse(data: ['error' => $refusal], statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return $this->ceiling->refusal(grant: $grant);
	}//end grantRefusal()
}//end class
