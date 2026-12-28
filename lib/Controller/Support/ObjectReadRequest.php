<?php

/**
 * One object list read inside a batch, as the request its GET would have been.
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
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IRequest;

/**
 * The request a batched list read hands to ObjectsController::index().
 *
 * Parameters, method, path and URI are the read's GET
 * (`GET <api>/objects/{register}/{schema}?{query}`), so the listing, its
 * paging links and its route placeholders are what that GET would answer.
 * Everything that names the caller (headers, cookies, remote address, the
 * request-token checks) is the batch request's own: a batched read runs as
 * the same caller, never as a different one.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 *
 * @SuppressWarnings(PHPMD.ExcessivePublicCount) IRequest's own surface.
 */
final class ObjectReadRequest implements IRequest {

	/**
	 * The read's parameters: its query string plus the route placeholders.
	 *
	 * @var array<string, mixed>
	 */
	private readonly array $params;

	/**
	 * The path of the read's GET, below index.php.
	 *
	 * @var string
	 */
	private readonly string $path;

	/**
	 * The URI of the read's GET, query string included.
	 *
	 * @var string
	 */
	private readonly string $uri;

	/**
	 * Build the read's request on top of the batch request.
	 *
	 * @param IRequest $request  The batch request (caller, headers, cookies).
	 * @param string   $query    The query string the read's GET would send, without `?`.
	 * @param string   $register The register the read names.
	 * @param string   $schema   The schema the read names.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function __construct(
		private readonly IRequest $request,
		string $query,
		string $register,
		string $schema,
	) {
		$this->params = self::readParams(
			query: $query,
			route: ['register' => $register, 'schema' => $schema, '_route' => 'openregister.objects.index']
		);

		$readPath   = 'objects/' . rawurlencode($register) . '/' . rawurlencode($schema);
		$this->path = self::siblingPath(path: (string)$request->getPathInfo(), readPath: $readPath);
		$uri        = self::siblingPath(path: (string)strtok($request->getRequestUri(), '?'), readPath: $readPath);
		$this->uri  = $uri . self::queryPart(query: $query);
	}//end __construct()

	/**
	 * The read's parameters: its query string's, then the route's.
	 *
	 * @param string               $query The query string the read's GET would send, without `?`.
	 * @param array<string,string> $route The register, schema and route name of the read.
	 *
	 * @return array<string,mixed> The parameters.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private static function readParams(string $query, array $route): array {
		$get = [];
		parse_str($query, $get);
		return array_merge($get, $route);
	}//end readParams()

	/**
	 * The `?query` suffix of the read's URI, empty without a query.
	 *
	 * @param string $query The read's query string.
	 *
	 * @return string The suffix.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private static function queryPart(string $query): string {
		if ($query === '') {
			return '';
		}

		return '?' . $query;
	}//end queryPart()

	/**
	 * The batch path with its trailing `objects/reads` replaced by the read's own path.
	 *
	 * `/apps/openregister/api/v1/objects/reads` becomes
	 * `/apps/openregister/api/v1/objects/{register}/{schema}`, so the read's
	 * paging links and API version are those of the address the batch was sent to.
	 *
	 * @param string $path     The batch request's path or URI path.
	 * @param string $readPath The read's path below the API base.
	 *
	 * @return string The read's path.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public static function siblingPath(string $path, string $readPath): string {
		$replaced = preg_replace('#objects/reads/?$#', $readPath, $path, 1, $count);
		if ($count === 1 && is_string($replaced) === true) {
			return $replaced;
		}

		return rtrim($path, '/') . '/' . $readPath;
	}//end siblingPath()

	/**
	 * A header of the batch request: the caller's headers are the read's.
	 *
	 * @param string $name The header name.
	 *
	 * @return string The header value.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getHeader(string $name): string {
		return $this->request->getHeader($name);
	}//end getHeader()

	/**
	 * One of the read's parameters.
	 *
	 * @param string $key     The parameter name.
	 * @param mixed  $default The value when the read does not carry it.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getParam(string $key, $default = null) {
		if (array_key_exists($key, $this->params) === true) {
			return $this->params[$key];
		}

		return $default;
	}//end getParam()

	/**
	 * The read's parameters.
	 *
	 * @return array<string, mixed> The parameters.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getParams(): array {
		return $this->params;
	}//end getParams()

	/**
	 * A batched read is a GET.
	 *
	 * @return string Always GET.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getMethod(): string {
		return 'GET';
	}//end getMethod()

	/**
	 * A GET carries no upload.
	 *
	 * @param string $key The upload field.
	 *
	 * @return null Always null.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is fixed by OCP IRequest::getUploadedFile(); a read carries no upload.
	 */
	#[\Override]
	public function getUploadedFile(string $key) {
		return null;
	}//end getUploadedFile()

	/**
	 * An environment value of the batch request.
	 *
	 * @param string $key The name.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getEnv(string $key) {
		return $this->request->getEnv($key);
	}//end getEnv()

	/**
	 * A cookie of the batch request.
	 *
	 * @param string $key The cookie name.
	 *
	 * @return null|string The value.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getCookie(string $key) {
		return $this->request->getCookie($key);
	}//end getCookie()

	/**
	 * The batch request's CSRF verdict.
	 *
	 * @return bool The verdict.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function passesCSRFCheck(): bool {
		return $this->request->passesCSRFCheck();
	}//end passesCSRFCheck()

	/**
	 * The batch request's strict cookie verdict.
	 *
	 * @return bool The verdict.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function passesStrictCookieCheck(): bool {
		return $this->request->passesStrictCookieCheck();
	}//end passesStrictCookieCheck()

	/**
	 * The batch request's lax cookie verdict.
	 *
	 * @return bool The verdict.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function passesLaxCookieCheck(): bool {
		return $this->request->passesLaxCookieCheck();
	}//end passesLaxCookieCheck()

	/**
	 * The batch request's id.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getId(): string {
		return $this->request->getId();
	}//end getId()

	/**
	 * The caller's address.
	 *
	 * @return string The address.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getRemoteAddress(): string {
		return $this->request->getRemoteAddress();
	}//end getRemoteAddress()

	/**
	 * The batch request's server protocol.
	 *
	 * @return string The protocol.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getServerProtocol(): string {
		return $this->request->getServerProtocol();
	}//end getServerProtocol()

	/**
	 * The batch request's HTTP protocol.
	 *
	 * @return string The protocol.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getHttpProtocol(): string {
		return $this->request->getHttpProtocol();
	}//end getHttpProtocol()

	/**
	 * The URI of the read's GET.
	 *
	 * @return string The URI.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getRequestUri(): string {
		return $this->uri;
	}//end getRequestUri()

	/**
	 * The raw path of the read's GET.
	 *
	 * @return string The path.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getRawPathInfo(): string {
		return $this->path;
	}//end getRawPathInfo()

	/**
	 * The path of the read's GET.
	 *
	 * @return string The path.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getPathInfo() {
		return $this->path;
	}//end getPathInfo()

	/**
	 * The batch request's script name.
	 *
	 * @return string The script name.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getScriptName(): string {
		return $this->request->getScriptName();
	}//end getScriptName()

	/**
	 * The batch request's user-agent check.
	 *
	 * @param array $agent The agent patterns.
	 *
	 * @return bool Whether one matches.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function isUserAgent(array $agent): bool {
		return $this->request->isUserAgent($agent);
	}//end isUserAgent()

	/**
	 * The batch request's host, unchecked.
	 *
	 * @return string The host.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getInsecureServerHost(): string {
		return $this->request->getInsecureServerHost();
	}//end getInsecureServerHost()

	/**
	 * The batch request's host.
	 *
	 * @return string The host.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getServerHost(): string {
		return $this->request->getServerHost();
	}//end getServerHost()

	/**
	 * A read built from a parsed query string has nothing left to decode.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function throwDecodingExceptionIfAny(): void {
	}//end throwDecodingExceptionIfAny()

	/**
	 * The batch request's format.
	 *
	 * @return string|null The format.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function getFormat(): ?string {
		return $this->request->getFormat();
	}//end getFormat()
}//end class
