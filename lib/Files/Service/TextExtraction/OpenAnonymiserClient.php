<?php

/**
 * OpenAnonymiserClient: reaches the OpenAnonymiser service for entity detection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use Exception;
use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCA\OpenRegister\Service\Anonymisation\AnonymiserCall;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use Psr\Log\LoggerInterface;

/**
 * Sends analyze requests to OpenAnonymiser over the configured transport (the ExApp or an external endpoint).
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
class OpenAnonymiserClient {

	/**
	 * Constructor.
	 *
	 * @param EntityRecognitionBackends $backends Settings and the OpenAnonymiser ExApp.
	 * @param LoggerInterface           $logger   Logger.
	 * @param AnalyzeServiceClient      $client   The HTTP client for the external endpoint.
	 * @param AnalyzeEntityMapping      $mapping  Entity type and result translation.
	 */
	public function __construct(
		private readonly EntityRecognitionBackends $backends,
		private readonly LoggerInterface $logger,
		private readonly AnalyzeServiceClient $client,
		private readonly AnalyzeEntityMapping $mapping,
	) {
	}//end __construct()

	/**
	 * Ask OpenAnonymiser for entities; null when it cannot be reached, so the caller falls back to regex.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array|null Detected entities, or null when OpenAnonymiser is unreachable.
	 *
	 * @throws AnalyzeRequestRejectedException When OpenAnonymiser refuses the request.
	 * @throws Exception                       When settings or the request fail.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function analyze(EntityDetectionQuery $query): ?array {
		// Get OpenAnonymiser settings.
		$fileSettings = $this->backends->settingsService->getFileSettingsOnly();
		$request = $this->mapping->openAnonymiserRequest(query: $query);

		// Build request body (shared by both transports), in anonymiq's
		// own entity names: it rejects Presidio's (or#4115).
		$requestBody = $this->mapping->requestBody(request: $request);

		// A filter anonymiq knows none of asks it for nothing. Sending no
		// `entities` list would ask it for EVERY type instead.
		if ($query->hasEntityFilter() === true && isset($requestBody['entities']) === false) {
			return [];
		}

		$transport    = $this->openAnonymiserTransport(fileSettings: $fileSettings);
		$responseData = $this->sendOpenAnonymiserRequest(
			call: self::openAnonymiserCall(requestBody: $requestBody, transport: $transport, query: $query),
			transport: $transport
		);

		return $this->openAnonymiserEntities(responseData: $responseData, request: $request);
	}//end analyze()

	/**
	 * The entity types the configured OpenAnonymiser can report, in our names.
	 *
	 * Asks anonymiq's read-only `GET /api/v1/entity-types` over the same transport
	 * as an analyze call (the ExApp, else the configured external endpoint with its
	 * credentials). No document text is sent, so no disclosure is recorded. Each
	 * name is mapped the way detections are (PHONE_NUMBER to PHONE, DATE_TIME to
	 * DATE), so an app can key its own configuration on the types it will see.
	 *
	 * @return list<string>|null The types, or null when OpenAnonymiser cannot be reached or answers no list.
	 *
	 * @throws Exception When the stored credentials cannot be read.
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	public function listEntityTypes(): ?array {
		$transport = $this->openAnonymiserTransport(
			fileSettings: $this->backends->settingsService->getFileSettingsOnly()
		);

		$types = ($this->fetchOpenAnonymiserEntityTypes(transport: $transport)['entity_types'] ?? null);
		if (is_array($types) === false) {
			return null;
		}

		return $this->ourEntityTypes(types: $types);
	}//end listEntityTypes()

	/**
	 * OpenAnonymiser's entity type names in ours, once each; anything but a non-empty name is skipped.
	 *
	 * @param array $types The names OpenAnonymiser reported.
	 *
	 * @return list<string> The types in our names.
	 */
	private function ourEntityTypes(array $types): array {
		$ours = [];
		foreach ($types as $type) {
			if (is_string($type) === true && $type !== '') {
				$ours[] = $this->mapping->typeFromBackend(presidioType: $type);
			}
		}

		return array_values(array_unique($ours));
	}//end ourEntityTypes()

	/**
	 * The entity-types document of OpenAnonymiser: from the ExApp, else from the external endpoint.
	 *
	 * @param OpenAnonymiserTransport $transport Where and how OpenAnonymiser is reached.
	 *
	 * @return array|null The decoded answer, or null when neither answers.
	 *
	 * @throws Exception When the ExApp call fails other than by refusing the route.
	 */
	private function fetchOpenAnonymiserEntityTypes(OpenAnonymiserTransport $transport): ?array {
		$data = null;
		if ($transport->useExternal === false) {
			$data = $this->exAppEntityTypes();
		}

		if ($data === null && $transport->endpoint !== '') {
			$data = $this->client->getJson(
				url: $transport->endpoint.'/api/v1/entity-types',
				extraHeaders: $transport->authHeaders
			);
		}

		return $data;
	}//end fetchOpenAnonymiserEntityTypes()

	/**
	 * The entity-types document from the OpenAnonymiser ExApp.
	 *
	 * @return array|null The decoded answer, or null when the ExApp gives none.
	 *
	 * @throws Exception When the ExApp call fails other than by refusing the route.
	 */
	private function exAppEntityTypes(): ?array {
		try {
			return $this->backends->anonymiser->requestOpenAnonymiser(
				call: new AnonymiserCall(route: '/api/v1/entity-types', params: [], method: 'GET')
			);
		} catch (AnalyzeRequestRejectedException $e) {
			// An ExApp without the route (an older anonymiq) refuses it: no list.
			return null;
		}
	}//end exAppEntityTypes()

	/**
	 * The configured OpenAnonymiser transport: endpoint, internal or external, and credentials.
	 *
	 * @param array $fileSettings The stored file settings.
	 *
	 * @return OpenAnonymiserTransport
	 *
	 * @throws Exception When the password cannot be read.
	 */
	private function openAnonymiserTransport(array $fileSettings): OpenAnonymiserTransport {
		return new OpenAnonymiserTransport(
			// Strip a trailing slash: a configured endpoint like
			// "https://host/" would otherwise build "https://host//api/v1/analyze"
			// (double slash), which some servers 404 — sending the run silently
			// to the regex fallback.
			endpoint: $this->endpointSetting(fileSettings: $fileSettings, key: 'openAnonymiserApiEndpoint'),
			// Source: 'internal' (AppAPI ExApp, default) or 'external' (operator-entered URL).
			useExternal: (($fileSettings['openAnonymiserSource'] ?? 'internal') === 'external'),
			authHeaders: $this->openAnonymiserAuthHeaders(fileSettings: $fileSettings)
		);
	}//end openAnonymiserTransport()

	/**
	 * Convert OpenAnonymiser's answer; null when it could not be reached.
	 *
	 * @param array|null     $responseData The response data, or null when OpenAnonymiser could not be reached.
	 * @param AnalyzeRequest $request      The analyze request.
	 *
	 * @return array|null Detected entities, or null when OpenAnonymiser could not be reached.
	 */
	private function openAnonymiserEntities(?array $responseData, AnalyzeRequest $request): ?array {
		if ($responseData === null) {
			$this->logger->warning(
				message: '[EntityRecognitionHandler] OpenAnonymiser unreachable, falling back to regex',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}

		// OpenAnonymiser wraps results in {"pii_entities": [...]}.
		// If the response is a flat array of entities, use it directly.
		$anonymiserResults = $responseData['pii_entities'] ?? $responseData;

		$this->logger->debug(
			message: '[EntityRecognitionHandler] OpenAnonymiser found ' . count($anonymiserResults) . ' entities',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		// Convert results to our format.
		// OpenAnonymiser may return null score for NLP-detected entities (e.g. PERSON).
		// Treat null as high confidence (0.85) since these are spaCy NER detections.
		return $this->mapping->entities(apiResults: $anonymiserResults, request: $request);
	}//end openAnonymiserEntities()

	/**
	 * Send an analyze request to OpenAnonymiser over the configured transport.
	 *
	 * Internal calls the ExApp through AppAPI and falls back to a configured
	 * external endpoint when the ExApp is unreachable; external posts to the
	 * operator-entered URL. A 4xx is thrown by either transport (or#4115).
	 *
	 * @param AnalyzeCall             $call      The external call: request body, endpoint, auth headers and source.
	 * @param OpenAnonymiserTransport $transport Endpoint, transport choice and credentials.
	 *
	 * @return array|null The response data, or null when OpenAnonymiser could not be reached.
	 *
	 * @throws AnalyzeRequestRejectedException When OpenAnonymiser refuses the request.
	 */
	private function sendOpenAnonymiserRequest(AnalyzeCall $call, OpenAnonymiserTransport $transport): ?array {
		$responseData = $this->analyzeViaExApp(requestBody: $call->requestBody, transport: $transport);
		if ($responseData !== null) {
			return $responseData;
		}

		if ($transport->endpoint === '') {
			$this->warnExternalEndpointMissing(transport: $transport);
			return null;
		}

		return $this->client->post(call: $call);
	}//end sendOpenAnonymiserRequest()

	/**
	 * The call that posts an analyze request to the external OpenAnonymiser endpoint.
	 *
	 * @param array                   $requestBody The analyze request body.
	 * @param OpenAnonymiserTransport $transport   The endpoint and its auth headers.
	 * @param EntityDetectionQuery    $query       The query; its source is the document the text is from, when known.
	 *
	 * @return AnalyzeCall The call.
	 */
	private static function openAnonymiserCall(array $requestBody, OpenAnonymiserTransport $transport, EntityDetectionQuery $query): AnalyzeCall {
		return new AnalyzeCall(
			url: $transport->endpoint.'/api/v1/analyze',
			requestBody: $requestBody,
			serviceName: 'OpenAnonymiser',
			extraHeaders: $transport->authHeaders,
			source: $query->source
		);
	}//end openAnonymiserCall()

	/**
	 * The analyze answer from the OpenAnonymiser ExApp, when the internal transport is chosen.
	 *
	 * @param array                   $requestBody The analyze request body.
	 * @param OpenAnonymiserTransport $transport   The configured transport.
	 *
	 * @return array|null The response data, or null when external is chosen or the ExApp is unreachable.
	 *
	 * @throws AnalyzeRequestRejectedException When OpenAnonymiser refuses the request.
	 */
	private function analyzeViaExApp(array $requestBody, OpenAnonymiserTransport $transport): ?array {
		if ($transport->useExternal === true) {
			return null;
		}

		return $this->backends->anonymiser->requestOpenAnonymiser(
			call: new AnonymiserCall(route: '/api/v1/analyze', params: $requestBody, method: 'POST')
		);
	}//end analyzeViaExApp()

	/**
	 * Warn when the operator chose the external endpoint but configured none.
	 *
	 * @param OpenAnonymiserTransport $transport The configured transport.
	 *
	 * @return void
	 */
	private function warnExternalEndpointMissing(OpenAnonymiserTransport $transport): void {
		if ($transport->useExternal === true) {
			$this->logger->warning(
				message: '[EntityRecognitionHandler] OpenAnonymiser external endpoint not configured, falling back to regex',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end warnExternalEndpointMissing()

	/**
	 * The HTTP Basic header for an external OpenAnonymiser, when configured.
	 *
	 * The anonymiq service can require HTTP Basic on its text routes. With no user name
	 * configured nothing is sent, which is the behaviour before credentials
	 * existed. The header is never logged.
	 *
	 * @param array $fileSettings The stored file settings.
	 *
	 * @return array<int, string> The header lines; empty when no user name is configured.
	 *
	 * @spec exclude credential plumbing for the external OpenAnonymiser transport
	 */
	private function openAnonymiserAuthHeaders(array $fileSettings): array {
		$username = trim((string) ($fileSettings['openAnonymiserUsername'] ?? ''));
		if ($username === '') {
			return [];
		}

		$password = $this->backends->settingsService->getOpenAnonymiserPassword();

		return ['Authorization: Basic '.base64_encode($username.':'.$password)];
	}//end openAnonymiserAuthHeaders()

	/**
	 * A configured endpoint setting, trimmed and without a trailing slash.
	 *
	 * @param array  $fileSettings The stored file settings.
	 * @param string $key          The setting holding the endpoint.
	 *
	 * @return string The endpoint, or '' when none is configured.
	 */
	private function endpointSetting(array $fileSettings, string $key): string {
		return rtrim(trim((string)($fileSettings[$key] ?? '')), '/');
	}//end endpointSetting()
}//end class
