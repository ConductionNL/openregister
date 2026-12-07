<?php

/**
 * One batched read's result entry, and the answers a read gets without running.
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
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns a read's response into `{status, data, headers}`.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class ObjectReadResult {

	/**
	 * Shape results for one batch.
	 *
	 * @param LoggerInterface $logger Where an unanswered read is logged.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Response headers a list GET sets that describe the read itself.
	 *
	 * OpenRegister's own `X-OR-*` headers and these are passed on; Nextcloud's
	 * security and cache headers belong to the batch response.
	 *
	 * @var list<string>
	 */
	public const READ_HEADERS = [
		'link',
		'etag',
		'last-modified',
		'deprecation',
		'sunset',
		'location',
		'x-total-count',
		'content-language',
		'api-version',
	];

	/**
	 * One result entry from a read's response.
	 *
	 * @param Response $response The read's response.
	 * @param string   $uri      The read's URI, for a problem document's `instance`.
	 *
	 * @return array{status: int, data: mixed, headers: array<string, string>} The result.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function fromResponse(Response $response, string $uri): array {
		$data = null;
		if ($response instanceof JSONResponse === true) {
			$data = $response->getData();
		}

		$headers = [];
		foreach ($response->getHeaders() as $name => $value) {
			if ($this->isReadHeader(name: (string)$name) === true) {
				$headers[(string)$name] = (string)$value;
			}
		}

		return $this->withReadInstance(result: ['status' => $response->getStatus(), 'data' => $data, 'headers' => $headers], uri: $uri);
	}//end fromResponse()

	/**
	 * A refusal's problem `instance` named as the read's own path.
	 *
	 * ProblemDetailsMiddleware names the request it holds, the batch; the
	 * read's GET would have named its own path (no query string).
	 *
	 * @param array  $result The read's result.
	 * @param string $uri    The read's URI.
	 *
	 * @psalm-param array{status: int, data: mixed, headers: array<string, string>} $result
	 *
	 * @return array{status: int, data: mixed, headers: array<string, string>} The result.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function withReadInstance(array $result, string $uri): array {
		if ($result['status'] >= 400 && is_array($result['data']) === true
			&& array_key_exists('instance', $result['data']) === true && array_key_exists('type', $result['data']) === true
		) {
			$result['data']['instance'] = (string)strtok($uri, '?');
		}

		return $result;
	}//end withReadInstance()

	/**
	 * Whether a response header describes the read (and not the transport).
	 *
	 * @param string $name The header name.
	 *
	 * @return bool Whether to pass it on.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function isReadHeader(string $name): bool {
		$lower = strtolower($name);
		if (str_starts_with($lower, 'x-or-') === true || str_starts_with($lower, 'x-openregister-') === true) {
			return true;
		}

		return in_array($lower, self::READ_HEADERS, true);
	}//end isReadHeader()

	/**
	 * The 422 of a read sent back to its GET.
	 *
	 * @param string $reason What keeps the read out of the batch.
	 *
	 * @return JSONResponse The refusal, marked `batchable: false`.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-read-the-batch-cannot-answer-like-its-get-is-sent-as-its-get
	 */
	public function notBatchable(string $reason): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'A read with ' . $reason . ' is sent as its own GET', 'batchable' => false],
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end notBatchable()

	/**
	 * The 500 of a read nothing answered, logged, without the failure's message.
	 *
	 * @param Throwable $exception The failure.
	 *
	 * @return JSONResponse The 500.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function serverError(Throwable $exception): JSONResponse {
		$this->logger->error(
			message: '[ObjectReadBatch] A batched list read failed: ' . $exception->getMessage(),
			context: ['exception' => $exception]
		);

		return new JSONResponse(data: ['error' => 'The read could not be answered'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end serverError()
}//end class
