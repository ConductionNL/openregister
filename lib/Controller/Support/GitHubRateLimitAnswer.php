<?php

/**
 * OpenRegister GitHubRateLimitAnswer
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

/**
 * The 429 the GitHub issues endpoints pass on when GitHub itself rate-limits the call.
 *
 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-9
 */
final class GitHubRateLimitAnswer {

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
	public function of(Exception $exception): ?JSONResponse {
		// The controller's mapHandlerException has already confirmed via is_a() that this is a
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
	}//end of()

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
