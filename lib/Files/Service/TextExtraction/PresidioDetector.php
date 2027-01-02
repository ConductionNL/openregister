<?php

/**
 * PresidioDetector
 *
 * Detects personal data with the Presidio analyze service, falling back to
 * the generic regex patterns when Presidio is not configured or not reachable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use Exception;
use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCA\OpenRegister\Exception\TextDisclosureNotRecordedException;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use Psr\Log\LoggerInterface;

/**
 * Asks Presidio for the entities in a text.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\TextExtraction
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
class PresidioDetector implements EntityVocabulary {

	/**
	 * The fallback when Presidio gives no answer; it holds no state, so the detector builds it.
	 *
	 * @var RegexEntityDetector
	 */
	private readonly RegexEntityDetector $regex;

	/**
	 * Constructor.
	 *
	 * @param EntityRecognitionBackends $backends Settings and the anonymisation backend.
	 * @param LoggerInterface           $logger   Logger.
	 * @param AnalyzeServiceClient      $client   Posts analyze calls to the service.
	 * @param AnalyzeEntityMapping      $mapping  Builds the request body and reads the results.
	 */
	public function __construct(
		private readonly EntityRecognitionBackends $backends,
		private readonly LoggerInterface $logger,
		private readonly AnalyzeServiceClient $client,
		private readonly AnalyzeEntityMapping $mapping,
	) {
		$this->regex = new RegexEntityDetector();
	}//end __construct()

	/**
	 * Detect entities using Presidio service.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array Detected entities with type, value, category, position, and confidence.
	 *
	 * @throws TextDisclosureNotRecordedException When the disclosure record cannot be written.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function detect(EntityDetectionQuery $query): array {
		try {
			return $this->runPresidio(query: $query);
		} catch (TextDisclosureNotRecordedException $e) {
			// The text was not sent; the regex fallback would hide that.
			throw $e;
		} catch (Exception $e) {
			$this->logger->error(
				message: '[EntityRecognitionHandler] Presidio detection failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return $this->regex->detect(query: $query);
		}//end try
	}//end detect()

	/**
	 * Ask Presidio for entities, falling back to regex when it is not configured or not reachable.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array Detected entities.
	 *
	 * @throws Exception When settings or the request fail.
	 */
	private function runPresidio(EntityDetectionQuery $query): array {
		$presidioEndpoint = $this->presidioEndpoint();
		if ($presidioEndpoint === null) {
			return $this->regex->detect(query: $query);
		}

		$request = $this->presidioRequest(query: $query);
		$apiResults = $this->postToPresidio(request: $request, endpoint: $presidioEndpoint);
		if ($apiResults === null) {
			return $this->regex->detect(query: $query);
		}

		return $this->presidioEntities(apiResults: $apiResults, request: $request);
	}//end runPresidio()

	/**
	 * Convert Presidio's results to our format.
	 *
	 * @param array          $apiResults Presidio's results.
	 * @param AnalyzeRequest $request    The analyze request.
	 *
	 * @return array Detected entities.
	 */
	private function presidioEntities(array $apiResults, AnalyzeRequest $request): array {
		$this->logger->debug(
			message: '[EntityRecognitionHandler] Presidio found ' . count($apiResults) . ' entities',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		// Convert results to our format.
		return $this->mapping->entities(apiResults: $apiResults, request: $request);
	}//end presidioEntities()

	/**
	 * The configured Presidio endpoint, or null (with a warning) when none is configured.
	 *
	 * @return string|null The endpoint without a trailing slash, or null.
	 *
	 * @throws Exception When the settings cannot be read.
	 */
	private function presidioEndpoint(): ?string {
		$fileSettings = $this->backends->settingsService->getFileSettingsOnly();
		// Strip a trailing slash to avoid a double-slash "//analyze" URL
		// (some servers 404, silently sending the run to the regex fallback).
		$presidioEndpoint = rtrim(trim((string)($fileSettings['presidioApiEndpoint'] ?? '')), '/');

		if (empty($presidioEndpoint) === true) {
			$this->logger->warning(
				message: '[EntityRecognitionHandler] Presidio endpoint not configured, falling back to regex',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}

		return $presidioEndpoint;
	}//end presidioEndpoint()

	/**
	 * The analyze request for Presidio: English, Presidio's entity names, no default confidence.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return AnalyzeRequest
	 */
	private function presidioRequest(EntityDetectionQuery $query): AnalyzeRequest {
		return new AnalyzeRequest(
			query: $query,
			dialect: new AnalyzeDialect(
				language: 'en',
				nameMap: null,
				method: self::METHOD_PRESIDIO,
				defaultConfidence: 0
			)
		);
	}//end presidioRequest()

	/**
	 * Post an analyze request to Presidio's /analyze route.
	 *
	 * @param AnalyzeRequest $request  The analyze request.
	 * @param string         $endpoint The Presidio endpoint.
	 *
	 * @return array|null The results, or null on failure.
	 *
	 * @throws AnalyzeRequestRejectedException When Presidio answers with a request error.
	 */
	private function postToPresidio(AnalyzeRequest $request, string $endpoint): ?array {
		// Make HTTP request and parse response.
		return $this->client->post(
			call: new AnalyzeCall(
				endpoint: new AnalyzeEndpoint(url: $endpoint . '/analyze', serviceName: 'Presidio'),
				requestBody: $this->mapping->requestBody(request: $request),
				source: $request->query->source
			)
		);
	}//end postToPresidio()

}//end class
