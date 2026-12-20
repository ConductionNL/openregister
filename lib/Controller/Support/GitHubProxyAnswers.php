<?php

/**
 * GitHubProxyAnswers
 *
 * The fixed answers of the GitHub issue proxy: a token that is not
 * configured, and GitHub's rate limit passed on with its reset time.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/github-issue-proxy/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Answers of the GitHub issue proxy that depend on nothing but their input.
 *
 * @spec openspec/specs/github-issue-proxy/spec.md
 */
final class GitHubProxyAnswers {

	/**
	 * Translate the handler's PAT-missing signal into either a graceful 200 (GET — items: [] +
	 * hint) or a 503 (POST — structured error_code). Separated so `mapHandlerException` stays
	 * within PHPMD's CyclomaticComplexity threshold.
	 *
	 * @param bool $isRead Whether the original request was a GET (read) or POST (write).
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-7
	 */
	public function patNotConfigured(bool $isRead): JSONResponse {
		if ($isRead === true) {
			return new JSONResponse(['items' => [], 'hint' => 'github_pat_not_configured']);
		}

		return new JSONResponse(['error' => 'github_pat_not_configured'], Http::STATUS_SERVICE_UNAVAILABLE);
	}//end patNotConfigured()

	/**
	 * Whether GitHub's answer is its rate limit: a 429, or a 403 with no quota left.
	 *
	 * @param int    $status    GitHub's status code.
	 * @param string $remaining Its X-RateLimit-Remaining header.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md
	 */
	public function isRateLimit(int $status, string $remaining): bool {
		return $status === 429 || ($status === 403 && $remaining === '0');
	}//end isRateLimit()

	/**
	 * The 429 passed on to the caller, with GitHub's reset moment when it gave one.
	 *
	 * @param string $reset GitHub's X-RateLimit-Reset header (epoch seconds), or ''.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md
	 */
	public function rateLimited(string $reset): JSONResponse {
		$body = ['error' => 'github_rate_limited'];
		if ($reset !== '') {
			$body['reset_at'] = gmdate('c', (int)$reset);
		}

		$jsonResp = new JSONResponse($body, Http::STATUS_TOO_MANY_REQUESTS);
		if ($reset !== '') {
			$jsonResp->addHeader('Retry-After', (string)max(1, (int)$reset - time()));
		}

		return $jsonResp;
	}//end rateLimited()
}//end class
