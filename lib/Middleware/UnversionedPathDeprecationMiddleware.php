<?php

/**
 * Announces on every unversioned API path that it is deprecated in favour of
 * its `/api/v1/` alias.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use OCA\OpenRegister\Middleware\Support\ApiPathAliases;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;

/**
 * Adds the RFC 9745 `Deprecation` header, a `Link` to the successor path and
 * the RFC 8594 `Sunset` date to responses on a deprecated unversioned API
 * path. It only decorates: the path keeps answering exactly as before.
 *
 * Registered after ApiVersionMiddleware, so it runs before it in
 * afterController and a deprecated contract version's own headers win.
 * A response the controller already marked deprecated keeps its own
 * `Deprecation` and `Link`; it still gets the `Sunset`, because the
 * unversioned path itself retires, unless the controller set one.
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */
class UnversionedPathDeprecationMiddleware extends Middleware {

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The incoming request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Mark a response on a deprecated path.
	 *
	 * @param mixed    $controller The controller that ran.
	 * @param string   $methodName The method that ran.
	 * @param Response $response   The response.
	 *
	 * @return Response The same response, with the deprecation and sunset headers when the path is deprecated.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The Middleware contract fixes this signature.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	#[\Override]
	public function afterController($controller, $methodName, Response $response): Response {
		$successor = $this->successorOfRequestPath();
		if ($successor !== null) {
			$this->markDeprecated(response: $response, successor: $successor);
		}

		return $response;
	}//end afterController()

	/**
	 * The successor of the requested path, when that path is deprecated.
	 *
	 * @return string|null The successor path, or null for a current or empty path.
	 */
	private function successorOfRequestPath(): ?string {
		$path = $this->request->getPathInfo();
		if (is_string($path) === false || $path === '') {
			return null;
		}

		return ApiPathAliases::successorOf(path: $path);
	}//end successorOfRequestPath()

	/**
	 * Add the sunset header, and the deprecation and successor headers unless the controller set its own.
	 *
	 * @param Response $response  The response.
	 * @param string   $successor The successor path.
	 *
	 * @return void
	 */
	private function markDeprecated(Response $response, string $successor): void {
		if ($this->hasHeader(response: $response, name: 'sunset') === false) {
			$response->addHeader('Sunset', ApiPathAliases::SUNSET);
		}

		if ($this->isAlreadyDeprecated(response: $response) === true) {
			return;
		}

		$response->addHeader('Deprecation', ApiPathAliases::DEPRECATED_SINCE);
		$response->addHeader('Link', '<' . $this->scriptPrefix() . $successor . '>; rel="successor-version"');
	}//end markDeprecated()

	/**
	 * Whether the controller already marked the response deprecated, naming its own successor.
	 *
	 * @param Response $response The response.
	 *
	 * @return bool True when the response carries a `Deprecation` or `Link` header.
	 */
	private function isAlreadyDeprecated(Response $response): bool {
		return $this->hasHeader(response: $response, name: 'deprecation') === true
			|| $this->hasHeader(response: $response, name: 'link') === true;
	}//end isAlreadyDeprecated()

	/**
	 * Whether the response carries a header, compared without case.
	 *
	 * @param Response $response The response.
	 * @param string   $name     The header name, in lower case.
	 *
	 * @return bool True when the header is set.
	 */
	private function hasHeader(Response $response, string $name): bool {
		$names = array_map('strtolower', array_keys($response->getHeaders()));

		return in_array($name, $names, true) === true;
	}//end hasHeader()

	/**
	 * The front controller that precedes the path info in the request URI, such as `/index.php`.
	 *
	 * @return string The prefix, or '' when the URI carries none.
	 */
	private function scriptPrefix(): string {
		$uri      = (string)$this->request->getRequestUri();
		$pathInfo = (string)$this->request->getPathInfo();
		$at       = strpos($uri, $pathInfo);
		if ($pathInfo === '' || $at === false) {
			return '';
		}

		return substr($uri, 0, $at);
	}//end scriptPrefix()
}//end class
