<?php

/**
 * AnalyzeServiceClient: talks to an external entity detection service over HTTP.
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
use OCA\OpenRegister\Exception\TextDisclosureNotRecordedException;
use OCA\OpenRegister\Service\Anonymisation\TextDisclosureSource;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use OCP\Http\Client\IResponse;
use Psr\Log\LoggerInterface;

/**
 * Posts analyze requests to, and reads entity lists from, an external detection service.
 *
 * Every post records the text it discloses first; a request error from the service throws.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
class AnalyzeServiceClient {

	/**
	 * Constructor.
	 *
	 * @param EntityRecognitionBackends $backends The HTTP client service and the disclosure recorder.
	 * @param LoggerInterface           $logger   Logger.
	 */
	public function __construct(
		private readonly EntityRecognitionBackends $backends,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Post an analyze request to an external entity detection service.
	 *
	 * Goes through Nextcloud's HTTP client, so the instance's outbound rules
	 * apply: an endpoint on a local or private address is refused unless the
	 * administrator set `allow_local_remote_servers`.
	 * Returns null on any failure (connection error, non-200, invalid JSON).
	 *
	 * @param AnalyzeCall $call URL, request body, service name and extra headers.
	 *
	 * @return array|null Parsed JSON response array, or null on failure.
	 *
	 * @throws AnalyzeRequestRejectedException    When the service answers with a request error.
	 * @throws TextDisclosureNotRecordedException When the disclosure record cannot be written; nothing is sent.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function post(AnalyzeCall $call): ?array {
		$serviceName = $call->serviceName;
		$clientService = $this->backends->clientService;
		if ($clientService === null) {
			$this->logConnectionError(serviceName: $serviceName, error: 'no HTTP client available');
			return null;
		}

		$body = $this->disclosedBody(call: $call);

		try {
			$response = $clientService->newClient()->post($call->url, $this->analyzePostOptions(call: $call, body: $body));
		} catch (Exception $e) {
			$this->logConnectionError(serviceName: $serviceName, error: $e->getMessage());
			return null;
		}

		return $this->acceptedHttpResponse(serviceName: $serviceName, response: $response);
	}//end post()

	/**
	 * The decoded body of a service's HTTP answer when the service accepted the request.
	 *
	 * @param string    $serviceName The service, for the log.
	 * @param IResponse $response    The HTTP answer.
	 *
	 * @return array|null The decoded body, or null when it was not accepted or not readable.
	 *
	 * @throws AnalyzeRequestRejectedException When the service answers with a request error.
	 */
	private function acceptedHttpResponse(string $serviceName, IResponse $response): ?array {
		return $this->acceptedAnalyzeResponse(
			serviceName: $serviceName,
			response: new AnalyzeResponse(status: $response->getStatusCode(), body: $response->getBody())
		);
	}//end acceptedHttpResponse()

	/**
	 * A call's JSON body, recorded as disclosed before it is sent; when the record
	 * cannot be written this throws and nothing is sent.
	 *
	 * @param AnalyzeCall $call The call about to be made.
	 *
	 * @return string The JSON-encoded body.
	 *
	 * @throws TextDisclosureNotRecordedException When the disclosure record cannot be written.
	 */
	private function disclosedBody(AnalyzeCall $call): string {
		$body = (string)json_encode($call->requestBody);
		$this->recordDisclosure(call: $call, bytes: strlen($body));

		return $body;
	}//end disclosedBody()

	/**
	 * The HTTP options of an analyze post: the JSON body, the call's headers, a 30 second timeout.
	 *
	 * @param AnalyzeCall $call The call.
	 * @param string      $body The JSON-encoded request body.
	 *
	 * @return array The request options.
	 */
	private function analyzePostOptions(AnalyzeCall $call, string $body): array {
		return [
			'body' => $body,
			'headers' => $this->analyzeHeaders(call: $call),
			'timeout' => 30,
			'http_errors' => false,
		];
	}//end analyzePostOptions()

	/**
	 * Record that a call is about to send a document's text to an external service.
	 *
	 * A call without a known document is recorded under source type `unknown`, never skipped.
	 *
	 * @param AnalyzeCall $call  The call about to be made.
	 * @param int         $bytes The number of bytes it sends.
	 *
	 * @return void
	 *
	 * @throws TextDisclosureNotRecordedException When no recorder is wired or the record cannot be written.
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-external-call-that-carries-a-documents-text-is-recorded-per-document-req-adi-005
	 */
	private function recordDisclosure(AnalyzeCall $call, int $bytes): void {
		$recorder = $this->backends->disclosureRecorder;
		if ($recorder === null) {
			throw new TextDisclosureNotRecordedException(service: $call->serviceName);
		}

		$recorder->record(
			source: $call->source ?? new TextDisclosureSource(sourceType: 'unknown', sourceId: 0),
			service: $call->serviceName,
			url: $call->url,
			bytes: $bytes
		);
	}//end recordDisclosure()

	/**
	 * Log that the service could not be reached.
	 *
	 * @param string $serviceName Human-readable service name.
	 * @param string $error       Why the request did not get an answer.
	 *
	 * @return void
	 */
	private function logConnectionError(string $serviceName, string $error): void {
		$this->logger->error(
			message: "[EntityRecognitionHandler] {$serviceName} connection error: " . $error,
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logConnectionError()

	/**
	 * The JSON content headers followed by the call's extra headers, by header name.
	 *
	 * @param AnalyzeCall $call The call, with its extra headers as `Name: value` lines.
	 *
	 * @return array<string, string>
	 */
	private function analyzeHeaders(AnalyzeCall $call): array {
		$headers = [
			'Content-Type' => 'application/json',
			'Accept' => 'application/json',
		];

		foreach ($call->extraHeaders as $line) {
			$parts = explode(':', (string)$line, 2);
			if (count($parts) === 2) {
				$headers[trim($parts[0])] = trim($parts[1]);
			}
		}

		return $headers;
	}//end analyzeHeaders()

	/**
	 * The decoded body of an answered analyze request; a request error throws, any other non-200 is null.
	 *
	 * @param string          $serviceName Human-readable service name.
	 * @param AnalyzeResponse $response    The HTTP status and the raw response body.
	 *
	 * @return array|null The decoded array, or null on failure.
	 *
	 * @throws AnalyzeRequestRejectedException When the service answers with a request error.
	 */
	private function acceptedAnalyzeResponse(string $serviceName, AnalyzeResponse $response): ?array {
		$this->refuseRequestError(serviceName: $serviceName, response: $response);

		if ($response->status !== 200) {
			$this->logger->error(
				message: "[EntityRecognitionHandler] {$serviceName} returned HTTP " . $response->status,
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}

		return $this->decodeAnalyzeResponse(serviceName: $serviceName, response: $response);
	}//end acceptedAnalyzeResponse()

	/**
	 * Throw when the service answered with a request (4xx) error.
	 *
	 * @param string          $serviceName Human-readable service name.
	 * @param AnalyzeResponse $response    The HTTP status and the raw response body.
	 *
	 * @return void
	 *
	 * @throws AnalyzeRequestRejectedException When the status is a request error.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AnalyzeRequestRejectedException is built through its named constructor.
	 */
	private function refuseRequestError(string $serviceName, AnalyzeResponse $response): void {
		$httpCode = $response->status;
		if (is_int($httpCode) === false || AnalyzeRequestRejectedException::isRequestError(status: $httpCode) === false) {
			return;
		}

		$detail = '';
		if (is_string($response->body) === true) {
			$detail = $response->body;
		}

		throw new AnalyzeRequestRejectedException(service: $serviceName, status: $httpCode, detail: $detail);
	}//end refuseRequestError()

	/**
	 * Decode a 200 analyze response body.
	 *
	 * @param string          $serviceName Human-readable service name for log messages.
	 * @param AnalyzeResponse $response    The raw response body.
	 *
	 * @return array|null The decoded array, or null when the body is not a JSON array.
	 */
	private function decodeAnalyzeResponse(string $serviceName, AnalyzeResponse $response): ?array {
		$body = $response->body;
		if (is_string($body) === false) {
			$this->logAnalyzeError(message: "{$serviceName} returned non-string response");
			return null;
		}

		$decoded = json_decode($body, true);
		if (json_last_error() !== JSON_ERROR_NONE || is_array($decoded) === false) {
			$this->logAnalyzeError(message: "Failed to parse {$serviceName} response");
			return null;
		}

		return $decoded;
	}//end decodeAnalyzeResponse()

	/**
	 * Log an analyze response that could not be read.
	 *
	 * @param string $message What was wrong with it.
	 *
	 * @return void
	 */
	private function logAnalyzeError(string $message): void {
		$this->logger->error(
			message: "[EntityRecognitionHandler] {$message}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logAnalyzeError()

	/**
	 * GET a JSON document from an external OpenAnonymiser; null on any failure.
	 *
	 * @param string            $url          The full URL.
	 * @param array<int, string> $extraHeaders `Name: value` header lines (credentials).
	 *
	 * @return array<string, mixed>|null The decoded body on a 2xx JSON answer, else null.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function getJson(string $url, array $extraHeaders): ?array {
		$clientService = $this->backends->clientService;
		if ($clientService === null) {
			return null;
		}

		$call = new AnalyzeCall(url: $url, requestBody: [], serviceName: 'OpenAnonymiser', extraHeaders: $extraHeaders);
		try {
			$response = $clientService->newClient()->get($url, $this->analyzeGetOptions(call: $call));
		} catch (Exception $e) {
			$this->logConnectionError(serviceName: 'OpenAnonymiser', error: $e->getMessage());
			return null;
		}

		return self::successfulJson(response: $response);
	}//end getJson()

	/**
	 * The HTTP options of a read from the anonymiser: the call's headers and a 10 second timeout.
	 *
	 * @param AnalyzeCall $call The call.
	 *
	 * @return array The request options.
	 */
	private function analyzeGetOptions(AnalyzeCall $call): array {
		return ['headers' => $this->analyzeHeaders(call: $call), 'timeout' => 10, 'http_errors' => false];
	}//end analyzeGetOptions()

	/**
	 * The decoded body of a 2xx JSON answer, else null.
	 *
	 * @param IResponse $response The answer.
	 *
	 * @return array<string, mixed>|null The decoded body, or null.
	 */
	private static function successfulJson(IResponse $response): ?array {
		if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
			return null;
		}

		$decoded = json_decode((string)$response->getBody(), true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return null;
	}//end successfulJson()
}//end class
