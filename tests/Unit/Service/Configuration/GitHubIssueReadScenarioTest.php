<?php

/**
 * Scenario tests for how the GitHub handler reads, filters and orders issues.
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

use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection;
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

/**
 * The read scenarios, asserted on the requests made to GitHub and on the merged items.
 */
#[CoversClass(\OCA\OpenRegister\Service\Configuration\GitHubHandler::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubHandlerFactory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubIssues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\GitHubTokens::class)]
class GitHubIssueReadScenarioTest extends TestCase {

	/**
	 * The requests the client was asked to make.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $requests = [];

	/**
	 * One issue as GitHub returns it.
	 *
	 * @param int    $number    The issue number.
	 * @param int    $reactions The total reaction count.
	 * @param string $label     The label name.
	 *
	 * @return array<string, mixed>
	 */
	private static function issue(int $number, int $reactions, string $label): array {
		return [
			'number'     => $number,
			'title'      => 'Issue ' . $number,
			'body'       => 'Body ' . $number,
			'html_url'   => 'https://github.com/ConductionNL/openregister/issues/' . $number,
			'user'       => ['login' => 'alice', 'avatar_url' => 'https://avatars.example/alice'],
			'reactions'  => ['total_count' => $reactions, '+1' => $reactions],
			'created_at' => '2026-01-01T00:00:00Z',
			'updated_at' => '2026-01-02T00:00:00Z',
			'labels'     => [['name' => $label, 'color' => 'ededed']],
		];
	}//end issue()

	/**
	 * Read issues for the labels, GitHub answering from its per-label pages.
	 *
	 * @param array<int, string> $labels  The labels asked for.
	 * @param int                $perPage The page size.
	 * @param string             $token   The app-level token.
	 *
	 * @return array<string, mixed> The handler's answer.
	 */
	private function read(array $labels, int $perPage = 30, string $token = 'pat-secret'): array {
		$this->requests = [];
		$pages          = [
			'enhancement' => [self::issue(1, 2, 'enhancement'), self::issue(3, 9, 'enhancement'), self::issue(4, 5, 'enhancement')],
			'feature'     => [self::issue(3, 9, 'feature'), self::issue(2, 7, 'feature')],
		];

		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			function (string $verb, string $url, array $options = []) use ($pages): IResponse {
				$this->requests[] = $options;
				$response = $this->createMock(IResponse::class);
				$response->method('getBody')->willReturn((string)json_encode($pages[(string)($options['query']['labels'] ?? 'enhancement')]));
				return $response;
			}
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($token);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));

		$githubLogger = $this->createMock(LoggerInterface::class);
		$handler = (new GitHubHandlerFactory(client: $client, logger: $githubLogger))->build(
			tokens: new GitHubTokens(
				client: $client,
				appConfig: $appConfig,
				config: $this->createMock(IConfig::class),
				logger: $githubLogger
			),
			cacheFactory: $cacheFactory,
			attributionFormatter: $this->createMock(AttributionFormatter::class)
		);

		return $handler->listIssues(selection: new GitHubIssueSelection(owner: 'ConductionNL', repo: 'openregister', perPage: $perPage, labels: $labels));
	}//end read()

	/**
	 * Two labels make two requests; the answer holds each issue once, most reactions first, cut to the page size.
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-label-filter-returns-or-matched-issues
	 * @e2e github-issue-proxy::label-filter-returns-or-matched-issues
	 *
	 * @return void
	 */
	public function testLabelFilterReturnsOrMatchedIssues(): void {
		$answer = $this->read(labels: ['enhancement', 'feature'], perPage: 3);

		$this->assertSame(['enhancement', 'feature'], array_column(array_column($this->requests, 'query'), 'labels'));
		$this->assertSame([3, 2, 4], array_column($answer['items'], 'number'));
		$this->assertSame([9, 7, 5], array_map(static fn (array $item): int => $item['reactions']['total_count'], $answer['items']));
	}//end testLabelFilterReturnsOrMatchedIssues()

	/**
	 * One label makes one request carrying that label, and only that label's issues come back.
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-single-label-filter
	 * @e2e github-issue-proxy::single-label-filter
	 *
	 * @return void
	 */
	public function testSingleLabelFilter(): void {
		$answer = $this->read(labels: ['enhancement']);

		$this->assertCount(1, $this->requests);
		$this->assertSame('enhancement', $this->requests[0]['query']['labels']);
		foreach ($answer['items'] as $item) {
			$this->assertSame('enhancement', $item['labels'][0]['name']);
		}
	}//end testSingleLabelFilter()

	/**
	 * Open issues are asked for sorted by reactions descending, and every item carries the listed fields.
	 *
	 * Not mapped to the spec's "successful fetch" scenario: it also demands a `total`, which the proxy does not return.
	 *
	 * @return void
	 */
	public function testSuccessfulFetchOfOpenIssuesWithoutALabelFilter(): void {
		$answer = $this->read(labels: []);

		$this->assertSame('open', $this->requests[0]['query']['state']);
		$this->assertSame('reactions-+1', $this->requests[0]['query']['sort']);
		$this->assertSame('desc', $this->requests[0]['query']['direction']);
		$first = $answer['items'][1];
		$this->assertSame(3, $first['number']);
		$this->assertSame(['number', 'title', 'body', 'html_url', 'user', 'reactions', 'created_at', 'updated_at', 'labels'], array_keys($first));
		$this->assertSame(['login' => 'alice', 'avatar_url' => 'https://avatars.example/alice'], $first['user']);
		$this->assertSame(['total_count' => 9, '+1' => 9], $first['reactions']);
		$this->assertSame([['name' => 'enhancement', 'color' => 'ededed']], $first['labels']);
	}//end testSuccessfulFetchOfOpenIssuesWithoutALabelFilter()

	/**
	 * The outbound request carries the token as a Bearer header and the answer holds the token nowhere.
	 *
	 * @spec openspec/specs/github-issue-proxy/spec.md#scenario-pat-present-for-read
	 * @e2e github-issue-proxy::pat-present-for-read
	 *
	 * @return void
	 */
	public function testPatPresentForRead(): void {
		$answer = $this->read(labels: [], token: 'pat-secret');

		$this->assertSame('Bearer pat-secret', $this->requests[0]['headers']['Authorization']);
		$this->assertStringNotContainsString('pat-secret', (string)json_encode($answer));
	}//end testPatPresentForRead()
}//end class
