<?php

/**
 * The request a metrics entry describes: its method, route, path and caller.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

use OCP\IRequest;
use OCP\IUserSession;

/**
 * Reads what the request metrics and the request log need from the current request and session.
 *
 * The request and the session travel together because every log entry names both: the
 * request's id, method, path and register/schema parameters, and the signed-in user.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-structured-logging
 */
final class RequestMetricsRequest {

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request The current request.
	 * @param IUserSession|null $session The session that names the user; null logs no user.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ?IUserSession $session = null,
	) {
	}//end __construct()

	/**
	 * The request's HTTP method.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-standard-application-metrics
	 */
	public function method(): string {
		return (string) $this->request->getMethod();
	}//end method()

	/**
	 * The route name the router matched, when it is a string.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-standard-application-metrics
	 */
	public function routeName(): ?string {
		$route = $this->request->getParam('_route');
		if (is_string($route) === false) {
			return null;
		}

		return $route;
	}//end routeName()

	/**
	 * The structured fields of the request, the same on its answer and on its error entry.
	 *
	 * `request_id` is Nextcloud's request id, which Nextcloud also writes as `reqId` on every
	 * other log entry of the request, so all entries of one request correlate. Only the route's
	 * `register` and `schema` parameters are taken from the request: never its body, query
	 * values or object data, so no personal data reaches the log.
	 *
	 * @return array{request_id: string, user: string|null, method: string, path: string, register: string|null, schema: string|null}
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-structured-logging
	 */
	public function context(): array {
		$path = (string) parse_url((string) $this->request->getRequestUri(), PHP_URL_PATH);

		return [
			'request_id' => (string) $this->request->getId(),
			'user' => $this->session?->getUser()?->getUID(),
			'method' => $this->method(),
			'path' => $path,
			'register' => self::scalarParam(value: $this->request->getParam('register')),
			'schema' => self::scalarParam(value: $this->request->getParam('schema')),
		];
	}//end context()

	/**
	 * A route parameter as a short string, or null when it is absent or not scalar.
	 *
	 * @param mixed $value The parameter value.
	 *
	 * @return string|null At most 64 characters.
	 */
	private static function scalarParam(mixed $value): ?string {
		if (is_scalar($value) === false || (string) $value === '') {
			return null;
		}

		return substr((string) $value, 0, 64);
	}//end scalarParam()
}//end class
