<?php

/**
 * The fixed answers of the access-link endpoints that carry no state.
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

/**
 * The refusals an access-link endpoint answers with.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class AccessLinkAnswers {

	/**
	 * The 404 every unknown, revoked or expired anchor answers with.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function notFound(): JSONResponse {
		return new JSONResponse(['message' => 'Not Found'], Http::STATUS_NOT_FOUND);
	}//end notFound()

	/**
	 * A 400 with a message.
	 *
	 * @param string $message What was wrong.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function badRequest(string $message): JSONResponse {
		return new JSONResponse(['message' => $message], Http::STATUS_BAD_REQUEST);
	}//end badRequest()

	/**
	 * The 403 for a live, open link whose declared set lacks the act.
	 *
	 * @param AccessLink $link The link.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/public-access-links/spec.md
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
}//end class
