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
 * 422 for a grant that is not an object or cannot be issued, else the stored
 * and described record. The 403 beyond the issuer's own rights is
 * PersonalTokenGrantCeilingCheck, which the controller runs in between.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
final class PersonalTokenGrantWriter {

	/**
	 * The moment of issue, the same for the checks and the write.
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $now = null;

	/**
	 * Describes the stored record.
	 *
	 * @var PersonalTokenGrantView
	 */
	private readonly PersonalTokenGrantView $view;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  The request carrying the grant and label.
	 * @param PersonalTokenGrantsServices $services Store and issuing.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly PersonalTokenGrantsServices $services,
	) {
		$this->view = new PersonalTokenGrantView();
	}//end __construct()

	/**
	 * Refuse a grant that is not an object or cannot be issued (422).
	 *
	 * @return JSONResponse|null The refusal, or null when the grant may be stored.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function refusal(): ?JSONResponse {
		$grant = $this->sentGrant();
		if ($grant === null) {
			return new JSONResponse(data: ['error' => 'a grant must be an object'], statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$refusal = $this->services->issuing->validator->refusalFor(
			issue: new TokenGrantIssue(grant: $grant, issuerVerbs: $this->services->issuing->catalogue->verbs(), now: $this->now())
		);
		if ($refusal !== null) {
			return new JSONResponse(data: ['error' => $refusal], statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return null;
	}//end refusal()

	/**
	 * The grant as sent, or null when it is not an object.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function sentGrant(): ?array {
		$grant = $this->request->getParam(TokenGrant::KEY);
		if (is_array($grant) === false) {
			return null;
		}

		return $grant;
	}//end sentGrant()

	/**
	 * Store the checked grant on the token, recording a changed end date as a renewal.
	 *
	 * @param string $uid     The signed-in, interactive caller.
	 * @param string $tokenId The token id.
	 *
	 * @return JSONResponse The described record.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function write(string $uid, string $tokenId): JSONResponse {
		$record = $this->services->store->write(
			token: new PersonalTokenRef(uid: $uid, tokenId: $tokenId),
			issue: new TokenGrantWrite(
				grant: (array) $this->sentGrant(),
				actor: $uid,
				now: $this->now(),
				label: $this->view->labelOf(label: $this->request->getParam('label'))
			)
		);

		return new JSONResponse(data: $this->view->describe(tokenId: $tokenId, record: $record));
	}//end write()

	/**
	 * The moment of issue, fixed on first use.
	 *
	 * @return DateTimeImmutable
	 */
	private function now(): DateTimeImmutable {
		$this->now ??= new DateTimeImmutable();

		return $this->now;
	}//end now()
}//end class
