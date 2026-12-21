<?php

/**
 * The refusals an access link answers with, and the throttle count behind them.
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
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Builds the 400, 401, 403 and 404 answers of the access link endpoints.
 *
 * A rejected anchor or password is counted against the brute-force throttler
 * before its answer is sent: the uniform 404 hides WHICH failure occurred, the
 * count slows down the next guess.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
 */
final class AccessLinkRefusals {
	/**
	 * Hold the rejection counter and the request whose address it counts.
	 *
	 * @param ObjectShareLinkThrottle $rejections Counts rejected anchors and passwords.
	 * @param IRequest                $request    The current request.
	 */
	public function __construct(
		private readonly ObjectShareLinkThrottle $rejections,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Count a wrong or missing password and ask for it.
	 *
	 * @return JSONResponse 401 saying the link needs a password
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function passwordRefused(): JSONResponse {
		$this->rejections->countRejected(address: $this->request->getRemoteAddress());

		return new JSONResponse(
			['message' => 'This link is closed with a password.', 'passwordRequired' => true],
			Http::STATUS_UNAUTHORIZED
		);
	}//end passwordRefused()

	/**
	 * Refuse an act the link does not allow, naming what it does allow.
	 *
	 * @param AccessLink $link The admitted link
	 *
	 * @return JSONResponse 403 with the link's capabilities
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function capabilityRefused(AccessLink $link): JSONResponse {
		return new JSONResponse(
			[
				'message' => 'This link does not allow that.',
				'capabilities' => $link->declaredCapabilities(),
			],
			Http::STATUS_FORBIDDEN
		);
	}//end capabilityRefused()

	/**
	 * Count a rejected request against the throttler and answer the uniform 404.
	 *
	 * @return JSONResponse 404 response
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function rejected(): JSONResponse {
		$this->rejections->countRejected(address: $this->request->getRemoteAddress());

		return $this->notFound();
	}//end rejected()

	/**
	 * Answer a request the link cannot act on.
	 *
	 * @param string $message Why
	 *
	 * @return JSONResponse 400 response
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function badRequest(string $message): JSONResponse {
		return new JSONResponse(['message' => $message], Http::STATUS_BAD_REQUEST);
	}//end badRequest()

	/**
	 * The uniform refusal for anything that is not there.
	 *
	 * @return JSONResponse The 404.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function notFound(): JSONResponse {
		return new JSONResponse(['message' => 'Not Found'], Http::STATUS_NOT_FOUND);
	}//end notFound()
}//end class
