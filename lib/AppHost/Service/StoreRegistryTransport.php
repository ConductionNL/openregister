<?php

/**
 * Transport of the AppHost store plane: where a store's registry lives and how
 * one request reaches it.
 *
 * Holds the registry settings an app stores (url, register, token) and the
 * transport rules every outbound request travels under: the SSRF guard first,
 * redirects never followed, fixed timeouts, and the token only as a Bearer
 * header. GenericStoreService decides what to ask and what an answer means;
 * this class only builds the URL and makes the call, so the guard chain
 * exists once for discovery and publish alike.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Security\SafeFetchUrl;
use OCP\Http\Client\IResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds a store's registry URL and sends one request to it under the plane's
 * transport rules.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
final class StoreRegistryTransport {

	/**
	 * The registry URL that names this instance's own register: the store is
	 * read in-process through the object service, with no HTTP request.
	 */
	public const LOCAL_REGISTRY = 'local';

	/**
	 * Connect + request timeout (seconds) for every remote fetch.
	 */
	private const TIMEOUT = 10;

	/**
	 * Constructor.
	 *
	 * @param StoreRegistryAccess $registry The HTTP client factory and the registry url / token / register config.
	 * @param LoggerInterface     $logger   Logger for refused URLs and failed requests.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly StoreRegistryAccess $registry,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the registry is this instance's own register.
	 *
	 * @param StoreDescriptor $descriptor The calling app's store parameters.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function isLocal(StoreDescriptor $descriptor): bool {
		return trim($this->registryUrl(descriptor: $descriptor)) === self::LOCAL_REGISTRY;
	}//end isLocal()

	/**
	 * The register and schema a `local` registry reads and writes.
	 *
	 * @param StoreDescriptor $descriptor The calling app's store parameters.
	 *
	 * @return RegisterSchemaRef The register slug and the descriptor's schema.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-a-store-can-name-this-instance-as-its-registry
	 */
	public function localStore(StoreDescriptor $descriptor): RegisterSchemaRef {
		return new RegisterSchemaRef(register: $this->registerSlug(descriptor: $descriptor), schema: $descriptor->schema);
	}//end localStore()

	/**
	 * The register segment: the configured one, else the descriptor's default.
	 *
	 * @param StoreDescriptor $descriptor The calling app's store parameters.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-a-store-descriptor-must-carry-every-per-app-parameter
	 */
	public function registerSlug(StoreDescriptor $descriptor): string {
		$register = trim(
			$this->registry->appConfig->getValueString($descriptor->appId, 'registry_register', $descriptor->defaultRegister)
		);

		if ($register === '') {
			return $descriptor->defaultRegister;
		}

		return $register;
	}//end registerSlug()

	/**
	 * Send one request to the remote store's objects API under the plane's
	 * transport rules: SSRF guard first, no redirects, fixed timeouts, and the
	 * token only as a Bearer header. Shared by discovery and publish so the
	 * guard chain exists once.
	 *
	 * The caller's options cannot loosen the rules: the timeouts and the
	 * redirect refusal are applied after them, and so is the Authorization
	 * header.
	 *
	 * @param StoreDescriptor $descriptor The calling app's store parameters.
	 * @param RegistryCall    $call       The method and the request options (query, body, headers).
	 *
	 * @return IResponse|null The answer, or null when the URL was refused or the request failed.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-a-publish-must-travel-under-the-planes-transport-rules
	 */
	public function send(StoreDescriptor $descriptor, RegistryCall $call): ?IResponse {
		$url = $this->safeUrl(descriptor: $descriptor);
		if ($url === null) {
			return null;
		}

		$options = $this->transportOptions(descriptor: $descriptor, options: $call->options);

		try {
			return $this->dispatch(url: $url, call: new RegistryCall(method: $call->method, options: $options));
		} catch (Throwable $e) {
			$this->logger->warning(
				'AppHost store (' . $descriptor->appId . '): registry ' . $call->method . ' failed: ' . $e->getMessage()
			);
			return null;
		}
	}//end send()

	/**
	 * Make the HTTP request of a registry call.
	 *
	 * @param string       $url  The checked registry URL.
	 * @param RegistryCall $call The method and the transport options.
	 *
	 * @return IResponse
	 *
	 * @throws Throwable When the request cannot be made.
	 */
	private function dispatch(string $url, RegistryCall $call): IResponse {
		$client = $this->registry->clientService->newClient();
		if ($call->method === 'POST') {
			return $client->post($url, $call->options);
		}

		return $client->get($url, $call->options);
	}//end dispatch()

	/**
	 * The registry URL once the SSRF guard has passed it, or null.
	 *
	 * @param StoreDescriptor $descriptor The calling app's store parameters.
	 *
	 * @return string|null The URL, or null when it is unsafe or invalid.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SafeFetchUrl::assert is
	 * static upstream, and calling it directly is the point of moving this client
	 * into OpenRegister — the previous app-local copy reached it through a dynamic
	 * class-string with a weaker fallback (ADR-080 Context).
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-a-publish-must-travel-under-the-planes-transport-rules
	 */
	private function safeUrl(StoreDescriptor $descriptor): ?string {
		try {
			$url = $this->buildUrl(descriptor: $descriptor);
			SafeFetchUrl::assert(url: $url);
		} catch (Throwable $e) {
			$this->logger->warning(
				'AppHost store (' . $descriptor->appId . '): rejected unsafe/invalid registry URL: ' . $e->getMessage()
			);
			return null;
		}

		return $url;
	}//end safeUrl()

	/**
	 * The caller's options under the plane's transport rules: the token only
	 * as a Bearer header, fixed timeouts, no redirects. Applied after the
	 * caller's options, so they cannot loosen them.
	 *
	 * @param StoreDescriptor      $descriptor The calling app's store parameters.
	 * @param array<string, mixed> $options    The caller's request options.
	 *
	 * @return array<string, mixed> The options to send.
	 */
	private function transportOptions(StoreDescriptor $descriptor, array $options): array {
		$headers = (array)($options['headers'] ?? []);
		$token = trim($this->registry->appConfig->getValueString($descriptor->appId, 'registry_token', ''));
		if ($token !== '') {
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$options['headers'] = $headers;
		$options['timeout'] = self::TIMEOUT;
		$options['connect_timeout'] = self::TIMEOUT;
		$options['allow_redirects'] = false;

		return $options;
	}//end transportOptions()

	/**
	 * Build the remote objects-API URL for this store's schema.
	 *
	 * @param StoreDescriptor $descriptor The calling app's store parameters.
	 *
	 * @return string
	 */
	private function buildUrl(StoreDescriptor $descriptor): string {
		$base = rtrim(trim($this->registryUrl(descriptor: $descriptor)), '/');
		$register = $this->registerSlug(descriptor: $descriptor);

		return $base
			. '/index.php/apps/openregister/api/objects/'
			. rawurlencode($register) . '/'
			. rawurlencode($descriptor->schema);

	}//end buildUrl()

	/**
	 * The configured registry base URL for this store.
	 *
	 * @param StoreDescriptor $descriptor The calling app's store parameters.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-a-store-descriptor-must-carry-every-per-app-parameter
	 */
	public function registryUrl(StoreDescriptor $descriptor): string {
		return $this->registry->appConfig->getValueString($descriptor->appId, 'registry_url', '');
	}//end registryUrl()

	/**
	 * GET the registry and decode its answer.
	 *
	 * @param StoreDescriptor      $descriptor The calling app's store descriptor.
	 * @param array<string, mixed> $params     The query.
	 *
	 * @return array{outcome: string, results: array}
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-upstream-failures-must-map-to-generic-outcomes-distinguishing-unreachable-from-invalid
	 */
	public function fetchRemote(StoreDescriptor $descriptor, array $params): array {
		$response = $this->send(descriptor: $descriptor, call: new RegistryCall(method: 'GET', options: ['query' => $params]));
		if ($response === null) {
			return ['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'results' => []];
		}

		$status = $response->getStatusCode();
		if ($status < 200 || $status >= 300) {
			$this->logger->warning(
				'AppHost store (' . $descriptor->appId . '): registry returned HTTP ' . $status
			);
			return ['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'results' => []];
		}

		return $this->decodeBody(descriptor: $descriptor, body: (string)$response->getBody());
	}//end fetchRemote()

	/**
	 * Decode a registry response body into a result list.
	 *
	 * Split out of fetch() so neither method carries the whole guard chain:
	 * an unparseable body is a DIFFERENT outcome from an unreachable registry,
	 * and collapsing the two would make a misconfigured store look offline.
	 *
	 * @param StoreDescriptor $descriptor The calling app's store parameters.
	 * @param string $body The raw response body.
	 *
	 * @return array{outcome: string, results: array<int, mixed>}
	 */
	private function decodeBody(StoreDescriptor $descriptor, string $body): array {
		$decoded = json_decode($body, true);
		if (json_last_error() !== JSON_ERROR_NONE || is_array($decoded) === false) {
			$this->logger->warning(
				'AppHost store (' . $descriptor->appId . '): registry returned an unparseable body'
			);
			return ['outcome' => GenericStoreService::OUTCOME_INVALID, 'results' => []];
		}

		return ['outcome' => GenericStoreService::OUTCOME_OK, 'results' => self::resultsOf(decoded: $decoded)];
	}//end decodeBody()

	/**
	 * The result list of a decoded body: its `results` member, else the body read as a bare list.
	 *
	 * @param array<mixed> $decoded The decoded body.
	 *
	 * @return array<int, mixed> The results.
	 */
	private static function resultsOf(array $decoded): array {
		$results = ($decoded['results'] ?? null);
		if (is_array($results) === true) {
			return $results;
		}

		return self::bareListResults(decoded: $decoded);
	}//end resultsOf()

	/**
	 * The results of a body that is a bare list; none for any other shape.
	 *
	 * Some OpenRegister responses are a bare list; accept that too. A non-list
	 * decode is treated as no results rather than passed through: callers
	 * iterate this, and handing them an associative array would iterate its
	 * VALUES as if they were records.
	 *
	 * @param array $decoded The decoded body, without a `results` list.
	 *
	 * @return array
	 */
	private static function bareListResults(array $decoded): array {
		$results = [];
		if (array_is_list($decoded) === true) {
			$results = $decoded;
		}

		return $results;
	}//end bareListResults()
}//end class
