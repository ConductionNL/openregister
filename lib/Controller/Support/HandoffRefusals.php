<?php

/**
 * OpenRegister handoff refusals
 *
 * The response for a refused handoff, shared by the single-object and the
 * aggregate handoff routes: a missing provider is a 409, never a 5xx; anything
 * else is a handoff the schema does not declare, a 404.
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
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Exception\HandoffException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Maps a handoff refusal to its typed response.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffRefusals {

	/**
	 * The 409 for a missing provider, the 404 for anything else.
	 *
	 * @param HandoffException $e The refusal.
	 *
	 * @return JSONResponse The typed response.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function response(HandoffException $e): JSONResponse {
		$code   = HandoffException::NOT_DECLARED;
		$status = Http::STATUS_NOT_FOUND;
		if ($e->getErrorCode() === HandoffException::PROVIDER_UNAVAILABLE) {
			$code   = HandoffException::PROVIDER_UNAVAILABLE;
			$status = Http::STATUS_CONFLICT;
		}

		return new JSONResponse(data: ['error' => $code, 'message' => $e->getMessage()], statusCode: $status);
	}//end response()
}//end class
