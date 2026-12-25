<?php

/**
 * OpenRegister GitHub failure responses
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Exception;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Maps a GitHub proxy failure (missing token, rate limit, anything else) to the structured response the client reads.
 *
 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-7
 */
final class GitHubFailureResponses {

	/**
	 * Logs the failures that are neither a missing token nor a rate limit.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(LoggerInterface $logger) {
		$this->logger = $logger;

	}//end __construct()

	/**
	 * Map a handler-layer exception to the proxy's structured HTTP response.
	 *
	 * - `github_pat_not_configured` → 503 on POST, 200 + hint on GET (the GET path
	 *   actually returns the hint from `listIssues` directly without throwing; this
	 *   handles the POST submission path).
	 * - GitHub 403 with `X-RateLimit-Remaining: 0` or 429 → 429 with `github_rate_limited`
	 *   and ISO-8601 `reset_at` derived from `X-RateLimit-Reset`.
	 * - Anything else → 502 with `github_unavailable`. Real error is logged server-side.
	 *
	 * @param Exception $exception Handler-layer exception
	 * @param bool $isRead True on GET path (changes the PAT-missing mapping)
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-7
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-9
	 */
	public function map(Exception $exception, bool $isRead): JSONResponse {
		if (is_a($exception, 'RuntimeException') === true && $exception->getMessage() === 'github_pat_not_configured') {
			return $this->mapPatNotConfigured(isRead: $isRead);
		}

		if (is_a($exception, 'GuzzleHttp\\Exception\\BadResponseException') === true) {
			$rateLimitResponse = $this->mapGitHubRateLimit(exception: $exception);
			if ($rateLimitResponse !== null) {
				return $rateLimitResponse;
			}
		}

		return $this->proxyError(exception: $exception);
	}//end map()

	/**
	 * Log a GitHub failure that is neither a missing token nor a rate limit, and answer 502.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return JSONResponse The 502 response.
	 */
	private function proxyError(Exception $exception): JSONResponse {
		$this->logger->error(
			message: '[GitHubIssuesController] GitHub proxy error',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error_class' => $exception::class]
		);

		return new JSONResponse(['error' => 'github_unavailable'], Http::STATUS_BAD_GATEWAY);
	}//end proxyError()

	/**
	 * Translate the handler's PAT-missing signal into either a graceful 200 (GET — items: [] +
	 * hint) or a 503 (POST — structured error_code). Separated so `mapHandlerException` stays
	 * within PHPMD's CyclomaticComplexity threshold.
	 *
	 * @param bool $isRead Whether the original request was a GET (read) or POST (write).
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-7
	 */
	private function mapPatNotConfigured(bool $isRead): JSONResponse {
		if ($isRead === true) {
			return new JSONResponse(['items' => [], 'hint' => 'github_pat_not_configured']);
		}

		return new JSONResponse(['error' => 'github_pat_not_configured'], Http::STATUS_SERVICE_UNAVAILABLE);
	}//end mapPatNotConfigured()

	/**
	 * Translate a GitHub-side rate-limit response into a structured 429 for the client. Returns
	 * null when the upstream response is NOT a rate-limit signal so the caller can fall through
	 * to the generic 502 path.
	 *
	 * @param Exception $exception Guzzle BadResponseException carrying GitHub's response (the
	 *                             instanceof check is the caller's responsibility — we use
	 *                             the looser Exception type here to avoid importing
	 *                             BadResponseException directly and inflating coupling).
	 *
	 * @return JSONResponse|null 429 when rate-limit detected, null otherwise.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-9
	 */
	private function mapGitHubRateLimit(Exception $exception): ?JSONResponse {
		// Caller (mapHandlerException) has already confirmed via is_a() that this is a
		// BadResponseException, so the dynamic getResponse() call is safe.
		if (method_exists($exception, 'getResponse') === false) {
			return null;
		}

		$response = $exception->getResponse();
		if ($response === null) {
			return null;
		}

		$remaining = $response->getHeaderLine('X-RateLimit-Remaining');
		if ($this->isGitHubRateLimit(status: $response->getStatusCode(), remaining: $remaining) === false) {
			return null;
		}

		return $this->rateLimitedResponse(reset: $response->getHeaderLine('X-RateLimit-Reset'));
	}//end mapGitHubRateLimit()

	/**
	 * Whether GitHub's answer is its rate limit: a 429, or a 403 with no quota left.
	 *
	 * @param int    $status    GitHub's status code.
	 * @param string $remaining Its X-RateLimit-Remaining header.
	 *
	 * @return bool
	 */
	private function isGitHubRateLimit(int $status, string $remaining): bool {
		return $status === 429 || ($status === 403 && $remaining === '0');
	}//end isGitHubRateLimit()

	/**
	 * The 429 passed on to the caller, with GitHub's reset moment when it gave one.
	 *
	 * @param string $reset GitHub's X-RateLimit-Reset header (epoch seconds), or ''.
	 *
	 * @return JSONResponse
	 */
	private function rateLimitedResponse(string $reset): JSONResponse {
		$body = ['error' => 'github_rate_limited'];
		if ($reset !== '') {
			$body['reset_at'] = gmdate('c', (int)$reset);
		}

		$jsonResp = new JSONResponse($body, Http::STATUS_TOO_MANY_REQUESTS);
		if ($reset !== '') {
			$jsonResp->addHeader('Retry-After', (string)max(1, (int)$reset - time()));
		}

		return $jsonResp;
	}//end rateLimitedResponse()
}//end class
