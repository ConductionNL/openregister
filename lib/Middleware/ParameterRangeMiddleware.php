<?php

/**
 * ParameterRangeMiddleware
 *
 * Nextcloud's dispatcher range-checks every int controller parameter named
 * `limit` (1 to 500, and any `int<min, max>` docblock range) before the
 * controller runs, and throws ParameterOutOfRangeException. Unhandled, that
 * is a bare HTML 500 page for `?limit=0`, `?limit=1000` or `?limit=abc`.
 * This middleware answers it as the client error it is: 400 with the
 * parameter, the value it became and the allowed range.
 *
 * @category  Middleware
 * @package   OCA\OpenRegister\Middleware
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\ParameterOutOfRangeException;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use Throwable;

/**
 * Turns the dispatcher's out-of-range parameter into a 400 JSON answer.
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */
class ParameterRangeMiddleware extends Middleware {

	/**
	 * Answer an out-of-range parameter with 400; let every other exception through.
	 *
	 * @param mixed     $controller The controller.
	 * @param string    $methodName The method.
	 * @param Throwable $exception  What was thrown (Throwable: newer OCP declares it, and it accepts NC34's Exception).
	 *
	 * @return Response The 400 answer.
	 *
	 * @throws Throwable Anything that is not an out-of-range parameter.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Fixed by the Middleware contract.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	#[\Override]
	public function afterException($controller, $methodName, Throwable $exception): Response {
		if ($exception instanceof ParameterOutOfRangeException === false) {
			throw $exception;
		}

		return new JSONResponse(data: self::bodyOf(exception: $exception), statusCode: Http::STATUS_BAD_REQUEST);
	}//end afterException()

	/**
	 * The 400 body naming the parameter, its value and its range.
	 *
	 * @param ParameterOutOfRangeException $exception The refusal.
	 *
	 * @return array<string, mixed> The body.
	 */
	private static function bodyOf(ParameterOutOfRangeException $exception): array {
		return [
			'error'     => 'parameter_out_of_range',
			'parameter' => $exception->getParameterName(),
			'value'     => $exception->getActualValue(),
			'min'       => $exception->getMinValue(),
			'max'       => $exception->getMaxValue(),
		];
	}//end bodyOf()
}//end class
