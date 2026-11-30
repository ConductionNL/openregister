<?php

/**
 * One read of an aggregation batch, seen by the aggregation actions as the request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCP\IRequest;

/**
 * The batch request with one read's parameters in place of its own.
 *
 * The aggregation actions read their input from the request (`getParam()`,
 * `getParams()`). A batch read answers through those same actions, so it
 * hands them this request: the parameters are the read's own, exactly as
 * PHP parses its query string into `$_GET`, with the register and schema
 * as the route would set them, and the method is GET. Everything else
 * (the session, the headers, the CSRF verdict) is the batch request's,
 * so a read runs as the same caller.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) IRequest has 27 methods; each one is one line here.
 *
 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
 */
final class AggregationReadRequest implements IRequest {
	/**
	 * The read's parameters: its query string parsed as `$_GET` is, plus the route's register and schema.
	 *
	 * @var array<string, mixed>
	 */
	private readonly array $params;

	/**
	 * Wrap the batch request for one read.
	 *
	 * @param IRequest $request  The batch request.
	 * @param string   $query    The read's query string, as its GET would send it.
	 * @param string   $register The register reference.
	 * @param string   $schema   The schema reference.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function __construct(
		private readonly IRequest $request,
		string $query,
		string $register,
		string $schema,
	) {
		$get = [];
		parse_str($query, $get);
		$this->params = array_merge($get, ['register' => $register, 'schema' => $schema]);
	}//end __construct()

	/**
	 * A header of the batch request.
	 *
	 * @param string $name The header name.
	 *
	 * @return string The header value.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getHeader(string $name): string {
		return $this->request->getHeader($name);
	}//end getHeader()

	/**
	 * One parameter of the read.
	 *
	 * @param string $key     The parameter name.
	 * @param mixed  $default The value when the read does not carry it.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getParam(string $key, $default = null) {
		if (array_key_exists($key, $this->params) === true) {
			return $this->params[$key];
		}

		return $default;
	}//end getParam()

	/**
	 * Every parameter of the read.
	 *
	 * @return array<string, mixed> The parameters.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getParams(): array {
		return $this->params;
	}//end getParams()

	/**
	 * A read is a GET.
	 *
	 * @return string Always GET.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getMethod(): string {
		return 'GET';
	}//end getMethod()

	/**
	 * A read carries no upload.
	 *
	 * @param string $key The upload name.
	 *
	 * @return null Always none.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getUploadedFile(string $key) {
		return null;
	}//end getUploadedFile()

	/**
	 * A server variable of the batch request.
	 *
	 * @param string $key The variable name.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getEnv(string $key) {
		return $this->request->getEnv($key);
	}//end getEnv()

	/**
	 * A cookie of the batch request.
	 *
	 * @param string $key The cookie name.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getCookie(string $key) {
		return $this->request->getCookie($key);
	}//end getCookie()

	/**
	 * The batch request's CSRF verdict.
	 *
	 * @return bool Whether it passes.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function passesCSRFCheck(): bool {
		return $this->request->passesCSRFCheck();
	}//end passesCSRFCheck()

	/**
	 * The batch request's strict cookie verdict.
	 *
	 * @return bool Whether it passes.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function passesStrictCookieCheck(): bool {
		return $this->request->passesStrictCookieCheck();
	}//end passesStrictCookieCheck()

	/**
	 * The batch request's lax cookie verdict.
	 *
	 * @return bool Whether it passes.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function passesLaxCookieCheck(): bool {
		return $this->request->passesLaxCookieCheck();
	}//end passesLaxCookieCheck()

	/**
	 * The batch request's id.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getId(): string {
		return $this->request->getId();
	}//end getId()

	/**
	 * The batch request's remote address.
	 *
	 * @return string The address.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getRemoteAddress(): string {
		return $this->request->getRemoteAddress();
	}//end getRemoteAddress()

	/**
	 * The batch request's server protocol.
	 *
	 * @return string The protocol.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getServerProtocol(): string {
		return $this->request->getServerProtocol();
	}//end getServerProtocol()

	/**
	 * The batch request's HTTP protocol.
	 *
	 * @return string The protocol.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getHttpProtocol(): string {
		return $this->request->getHttpProtocol();
	}//end getHttpProtocol()

	/**
	 * The batch request's URI.
	 *
	 * @return string The URI.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getRequestUri(): string {
		return $this->request->getRequestUri();
	}//end getRequestUri()

	/**
	 * The batch request's raw path info.
	 *
	 * @return string The path info.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getRawPathInfo(): string {
		return $this->request->getRawPathInfo();
	}//end getRawPathInfo()

	/**
	 * The batch request's path info.
	 *
	 * @return string|false The path info.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getPathInfo() {
		return $this->request->getPathInfo();
	}//end getPathInfo()

	/**
	 * The batch request's script name.
	 *
	 * @return string The script name.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getScriptName(): string {
		return $this->request->getScriptName();
	}//end getScriptName()

	/**
	 * Whether the batch request's user agent matches.
	 *
	 * @param array<string> $agent The agent patterns.
	 *
	 * @return bool Whether one matches.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function isUserAgent(array $agent): bool {
		return $this->request->isUserAgent($agent);
	}//end isUserAgent()

	/**
	 * The batch request's host, unchecked.
	 *
	 * @return string The host.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getInsecureServerHost(): string {
		return $this->request->getInsecureServerHost();
	}//end getInsecureServerHost()

	/**
	 * The batch request's host.
	 *
	 * @return string The host.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getServerHost(): string {
		return $this->request->getServerHost();
	}//end getServerHost()

	/**
	 * A read's parameters are already decoded.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function throwDecodingExceptionIfAny(): void {
	}//end throwDecodingExceptionIfAny()

	/**
	 * The batch request's format.
	 *
	 * @return string|null The format.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function getFormat(): ?string {
		return $this->request->getFormat();
	}//end getFormat()
}//end class
