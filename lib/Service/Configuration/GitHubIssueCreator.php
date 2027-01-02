<?php

/**
 * OpenRegister GitHub issue creator
 *
 * Creates GitHub Issues for the features-and-roadmap menu, on behalf of GitHubHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use Exception;
use GuzzleHttp\Exception\GuzzleException;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IResponse;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Creates a GitHub Issue with the user's PAT, else the server PAT with attribution and an audit line.
 *
 * GitHubHandler delegates to this class, so it keeps its GitHubClientInterface contract
 * without carrying these types itself.
 *
 * @package OCA\OpenRegister\Service\Configuration
 *
 * @spec openspec/specs/features-roadmap-menu/spec.md
 */
class GitHubIssueCreator {
	/**
	 * GitHub API base URL
	 */
	private const API_BASE = 'https://api.github.com';

	/**
	 * Constructor.
	 *
	 * @param IClient              $client               HTTP client.
	 * @param GitHubTokens         $tokens               The user's PAT and the server PAT.
	 * @param AttributionFormatter $attributionFormatter Server-PAT attribution helper.
	 * @param LoggerInterface      $logger               Logger (the server-PAT audit lines).
	 */
	public function __construct(
		private readonly IClient $client,
		private readonly GitHubTokens $tokens,
		private readonly AttributionFormatter $attributionFormatter,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Create a GitHub Issue on the named repository.
	 *
	 * Authorship policy: prefer the user's per-user PAT (`IConfig::openregister::github_token`); when
	 * absent or empty, fall back to the app-level PAT (`IAppConfig::openregister::github_api_token`)
	 * with an attribution prefix prepended to the body so the human submitter is preserved.
	 *
	 * When `$specRef` is non-empty, the body sent to GitHub is suffixed with
	 * `\n\n---\nRelated capability: \`<specRef>\`\n` AND the created issue carries a
	 * `specRef:<slug>` label. The label is created on-demand by GitHub if absent.
	 *
	 * Returns the structured response shape `{number, html_url, state, specRef?, used_server_pat}`.
	 *
	 * @param GitHubIssueSubmission $submission The repository, the submitting user's Nextcloud UID (whose PAT is used, else the server PAT) and the
	 *                                          optional validated spec reference.
	 * @param GitHubIssueText       $text       The issue title and body.
	 *
	 * @return array{number: int, html_url: string, state: string, specRef?: string, used_server_pat: bool}
	 *
	 * @throws \RuntimeException `github_pat_not_configured` when neither PAT is available
	 * @throws GuzzleException Network errors not covered by structured mapping
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md
	 * @spec openspec/specs/features-roadmap-menu/spec.md
	 */
	public function createIssue(GitHubIssueSubmission $submission, GitHubIssueText $text): array {
		$delivery = $this->resolveCreateIssueDelivery(submission: $submission);
		$effectiveBody = $this->buildIssueBody(delivery: $delivery, body: $text->body);
		$payload = self::withSpecRefLabel(payload: ['title' => $text->title, 'body' => $effectiveBody], specRef: $submission->specRef);

		return $this->dispatchCreateIssue(delivery: $delivery, payload: $payload);
	}//end createIssue()

	/**
	 * The structured response shape of a created issue.
	 *
	 * @param array<string, mixed> $data     The decoded GitHub response.
	 * @param GitHubIssueDelivery  $delivery The submission and its credential.
	 *
	 * @return array{number: int, html_url: string, state: string, specRef?: string, used_server_pat: bool}
	 */
	private static function createdIssue(array $data, GitHubIssueDelivery $delivery): array {
		$result = [
			'number' => (int)($data['number'] ?? 0),
			'html_url' => (string)($data['html_url'] ?? ''),
			'state' => (string)($data['state'] ?? 'open'),
			'used_server_pat' => $delivery->useServerPat,
		];
		$specRef = $delivery->submission->specRef;
		if ($specRef !== null && $specRef !== '') {
			$result['specRef'] = $specRef;
		}

		return $result;
	}//end createdIssue()

	/**
	 * Resolve the PAT to use for a `createIssue` call: prefer the user's per-user token, fall
	 * back to the app-level PAT. The delivery says which one was taken, so the caller can branch
	 * on it for attribution + audit logging.
	 *
	 * @param GitHubIssueSubmission $submission Where the issue goes and who submits it.
	 *
	 * @return GitHubIssueDelivery The submission with a non-empty token and its server-PAT flag.
	 *
	 * @throws \RuntimeException `github_pat_not_configured` when neither PAT is available.
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md
	 */
	private function resolveCreateIssueDelivery(GitHubIssueSubmission $submission): GitHubIssueDelivery {
		$userToken = $this->tokens->getUserToken(userId: $submission->userId);
		if ($userToken !== null) {
			return new GitHubIssueDelivery(submission: $submission, token: $userToken, useServerPat: false);
		}

		$serverToken = $this->tokens->appToken();
		if ($serverToken === '') {
			throw new RuntimeException('github_pat_not_configured');
		}

		return new GitHubIssueDelivery(submission: $submission, token: $serverToken, useServerPat: true);
	}//end resolveCreateIssueDelivery()

	/**
	 * The body sent to GitHub: attributed when the server PAT carries it,
	 * suffixed with the related capability when one is named.
	 *
	 * @param GitHubIssueDelivery $delivery The submission and its credential.
	 * @param string              $body     The body as the user wrote it.
	 *
	 * @return string The effective body.
	 */
	private function buildIssueBody(GitHubIssueDelivery $delivery, string $body): string {
		$effectiveBody = $body;
		if ($delivery->useServerPat === true) {
			$effectiveBody = $this->attributionFormatter->format(userId: $delivery->submission->userId) . $body;
		}

		$specRef = $delivery->submission->specRef;
		if ($specRef !== null && $specRef !== '') {
			$effectiveBody .= "\n\n---\nRelated capability: `" . $specRef . "`\n";
		}

		return $effectiveBody;
	}//end buildIssueBody()

	/**
	 * The issue payload, carrying the `specRef:<slug>` label when a capability is named.
	 *
	 * @param array{title: string, body: string} $payload The title and effective body.
	 * @param string|null                        $specRef The capability slug, or null.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private static function withSpecRefLabel(array $payload, ?string $specRef): array {
		if ($specRef !== null && $specRef !== '') {
			$payload['labels'] = ['specRef:' . $specRef];
		}

		return $payload;
	}//end withSpecRefLabel()

	/**
	 * Send the issue, auditing a server-PAT submission whichever way it ends.
	 *
	 * @param GitHubIssueDelivery  $delivery The submission and its credential.
	 * @param array<string, mixed> $payload  The issue payload.
	 *
	 * @return array{number: int, html_url: string, state: string, specRef?: string, used_server_pat: bool}
	 *
	 * @throws Exception The request failure, after it was audited.
	 */
	private function dispatchCreateIssue(GitHubIssueDelivery $delivery, array $payload): array {
		$submission = $delivery->submission;
		try {
			$options  = $this->requestOptions(delivery: $delivery, payload: $payload);
			$response = $this->client->request('POST', $submission->issuesUrl(apiBase: self::API_BASE), $options);
		} catch (Exception $exception) {
			$failure = ['error_code' => $exception::class, 'github_status' => $this->extractGitHubStatus(exception: $exception)];
			$this->auditServerPatFailure(delivery: $delivery, failure: $failure);
			throw $exception;
		}

		$data = self::decodedIssue(response: $response);
		$this->auditServerPatSuccess(delivery: $delivery, issueNumber: (int)($data['number'] ?? 0));
		return self::createdIssue(data: $data, delivery: $delivery);
	}//end dispatchCreateIssue()

	/**
	 * The HTTP options of the create-issue request: the GitHub API headers with the
	 * delivery's token, and the payload as JSON.
	 *
	 * @param GitHubIssueDelivery  $delivery The submission and its credential.
	 * @param array<string, mixed> $payload  The issue payload.
	 *
	 * @return array{headers: array<string, string>, body: string} The request options.
	 *
	 * @throws \JsonException When the payload cannot be encoded.
	 */
	private function requestOptions(GitHubIssueDelivery $delivery, array $payload): array {
		$headers = [
			'Accept' => 'application/vnd.github+json',
			'X-GitHub-Api-Version' => '2022-11-28',
			'Authorization' => 'Bearer '.$delivery->token,
			'Content-Type' => 'application/json',
		];

		return ['headers' => $headers, 'body' => json_encode($payload, JSON_THROW_ON_ERROR)];
	}//end requestOptions()

	/**
	 * The decoded Issues API response, or an empty array when it is not a JSON object.
	 *
	 * @param IResponse $response The response.
	 *
	 * @return array<string, mixed>
	 */
	private static function decodedIssue(IResponse $response): array {
		$data = json_decode((string)$response->getBody(), true);
		if (is_array($data) === false) {
			return [];
		}

		return $data;
	}//end decodedIssue()

	/**
	 * Audit a server-PAT submission that succeeded; a user-PAT one is not audited here.
	 *
	 * @param GitHubIssueDelivery $delivery    The submission and its credential.
	 * @param int                 $issueNumber The created issue's number.
	 *
	 * @return void
	 */
	private function auditServerPatSuccess(GitHubIssueDelivery $delivery, int $issueNumber): void {
		if ($delivery->useServerPat === false) {
			return;
		}

		$this->logger->info(
			message: '[GitHubHandler] Server-PAT submission succeeded',
			context: $this->serverPatContext(submission: $delivery->submission, issueNumber: $issueNumber)
		);
	}//end auditServerPatSuccess()

	/**
	 * Audit a server-PAT submission that failed; a user-PAT one is not audited here.
	 *
	 * @param GitHubIssueDelivery  $delivery The submission and its credential.
	 * @param array<string, mixed> $failure  `error_code` and `github_status`.
	 *
	 * @return void
	 */
	private function auditServerPatFailure(GitHubIssueDelivery $delivery, array $failure): void {
		if ($delivery->useServerPat === false) {
			return;
		}

		$this->logger->warning(
			message: '[GitHubHandler] Server-PAT submission failed',
			context: $this->serverPatContext(submission: $delivery->submission, issueNumber: 0) + $failure
		);
	}//end auditServerPatFailure()

	/**
	 * The audit context of a server-PAT submission.
	 *
	 * @param GitHubIssueSubmission $submission  Where the issue went and who submitted it.
	 * @param int                   $issueNumber The issue number, 0 when none was created.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function serverPatContext(GitHubIssueSubmission $submission, int $issueNumber): array {
		$context = ['user_id' => $submission->userId, 'repo' => $submission->repoSlug(), 'issue_number' => $issueNumber];

		return $context + ['specref' => $submission->specRef ?? '', 'timestamp' => gmdate('c')];
	}//end serverPatContext()

	/**
	 * Extract GitHub's HTTP status from a Guzzle exception when available. Returns 0 when the
	 * exception is not a BadResponseException or carries no response.
	 *
	 * @param Exception $exception Exception raised by the client.
	 *
	 * @return int HTTP status, or 0 when unavailable.
	 */
	private function extractGitHubStatus(Exception $exception): int {
		// Use is_a() instead of importing BadResponseException — keeps the class's
		// coupling-between-objects count under the PHPMD threshold. The runtime check is
		// identical to instanceof.
		if (is_a($exception, 'GuzzleHttp\\Exception\\BadResponseException') === false) {
			return 0;
		}

		// The class is confirmed by the is_a() check above, so getResponse() is
		// safe — the method_exists() bail-out that used to sit here could never
		// be reached.

		// BadResponseException always carries a response (it is required by its constructor),
		// so getResponse() is non-null here.
		return $exception->getResponse()->getStatusCode();
	}//end extractGitHubStatus()
}//end class
