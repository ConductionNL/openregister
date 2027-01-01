<?php

/**
 * OpenRegister note failures
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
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

namespace OCA\OpenRegister\Notifications\Controller\Support;

use Closure;
use Exception;
use OCA\OpenRegister\Exception\NoteWriteRefusedException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * How the notes endpoints answer a failure.
 *
 * Split out of NotesController (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteFailures {

	/**
	 * Answers a refused or failed note write: a refused write carries its own status, any other failure a 404 or 400.
	 *
	 * @return Closure(Exception): JSONResponse The answer.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function ofWrite(): Closure {
		return fn (Exception $e): JSONResponse => $this->writeFailure(e: $e);
	}//end ofWrite()

	/**
	 * Answers a failure with its message under the given status.
	 *
	 * @param int $status The status.
	 *
	 * @return Closure(Exception): JSONResponse The answer.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function with(int $status): Closure {
		return static fn (Exception $e): JSONResponse => new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $status);
	}//end with()

	/**
	 * 404 for a failure that says it is one, 400 for any other.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return int The status.
	 */
	private function statusFor(Exception $e): int {
		if ($e->getCode() === 404) {
			return 404;
		}

		return 400;
	}//end statusFor()

	/**
	 * How an update failure is answered.
	 *
	 * A refused write carries its own status: a locked note answers 423 and a
	 * note the caller may not rewrite answers 403, each legible as what it is
	 * rather than as a bad request. Any other failure is a 404 when it says so,
	 * else a 400.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return JSONResponse The answer.
	 */
	private function writeFailure(Exception $e): JSONResponse {
		if ($e instanceof NoteWriteRefusedException) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $e->getHttpStatus());
		}

		return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $this->statusFor(e: $e));
	}//end writeFailure()
}//end class
