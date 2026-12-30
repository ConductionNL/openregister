<?php

/**
 * The submit side of the GitHub issues API: guard the draft, open the issue, mark the slot used.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-6
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers `POST /api/github/issues` once the caller is known.
 *
 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-6
 */
final class GitHubIssueSubmitter {
	/**
	 * Per-user submission rate-limit window, in seconds (design D21).
	 */
	private const SUBMIT_RATE_LIMIT_TTL = 60;

	/**
	 * The failure mapper for the GitHub handler's exceptions.
	 *
	 * @var GitHubFailureResponses
	 */
	private readonly GitHubFailureResponses $failures;

	/**
	 * Bind the domain services.
	 *
	 * @param GitHubIssuesDomain   $domain   The domain bundle (handler, guards, validator, rate limiter).
	 * @param GitHubIssuesPlatform $platform The platform bundle (supplies the logger).
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-6
	 */
	public function __construct(
		private readonly GitHubIssuesDomain $domain,
		GitHubIssuesPlatform $platform,
	) {
		$this->failures = new GitHubFailureResponses(logger: $platform->session->logger);
	}//end __construct()

	/**
	 * Guard the draft the request carries and open the issue.
	 *
	 * @param IRequest $request The submit request.
	 * @param string   $uid     The submitting user.
	 *
	 * @return JSONResponse The refused guard, 201 with the issue, or the mapped GitHub failure.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-6
	 */
	public function submit(IRequest $request, string $uid): JSONResponse {
		$draft      = $this->draftOf(request: $request);
		$guardError = $this->domain->guards->runGuards($this->guardPipeline(draft: $draft, uid: $uid));
		if ($guardError !== null) {
			return $guardError;
		}

		return $this->openIssue(draft: $draft, uid: $uid);
	}//end submit()

	/**
	 * The issue the request submits: repo, title, body and spec reference.
	 *
	 * @param IRequest $request The submit request.
	 *
	 * @return GitHubIssueDraft The draft.
	 */
	private function draftOf(IRequest $request): GitHubIssueDraft {
		$specRef    = null;
		$specRefRaw = $request->getParam('specRef');
		if ($specRefRaw !== null && $specRefRaw !== '') {
			$specRef = (string)$specRefRaw;
		}

		return new GitHubIssueDraft(
			repo: (string)$request->getParam('repo', ''),
			title: (string)$request->getParam('title', ''),
			body: (string)$request->getParam('body', ''),
			specRef: $specRef
		);
	}//end draftOf()

	/**
	 * Open the issue on GitHub and mark the caller's submission slot used.
	 *
	 * @param GitHubIssueDraft $draft The accepted submission.
	 * @param string           $uid   The submitting user.
	 *
	 * @return JSONResponse 201 with the issue, or the mapped GitHub failure.
	 */
	private function openIssue(GitHubIssueDraft $draft, string $uid): JSONResponse {
		try {
			$result = $this->createdIssue(draft: $draft, uid: $uid);
		} catch (Exception $e) {
			return $this->failures->map(exception: $e, isRead: false);
		}

		$this->markSubmitted(uid: $uid);

		return new JSONResponse($result, Http::STATUS_CREATED);
	}//end openIssue()

	/**
	 * Start the user's submission window, so the next submit within it is refused.
	 *
	 * @param string $uid The submitting user's id.
	 *
	 * @return void
	 */
	private function markSubmitted(string $uid): void {
		$this->domain->rateLimiter->markFixedWindow(
			bucketKey: 'feature_submission:' . $uid,
			windowSeconds: self::SUBMIT_RATE_LIMIT_TTL
		);
	}//end markSubmitted()

	/**
	 * Open the issue on GitHub in the draft's repository.
	 *
	 * @param GitHubIssueDraft $draft The repository slug (`owner/repo`), title, body and capability slug.
	 * @param string           $uid   The submitting user.
	 *
	 * @return array<string, mixed> The created issue.
	 *
	 * @throws Exception When GitHub refuses or cannot be reached.
	 */
	private function createdIssue(GitHubIssueDraft $draft, string $uid): array {
		[$owner, $repoName] = explode('/', $draft->repo, 2);

		return $this->domain->githubHandler->createIssue(
			submission: new GitHubIssueSubmission(owner: $owner, repo: $repoName, userId: $uid, specRef: $draft->specRef),
			text: new GitHubIssueText(title: $draft->title, body: $draft->body)
		);
	}//end createdIssue()

	/**
	 * The ordered guard pipeline for the submit path.
	 *
	 * @param GitHubIssueDraft $draft Caller-supplied repository slug, title, body and capability slug.
	 * @param string           $uid   Submitting user's UID (for the per-user rate-limit bucket).
	 *
	 * @return array<callable(): ?JSONResponse> Ordered guard closures.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-6
	 */
	private function guardPipeline(GitHubIssueDraft $draft, string $uid): array {
		$guards    = $this->domain->guards;
		$validator = $this->domain->validator;

		return [
			fn () => $guards->enforceFeatureFlag(),
			fn () => $validator->validateRepoFormat(repo: $draft->repo),
			fn () => $guards->enforceRepoAllowlist(repo: $draft->repo, isRead: false),
			fn () => $validator->validateTitleLength(title: $draft->title),
			fn () => $validator->validateBodyLength(body: $draft->body),
			fn () => $validator->validateSpecRef(specRef: $draft->specRef),
			fn () => $this->enforceRateLimiterOperational(),
			fn () => $this->enforceSubmitRateLimit(uid: $uid),
		];
	}//end guardPipeline()

	/**
	 * Fail closed when no cache backend is available: the rate limiters would never fire.
	 *
	 * @return JSONResponse|null Null when a cache backend is available, 503 otherwise.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-18
	 */
	private function enforceRateLimiterOperational(): ?JSONResponse {
		if ($this->domain->rateLimiter->isOperational() === true) {
			return null;
		}

		return new JSONResponse(['error' => 'rate_limiter_unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
	}//end enforceRateLimiterOperational()

	/**
	 * Enforce the per-user 1/60s submission rate limit.
	 *
	 * @param string $uid Submitting user's UID.
	 *
	 * @return JSONResponse|null Null within budget, 429 with `Retry-After` when rate-limited.
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-6
	 */
	private function enforceSubmitRateLimit(string $uid): ?JSONResponse {
		$retryAfter = $this->domain->rateLimiter->checkFixedWindow(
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
}//end class
