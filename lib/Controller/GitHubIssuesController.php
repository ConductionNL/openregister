<?php

/**
 * OpenRegister GitHub Issues Controller.
 *
 * Thin proxy over GitHub's issues API powering the Features & Roadmap menu component
 * shipped from `@conduction/nextcloud-vue`. Reads (GET) cache for 15 minutes and degrade
 * gracefully when the app-level PAT is unconfigured; submissions (POST) enforce CSRF +
 * per-user 60s rate limit and prefer the user's own PAT before falling back to the app
 * PAT with an attribution prefix.
 *
 * Security hardening (repo allowlist, display-name sanitization, audit logging, specRef
 * format validation, sort allowlist, labels validation, admin opt-out flag) is tracked
 * by tasks 1.14 – 1.22 and lands in a follow-up commit. This file implements the core
 * proxy shape only (tasks 1.3, 1.5, 1.6, 1.7, 1.8, 1.9).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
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

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Controller\Support\GitHubIssueDraft;
use OCA\OpenRegister\Controller\Support\GitHubIssueListing;
use OCA\OpenRegister\Controller\Support\GitHubIssuesControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\GitHubClientInterface;
use OCA\OpenRegister\Service\Configuration\GitHubGuardsInterface;
use OCA\OpenRegister\Service\Configuration\GitHubRequestValidatorInterface;
use OCA\OpenRegister\Service\Configuration\RateLimiterServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\ICache;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText;

/**
 * Class GitHubIssuesController.
 *
 * Exposes `GET /api/github/issues` (cached list) and `POST /api/github/issues` (submit)
 * backed by `GitHubHandler::listIssues` / `GitHubHandler::createIssue`.
 *
 * @package OCA\OpenRegister\Controller
 *
 * @psalm-suppress UnusedClass
 */
class GitHubIssuesController extends Controller {
	/**
	 * Cache TTL for GET responses, in seconds (15 minutes per design D9).
	 */
	private const READ_CACHE_TTL = 900;

	/**
	 * Per-user submission rate-limit window, in seconds (design D21).
	 */
	private const SUBMIT_RATE_LIMIT_TTL = 60;

	/**
	 * Distributed cache for the GET responses.
	 *
	 * @var ICache
	 */
	private ICache $readCache;

	/**
	 * Policy guards (feature flag, repo allowlist, GET rate limit)
	 *
	 * @var GitHubGuardsInterface
	 */
	private readonly GitHubGuardsInterface $guards;

	/**
	 * Pure-function input validators
	 *
	 * @var GitHubRequestValidatorInterface
	 */
	private readonly GitHubRequestValidatorInterface $validator;

	/**
	 * Cache-backed rate limiter with fail-closed contract
	 *
	 * @var RateLimiterServiceInterface
	 */
	private readonly RateLimiterServiceInterface $rateLimiter;

	/**
	 * The controller's injected services.
	 *
	 * @var GitHubIssuesControllerServices
	 */
	private readonly GitHubIssuesControllerServices $services;

	/**
	 * GitHubIssuesController constructor.
	 *
	 * @param IRequest $request Current HTTP request
	 * @param GitHubIssuesControllerServices $services The git hub issues controller services.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-3
	 */
	public function __construct(
		IRequest $request,
		GitHubIssuesControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->guards = $services->domain->guards;
		$this->validator = $services->domain->validator;
		$this->rateLimiter = $services->domain->rateLimiter;
		$this->readCache = $services->platform->cacheFactory->createDistributed('openregister_github_issues');
	}//end __construct()

	/**
	 * List GitHub issues for a repository.
	 *
	 * `GET /index.php/apps/openregister/api/github/issues?repo=<owner/repo>&state=open&sort=reactions-%2B1&per_page=30&labels=enhancement,feature`
	 *
	 * NoCSRFRequired: pure read with no side effects.
	 * NoAdminRequired: any authenticated NC user may browse the roadmap.
	 *
	 * @return JSONResponse
	 *
	 * @no-admin-idor-exempt Guarded downstream: GitHubGuards::enforceRepoAllowlist restricts the caller-supplied repo to the
	 *   admin-configured allowlist (plus feature-flag and rate-limit); takes no OpenRegister object id.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-3
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-5
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-7
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-9
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		$labelArray = $this->labelsParam(labels: (string)$this->request->getParam('labels', ''));
		$listing    = $this->listingParam();
		$guardError = $this->guards->runGuards(
			$this->readGuardPipeline(listing: $listing, labels: $labelArray)
		);
		if ($guardError !== null) {
			return $guardError;
		}

		$cacheKey = $this->buildReadCacheKey(listing: $listing, labels: $labelArray);

		return $this->cachedListing(cacheKey: $cacheKey) ?? $this->listFromGitHub(listing: $listing, labels: $labelArray);
	}//end index()

	/**
	 * The listing the read cache still holds, tagged as a hit, or null on a miss.
	 *
	 * @param string $cacheKey The read cache key.
	 *
	 * @return JSONResponse|null The cached response.
	 */
	private function cachedListing(string $cacheKey): ?JSONResponse {
		$cached = $this->readCache->get($cacheKey);
		if (is_array($cached) === true) {
			return $this->cacheTagged(data: $cached, cache: 'HIT');
		}

		return null;
	}//end cachedListing()

	/**
	 * The listing the request asks for: repo, state, sort and page size.
	 *
	 * @return GitHubIssueListing The listing.
	 */
	private function listingParam(): GitHubIssueListing {
		return new GitHubIssueListing(
			repo: (string)$this->request->getParam('repo', ''),
			state: (string)$this->request->getParam('state', 'open'),
			sort: (string)$this->request->getParam('sort', 'reactions-+1'),
			perPage: (int)$this->request->getParam('per_page', 30)
		);
	}//end listingParam()

	/**
	 * A JSON response that says whether the read cache answered it.
	 *
	 * @param array  $data  The body.
	 * @param string $cache HIT or MISS.
	 *
	 * @return JSONResponse The response.
	 */
	private function cacheTagged(array $data, string $cache): JSONResponse {
		$resp = new JSONResponse($data);
		$resp->addHeader('X-OpenRegister-GitHub-Cache', $cache);
		return $resp;
	}//end cacheTagged()

	/**
	 * The labels filter: the comma-separated names, trimmed, or null for none.
	 *
	 * @param string $labels The `labels` parameter.
	 *
	 * @return array|null
	 */
	private function labelsParam(string $labels): array|null {
		if ($labels === '') {
			return null;
		}

		return array_values(array_filter(array_map('trim', explode(',', $labels))));
	}//end labelsParam()

	/**
	 * Ask GitHub on a cache miss, and cache what it answers.
	 *
	 * @param GitHubIssueListing $listing The listing asked for.
	 * @param array|null         $labels  The labels filter.
	 *
	 * @return JSONResponse The issues, the miss rate limit, or the mapped GitHub failure.
	 */
	private function listFromGitHub(GitHubIssueListing $listing, array|null $labels): JSONResponse {
		$cacheKey = $this->buildReadCacheKey(listing: $listing, labels: $labels);

		// Cache-miss rate-limit (task 1.19) — only enforce when we're about to hit GitHub.
		$missRateLimit = $this->guards->enforceGetRateLimit(cacheKey: $cacheKey);
		if ($missRateLimit !== null) {
			return $missRateLimit;
		}

		try {
			$result = $this->services->domain->githubHandler->listIssues(
				selection: $this->issueSelection(listing: $listing, labels: $labels)
			);
		} catch (Exception $e) {
			return $this->mapHandlerException(exception: $e, isRead: true);
		}

		return $this->storedListing(cacheKey: $cacheKey, result: $result);
	}//end listFromGitHub()

	/**
	 * Keep a fresh listing in the read cache and answer it, tagged as a miss.
	 *
	 * @param string $cacheKey The read cache key.
	 * @param array  $result   The listing GitHub returned.
	 *
	 * @return JSONResponse The response.
	 */
	private function storedListing(string $cacheKey, array $result): JSONResponse {
		$this->readCache->set($cacheKey, $result, self::READ_CACHE_TTL);

		return $this->cacheTagged(data: $result, cache: 'MISS');
	}//end storedListing()

	/**
	 * The handler's selection for a listing: owner and repo split, labels added.
	 *
	 * @param GitHubIssueListing $listing The listing.
	 * @param array|null         $labels  The labels to filter on, null for none.
	 *
	 * @return GitHubIssueSelection The selection.
	 */
	private function issueSelection(GitHubIssueListing $listing, array|null $labels): GitHubIssueSelection {
		[$owner, $repoName] = explode('/', $listing->repo, 2);

		return new GitHubIssueSelection(
			owner: $owner,
			repo: $repoName,
			state: $listing->state,
			sort: $listing->sort,
			perPage: $listing->perPage,
			labels: $labels
		);
	}//end issueSelection()

	/**
	 * Submit a GitHub issue on behalf of the authenticated user.
	 *
	 * `POST /index.php/apps/openregister/api/github/issues` with JSON body
	 * `{repo, title, body, specRef?}` and a Nextcloud CSRF token (CSRF middleware is
	 * enforced — `#[NoCSRFRequired]` is intentionally NOT applied).
	 *
	 * Enforces per-user 60s rate limit and basic length validation; delegates the body
	 * shape (attribution prefix, specRef suffix + label) to `GitHubHandler::createIssue`.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-3
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-6
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-7
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-8
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-9
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		$user = $this->services->platform->session->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$uid        = $user->getUID();
		$draft      = $this->draftParam();
		$guardError = $this->guards->runGuards(
			$this->writeGuardPipeline(draft: $draft, uid: $uid)
		);
		if ($guardError !== null) {
			return $guardError;
		}

		return $this->submitDraft(draft: $draft, uid: $uid);
	}//end create()

	/**
	 * The issue the request submits: repo, title, body and spec reference.
	 *
	 * @return GitHubIssueDraft The draft.
	 */
	private function draftParam(): GitHubIssueDraft {
		return new GitHubIssueDraft(
			repo: (string)$this->request->getParam('repo', ''),
			title: (string)$this->request->getParam('title', ''),
			body: (string)$this->request->getParam('body', ''),
			specRef: $this->specRefParam()
		);
	}//end draftParam()

	/**
	 * The spec reference a submission names, or null for none.
	 *
	 * @return string|null
	 */
	private function specRefParam(): string|null {
		$specRefRaw = $this->request->getParam('specRef');
		if ($specRefRaw !== null && $specRefRaw !== '') {
			return (string)$specRefRaw;
		}

		return null;
	}//end specRefParam()

	/**
	 * Open the issue on GitHub and mark the caller's submission slot used.
	 *
	 * @param GitHubIssueDraft $draft The accepted submission.
	 * @param string           $uid   The submitting user.
	 *
	 * @return JSONResponse 201 with the issue, or the mapped GitHub failure.
	 */
	private function submitDraft(GitHubIssueDraft $draft, string $uid): JSONResponse {
		[$owner, $repoName] = explode('/', $draft->repo, 2);

		try {
			$result = $this->services->domain->githubHandler->createIssue(
				submission: new GitHubIssueSubmission(owner: $owner, repo: $repoName, userId: $uid, specRef: $draft->specRef),
				text: new GitHubIssueText(title: $draft->title, body: $draft->body)
			);
		} catch (Exception $e) {
			return $this->mapHandlerException(exception: $e, isRead: false);
		}

		$this->markSubmitted(uid: $uid);

		return new JSONResponse($result, Http::STATUS_CREATED);
	}//end submitDraft()

	/**
	 * Mark the user's submission rate-limit slot consumed; it records the time so Retry-After can be computed.
	 *
	 * @param string $uid The submitting user.
	 *
	 * @return void
	 */
	private function markSubmitted(string $uid): void {
		$this->rateLimiter->markFixedWindow(
			bucketKey: 'feature_submission:' . $uid,
			windowSeconds: self::SUBMIT_RATE_LIMIT_TTL
		);
	}//end markSubmitted()

	/**
	 * Build the ordered guard pipeline for the GET (read) path. Extracted from `index()` so the
	 * inline closures do not inflate that method's cyclomatic complexity past PHPMD's threshold.
	 *
	 * @param GitHubIssueListing $listing Caller-supplied repository slug, state, sort key and page size.
	 * @param array<string>|null $labels Parsed label filter, or null when absent.
	 *
	 * @return array<callable(): ?JSONResponse> Ordered guard closures.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-5
	 */
	private function readGuardPipeline(GitHubIssueListing $listing, ?array $labels): array {
		return [
			fn () => $this->guards->enforceFeatureFlag(),
			fn () => $this->validator->validateRepoFormat(repo: $listing->repo),
			fn () => $this->guards->enforceRepoAllowlist(repo: $listing->repo, isRead: true),
			fn () => $this->validator->validatePerPage(perPage: $listing->perPage),
			fn () => $this->validator->validateSort(sort: $listing->sort),
			fn () => $this->validator->validateLabels(labels: $labels),
		];
	}//end readGuardPipeline()

	/**
	 * Build the ordered guard pipeline for the POST (write) path. Extracted from `create()` so the
	 * inline closures do not inflate that method's cyclomatic / NPath complexity past PHPMD's
	 * thresholds.
	 *
	 * @param GitHubIssueDraft $draft Caller-supplied repository slug, title, body and capability slug.
	 * @param string $uid Submitting user's UID (for the per-user rate-limit bucket).
	 *
	 * @return array<callable(): ?JSONResponse> Ordered guard closures.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-6
	 */
	private function writeGuardPipeline(GitHubIssueDraft $draft, string $uid): array {
		return [
			fn () => $this->guards->enforceFeatureFlag(),
			fn () => $this->validator->validateRepoFormat(repo: $draft->repo),
			fn () => $this->guards->enforceRepoAllowlist(repo: $draft->repo, isRead: false),
			fn () => $this->validator->validateTitleLength(title: $draft->title),
			fn () => $this->validator->validateBodyLength(body: $draft->body),
			fn () => $this->validator->validateSpecRef(specRef: $draft->specRef),
			fn () => $this->enforceRateLimiterOperational(),
			fn () => $this->enforceSubmitRateLimit(uid: $uid),
		];
	}//end writeGuardPipeline()

	/**
	 * Fail closed when no cache backend is available (task 1.18). On a cache-less instance the
	 * rate limiters silently never fire, so both endpoints reject with HTTP 503
	 * `rate_limiter_unavailable` rather than running unbounded.
	 *
	 * @return JSONResponse|null Null when a cache backend is available, 503 otherwise.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-18
	 */
	private function enforceRateLimiterOperational(): ?JSONResponse {
		if ($this->rateLimiter->isOperational() === true) {
			return null;
		}

		return new JSONResponse(['error' => 'rate_limiter_unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
	}//end enforceRateLimiterOperational()

	/**
	 * Enforce the per-user 1/60s submission rate limit (tasks 1.6 + 1.18). Returns null when the
	 * user is within their budget, or a 429 JSONResponse with `Retry-After` header when they are
	 * currently rate-limited.
	 *
	 * @param string $uid Submitting user's UID.
	 *
	 * @return JSONResponse|null Null on success, 429 with structured error_code + retry_after.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-6
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-18
	 */
	private function enforceSubmitRateLimit(string $uid): ?JSONResponse {
		$retryAfter = $this->rateLimiter->checkFixedWindow(
			bucketKey: 'feature_submission:' . $uid,
			windowSeconds: self::SUBMIT_RATE_LIMIT_TTL
		);
		if ($retryAfter === null) {
			return null;
		}

		$response = new JSONResponse(
			['error' => 'rate_limited', 'retry_after' => $retryAfter],
			Http::STATUS_TOO_MANY_REQUESTS
		);
		$response->addHeader('Retry-After', (string)$retryAfter);
		return $response;
	}//end enforceSubmitRateLimit()

	/**
	 * Build the read cache key. Includes the (sorted) label list so different filter
	 * combinations do not collide on the same cache slot. The cache namespace is already
	 * scoped to `openregister_github_issues` by the factory.
	 *
	 * @param GitHubIssueListing $listing Validated repository slug, state filter, sort key and page size
	 * @param array<string>|null $labels Optional label filter
	 *
	 * @return string Cache key (no PII, no token, no user identifier)
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-5
	 */
	private function buildReadCacheKey(GitHubIssueListing $listing, ?array $labels): string {
		$key = 'list:' . $listing->repo . ':' . $listing->state . ':' . $listing->sort . ':' . $listing->perPage;
		if (is_array($labels) === true && count($labels) > 0) {
			$sorted = $labels;
			sort($sorted);
			$key .= ':' . implode(',', $sorted);
		}

		return $key;
	}//end buildReadCacheKey()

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
	private function mapHandlerException(Exception $exception, bool $isRead): JSONResponse {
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
	}//end mapHandlerException()

	/**
	 * Log a GitHub failure that is neither a missing token nor a rate limit, and answer 502.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return JSONResponse The 502 response.
	 */
	private function proxyError(Exception $exception): JSONResponse {
		$this->services->platform->session->logger->error(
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
