<?php
/**
 * Untranslatable Calculation Middleware
 *
 * Maps an {@see UntranslatableCalculationException} thrown anywhere in a
 * request (a filter or sort on a calculation that is not stored and that the
 * query cannot express) onto an HTTP 400 that names the calculation, instead
 * of a 500 or a silently empty list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use Exception;
use OCA\OpenRegister\Service\Calculation\Query\UntranslatableCalculationException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;

/**
 * Middleware translating a refused filter or sort on a virtual calculation into a 400 response.
 *
 * @package OCA\OpenRegister\Middleware
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class UntranslatableCalculationMiddleware extends Middleware {
	/**
	 * Map UntranslatableCalculationException onto a 400 Bad Request naming the calculation.
	 *
	 * @param Controller $controller The controller that was executing.
	 * @param string     $methodName The controller method that was executing.
	 * @param Exception  $exception  The exception that was thrown.
	 *
	 * @return Response The 400 response: `{error, calculation, message}`.
	 *
	 * @throws Exception Rethrows every exception that is not an UntranslatableCalculationException.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is fixed by OCP Middleware::afterException().
	 */
	#[\Override]
	public function afterException(Controller $controller, string $methodName, Exception $exception): Response {
		if ($exception instanceof UntranslatableCalculationException === false) {
			throw $exception;
		}

		return new JSONResponse(
			data: [
				'error' => 'untranslatable_calculation',
				'calculation' => $exception->calculation,
				'message' => $exception->getMessage(),
			],
			statusCode: 400
		);
	}//end afterException()
}//end class
