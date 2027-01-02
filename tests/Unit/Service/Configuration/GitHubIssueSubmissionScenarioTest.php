<?php

/**
 * Scenario tests for what the GitHub handler sends when a user submits an issue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText;
use OCA\OpenRegister\Service\Configuration\AttributionFormatter;
use OCA\OpenRegister\Service\Configuration\GitHubHandler;
use OCA\OpenRegister\Service\Configuration\GitHubHandlerFactory;
use OCA\OpenRegister\Service\Configuration\GitHubTokens;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Each submission scenario, asserted on the request the handler hands to GitHub.
 */
#[CoversClass(\OCA\OpenRegister\Service\Configuration\GitHubHandler::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubHandlerFactory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubIssues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubTokens::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubConfigDetails::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubIssueCreator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubIssueDelivery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubIssueReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubPublisher::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubRepositoryReader::class)]
class GitHubIssueSubmissionScenarioTest extends TestCase {

	/**
	 * The requests the client was asked to make.
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $requests = [];

	/**
	 * The info-level log messages and their context.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $infos = [];

	/**
	 * Submit an issue through a handler holding the given tokens.
	 *
	 * @param string      $userToken The submitting user's own token, or empty.
	 * @param string      $appToken  The app-level token, or empty.
	 * @param string|null $specRef   The capability slug, or null.
	 *
	 * @return array<string, mixed> What createIssue returned.
	 */
	private function submit(string $userToken, string $appToken, ?string $specRef): array {
		$this->requests = [];
		$this->infos    = [];

		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			function (string $verb, string $url, array $options = []): IResponse {
				$this->requests[] = [$verb, $url, $options];
				$response = $this->createMock(IResponse::class);
				$response->method('getStatusCode')->willReturn(201);
				$response->method('getBody')->willReturn('{"number":42,"html_url":"https://github.com/o/r/issues/42","state":"open"}');
				return $response;
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($appToken);
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn($userToken);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$attribution = $this->createMock(AttributionFormatter::class);
		$attribution->method('format')->willReturn("> Submitted by **Alice** via https://cloud.example.org\n\n---\n\n");
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->infos[] = [(string)$message, $context];
			}
		);

		$handler = (new GitHubHandlerFactory(client: $client, logger: $logger))->build(
			tokens: new GitHubTokens(
				client: $client,
				appConfig: $appConfig,
				config: $config,
				logger: $logger
			),
			cacheFactory: $cacheFactory,
			attributionFormatter: $attribution
		);

		return $handler->createIssue(
			new GitHubIssueSubmission(owner: 'ConductionNL', repo: 'openregister', userId: 'alice', specRef: $specRef),
			new GitHubIssueText(title: 'A title', body: 'A valid body.')
		);
	}//end submit()

	/**
	 * The body of the one request GitHub received.
	 *
	 * @return array<string, mixed>
	 */
	private function sentPayload(): array {
		$this->assertCount(1, $this->requests);
		return json_decode($this->requests[0][2]['body'], true);
	}//end sentPayload()

	/**
	 * A named capability ends the body with the Related capability footer and labels the issue.
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-specref-provided
	 * @e2e github-issue-proxy::specref-provided
	 *
	 * @return void
	 */
	public function testSpecRefProvided(): void {
		$this->submit(userToken: 'user-pat', appToken: '', specRef: 'catalog-management');
		$payload = $this->sentPayload();

		$this->assertStringEndsWith("\n\n---\nRelated capability: `catalog-management`\n", $payload['body']);
		$this->assertSame(['specRef:catalog-management'], $payload['labels']);
	}//end testSpecRefProvided()

	/**
	 * Without a capability the body is the user's own, with no footer and no label.
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-specref-omitted
	 * @e2e github-issue-proxy::specref-omitted
	 *
	 * @return void
	 */
	public function testSpecRefOmitted(): void {
		$this->submit(userToken: 'user-pat', appToken: '', specRef: null);
		$payload = $this->sentPayload();

		$this->assertSame('A valid body.', $payload['body']);
		$this->assertStringNotContainsString('Related capability', $payload['body']);
		$this->assertArrayNotHasKey('labels', $payload);
	}//end testSpecRefOmitted()

	/**
	 * The user's own token is sent and the body goes out verbatim.
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-user-pat-present
	 * @e2e github-issue-proxy::user-pat-present
	 *
	 * @return void
	 */
	public function testUserPatPresent(): void {
		$this->submit(userToken: 'user-pat', appToken: 'app-pat', specRef: null);

		$this->assertSame('Bearer user-pat', $this->requests[0][2]['headers']['Authorization']);
		$this->assertSame('A valid body.', $this->sentPayload()['body']);
		$this->assertStringNotContainsString('Submitted by', $this->sentPayload()['body']);
	}//end testUserPatPresent()

	/**
	 * Without a user token the app token is sent and the body starts with the attribution prefix.
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-user-pat-absent-server-pat-present
	 * @e2e github-issue-proxy::user-pat-absent-server-pat-present
	 *
	 * @return void
	 */
	public function testUserPatAbsentServerPatPresent(): void {
		$this->submit(userToken: '', appToken: 'app-pat', specRef: null);

		$this->assertSame('Bearer app-pat', $this->requests[0][2]['headers']['Authorization']);
		$this->assertSame("> Submitted by **Alice** via https://cloud.example.org\n\n---\n\nA valid body.", $this->sentPayload()['body']);
	}//end testUserPatAbsentServerPatPresent()

	/**
	 * With no token at all the submission stops as github_pat_not_configured and nothing goes out.
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-both-pats-absent
	 * @e2e github-issue-proxy::both-pats-absent
	 *
	 * @return void
	 */
	public function testBothPatsAbsent(): void {
		try {
			$this->submit(userToken: '', appToken: '', specRef: null);
			$this->fail('A submission without any token must be refused.');
		} catch (RuntimeException $refused) {
			$this->assertSame('github_pat_not_configured', $refused->getMessage());
		}

		$this->assertSame([], $this->requests);
	}//end testBothPatsAbsent()

	/**
	 * A success returns number, url, state and the capability.
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-success-payload-shape
	 * @e2e github-issue-proxy::success-payload-shape
	 *
	 * @return void
	 */
	public function testSuccessPayloadShape(): void {
		$created = $this->submit(userToken: 'user-pat', appToken: '', specRef: 'catalog-management');

		$this->assertSame(42, $created['number']);
		$this->assertSame('https://github.com/o/r/issues/42', $created['html_url']);
		$this->assertSame('open', $created['state']);
		$this->assertSame('catalog-management', $created['specRef']);
	}//end testSuccessPayloadShape()

	/**
	 * A server-token submission logs one info entry with the issue and no token; a user-token one logs nothing.
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-successful-server-pat-submission-emits-audit-entry
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-user-pat-submission-does-not-emit-server-side-audit-entry
	 * @e2e github-issue-proxy::successful-server-pat-submission-emits-audit-entry
	 * @e2e github-issue-proxy::user-pat-submission-does-not-emit-server-side-audit-entry
	 *
	 * @return void
	 */
	public function testOnlyAServerPatSubmissionIsAudited(): void {
		$this->submit(userToken: '', appToken: 'app-pat', specRef: null);
		$audited = array_values(array_filter($this->infos, static fn (array $entry): bool => ($entry[1]['issue_number'] ?? null) === 42));
		$this->assertCount(1, $audited);
		$this->assertSame('alice', $audited[0][1]['user_id']);
		$this->assertSame('ConductionNL/openregister', $audited[0][1]['repo']);
		$this->assertStringNotContainsString('app-pat', json_encode($audited));
		$this->assertStringNotContainsString('A valid body', json_encode($audited));

		$this->submit(userToken: 'user-pat', appToken: 'app-pat', specRef: null);
		$this->assertSame([], array_filter($this->infos, static fn (array $entry): bool => ($entry[1]['issue_number'] ?? null) === 42));
	}//end testOnlyAServerPatSubmissionIsAudited()
}//end class
