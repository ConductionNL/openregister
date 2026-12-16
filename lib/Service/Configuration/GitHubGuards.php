<?php

/**
 * OpenRegister GitHub Guards.
 *
 * Policy guards + pipeline runner for the GitHub issues proxy endpoints. The class collects:
 *
 *   - `runGuards()` — sequential guard runner shared by index() and create()
 *   - `enforceFeatureFlag()` — admin opt-out (task 1.21)
 *   - `enforceRepoAllowlist()` — per-instance repo allowlist (task 1.14)
 *   - `enforceGetRateLimit()` — per-user GET cache-miss budget (task 1.19)
 *
 * Pure input validators (repo format, title/body length, specRef, sort, labels) live in
 * `GitHubRequestValidator` so each class stays under PHPMD's TooManyPublicMethods threshold
 * and so the two responsibilities (input validation vs. stateful policy) are clearly separated.
 *
 * Each public guard returns either `null` (continue) or a `JSONResponse` (short-circuit
 * with a structured error). The controller invokes them via the shared `runGuards` pipeline.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IUserSession;

/**
 * Policy guards for the GitHub issues proxy endpoints.
 *
 * @package OCA\OpenRegister\Service\Configuration
 *
 * @psalm-suppress UnusedClass
 */
class GitHubGuards implements GitHubGuardsInterface {
	/**
	 * Per-user GET cache-miss rate-limit window, in seconds (task 1.19).
	 */
	private const GET_RATE_LIMIT_WINDOW = 300;

	/**
	 * Per-user GET cache-miss budget within GET_RATE_LIMIT_WINDOW (task 1.19).
	 */
	private const GET_RATE_LIMIT_MAX = 10;

	/**
	 * GitHubGuards constructor.
	 *
	 * @param IAppConfig $appConfig App-level config (allowlist repo, opt-out flag).
	 * @param IUserSession $userSession Current user for the per-user GET counter.
	 * @param RateLimiterService $rateLimiter Cache-backed rate limiter with fail-closed contract.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IUserSession $userSession,
		private readonly RateLimiterService $rateLimiter,
	) {
	}//end __construct()

	/**
	 * Run a sequence of guard closures, short-circuiting on the first non-null response.
	 *
	 * @param array<callable(): ?JSONResponse> $guards Ordered guard closures.
	 *
	 * @return JSONResponse|null First failing response, or null when all guards pass.
	 *
	 * @spec exclude Generic guard-runner combinator — loops guard closures and short-circuits on the first
	 *              non-null response; carries no policy itself (the individual guards are separately annotated).
	 */
	#[\Override]
	public function runGuards(array $guards): ?JSONResponse {
		foreach ($guards as $guard) {
			$response = $guard();
			if ($response !== null) {
				return $response;
			}
		}

		return null;
	}//end runGuards()

	/**
	 * Enforce admin opt-out flag `openregister::features_roadmap_enabled` (task 1.21).
	 *
	 * When `false`, both endpoints SHALL return HTTP 403 `feature_disabled`. Default is `true`,
	 * so unconfigured instances inherit the feature.
	 *
	 * @return JSONResponse|null Null on enabled, 403 `feature_disabled` on disabled.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-21
	 */
	#[\Override]
	public function enforceFeatureFlag(): ?JSONResponse {
		$enabled = $this->appConfig->getValueBool('openregister', 'features_roadmap_enabled', true);
		if ($enabled === true) {
			return null;
		}

		return new JSONResponse(['error' => 'feature_disabled'], Http::STATUS_FORBIDDEN);
	}//end enforceFeatureFlag()

	/**
	 * Enforce per-instance owner allowlist (task 1.14, generalised).
	 *
	 * Reads `openregister::github_allowed_owners` from IAppConfig as a
	 * comma-separated list of GitHub organisation / user names. The caller's
	 * `repo` is `<owner>/<name>`; only the owner segment is matched against
	 * the allowlist (case-insensitive). This lets one OR instance proxy
	 * issues for many sibling repos under the same orgs without per-repo
	 * configuration.
	 *
	 *   - Unset / empty after trimming → graceful degradation: 200 +
	 *     `hint: github_repo_not_configured` on GET, 503 +
	 *     `error: github_repo_not_configured` on POST.
	 *   - Owner not in list → 403 `repo_not_allowed`.
	 *   - Owner in list → null (continue).
	 *
	 * Default value: `ConductionNL,nextcloud` so fresh installs proxy the
	 * Conduction-fleet and core Nextcloud repos out of the box.
	 *
	 * Supersedes the old single-repo `openregister::github_repo` config key
	 * which used strict `owner/repo` equality (PR #1726).
	 *
	 * @param string $repo Caller-supplied slug `<owner>/<name>` (already format-validated).
	 * @param bool $isRead Whether the call is the GET path (alters the unset-config response).
	 *
	 * @return JSONResponse|null Null on match, structured 403/200/503 otherwise.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-14
	 */
	#[\Override]
	public function enforceRepoAllowlist(string $repo, bool $isRead): ?JSONResponse {
		$allowed = $this->allowedOwners();
		if ($allowed === []) {
			return $this->notConfigured(isRead: $isRead);
		}

		$owner        = explode('/', $repo, 2)[0];
		$ownerLower   = strtolower($owner);
		$allowedLower = array_map('strtolower', $allowed);
		if (in_array($ownerLower, $allowedLower, true) === true) {
			return null;
		}

		return new JSONResponse(['error' => 'repo_not_allowed'], Http::STATUS_FORBIDDEN);
	}//end enforceRepoAllowlist()

	/**
	 * The repository owners this instance may reach, as configured.
	 *
	 * @return array<int, string> The owners, trimmed, without blanks.
	 */
	private function allowedOwners(): array {
		$rawAllowed = $this->appConfig->getValueString('openregister', 'github_allowed_owners', 'ConductionNL,nextcloud');

		return array_values(array_filter(array_map('trim', explode(',', $rawAllowed)), static fn ($ownerStr) => $ownerStr !== ''));
	}//end allowedOwners()

	/**
	 * The answer when no repository owner is configured: an empty list for a read, else 503.
	 *
	 * @param bool $isRead Whether the call only reads.
	 *
	 * @return JSONResponse The response.
	 */
	private function notConfigured(bool $isRead): JSONResponse {
		if ($isRead === true) {
			return new JSONResponse(['items' => [], 'hint' => 'github_repo_not_configured']);
		}

		return new JSONResponse(['error' => 'github_repo_not_configured'], Http::STATUS_SERVICE_UNAVAILABLE);
	}//end notConfigured()

	/**
	 * Enforce per-user GET cache-miss rate limit (tasks 1.19 + 1.18). Counts distinct cache-key
	 * tuples within a rolling GET_RATE_LIMIT_WINDOW via the shared RateLimiterService. Anonymous
	 * callers are not counted. When no cache backend is available the limiter fails closed with
	 * HTTP 503 `rate_limiter_unavailable`.
	 *
	 * @param string $cacheKey The exact read cache key the caller is about to miss against.
	 *
	 * @return JSONResponse|null Null when within budget, 503 `rate_limiter_unavailable` when no
	 *                           cache backend exists, 429 `user_rate_limited` when exhausted.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-19
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-18
	 */
	#[\Override]
	public function enforceGetRateLimit(string $cacheKey): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		if ($this->rateLimiter->isOperational() === false) {
			return new JSONResponse(['error' => 'rate_limiter_unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		$retryAfter = $this->consumeMissBudget(userId: $user->getUID(), cacheKey: $cacheKey);
		if ($retryAfter === null) {
			return null;
		}

		return $this->tooManyRequests(retryAfter: $retryAfter);
	}//end enforceGetRateLimit()

	/**
	 * Count a cache miss against a user's budget of distinct keys.
	 *
	 * @param string $userId   The user.
	 * @param string $cacheKey The key that missed.
	 *
	 * @return int|null Seconds until the budget frees up, or null while it holds.
	 */
	private function consumeMissBudget(string $userId, string $cacheKey): ?int {
		return $this->rateLimiter->consumeFromBudget(
			budget: new DistinctKeyBudget(bucketKey: 'getmiss:' . $userId, maxKeys: self::GET_RATE_LIMIT_MAX, windowSeconds: self::GET_RATE_LIMIT_WINDOW),
			distinctKey: $cacheKey
		);
	}//end consumeMissBudget()

	/**
	 * The 429 answer for a user over their budget, naming when to retry.
	 *
	 * @param int $retryAfter Seconds until the budget frees up.
	 *
	 * @return JSONResponse The response.
	 */
	private function tooManyRequests(int $retryAfter): JSONResponse {
		$resp = new JSONResponse(
			['error' => 'user_rate_limited', 'retry_after' => $retryAfter],
			Http::STATUS_TOO_MANY_REQUESTS
		);
		$resp->addHeader('Retry-After', (string)$retryAfter);
		return $resp;
	}//end tooManyRequests()
}//end class
