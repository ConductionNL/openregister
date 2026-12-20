<?php

/**
 * The answer to a failed correction.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Exception\CorrectionRefusedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * A refused correction answers 400, a missing right 403, a missing record 404,
 * and anything else an opaque 500.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
class CorrectionFailureAnswer {

	/**
	 * The refusal under its status.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function respond(Throwable $error): JSONResponse {
		if ($error instanceof CorrectionRefusedException) {
			return new JSONResponse(data: ['error' => $error->getMessage()], statusCode: 400);
		}

		if ($error instanceof NotAuthorizedException) {
			return new JSONResponse(data: ['error' => $error->getMessage()], statusCode: 403);
		}

		if ($error instanceof DoesNotExistException) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		// SEC-CTRL-7: never leak internal exception detail on a 500.
		return new JSONResponse(data: ['error' => 'Internal server error'], statusCode: 500);
	}//end respond()
}//end class
