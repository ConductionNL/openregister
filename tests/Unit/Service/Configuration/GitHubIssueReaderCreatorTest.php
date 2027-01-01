<?php

/**
 * Direct tests of GitHubIssueReader and GitHubIssueCreator, the issue parts of GitHubHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText;
use OCA\OpenRegister\Service\Configuration\AttributionFormatter;
use OCA\OpenRegister\Service\Configuration\GitHubIssueCreator;
use OCA\OpenRegister\Service\Configuration\GitHubIssueReader;
use OCA\OpenRegister\Service\Configuration\GitHubTokens;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The reader lists issues without pull requests; the creator picks the PAT and attributes the server PAT.
 */
class GitHubIssueReaderCreatorTest extends TestCase {

	/**
	 * A client that answers every request with the given JSON body and records what it was sent.
	 *
	 * @param mixed                    $body     The decoded body to answer with.
	 * @param array<int, array<mixed>> $requests The requests, filled in as they are sent.
	 *
	 * @return IClient The client.
	 */
	private function client(mixed $body, array &$requests): IClient {
		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			function (string $method, string $url, array $options) use ($body, &$requests): IResponse {
				$requests[] = [$method, $url, $options];
				$response   = $this->createMock(IResponse::class);
				$response->method('getBody')->willReturn((string)json_encode($body));
				return $response;
			}
		);

		return $client;
	}//end client()

	/**
	 * An app config whose server PAT is the given token.
	 *
	 * @param string $token The server PAT, empty for none.
	 *
	 * @return IAppConfig The app config.
	 */
	private function appConfig(string $token): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->with('openregister', 'github_api_token', '')->willReturn($token);
		return $appConfig;
	}//end appConfig()

	/**
	 * A creator over the given client, server PAT and user PAT.
	 *
	 * @param IClient $client      The client.
	 * @param string  $serverToken The server PAT.
	 * @param string  $userToken   The user's PAT.
	 *
	 * @return GitHubIssueCreator The creator.
	 */
	private function creator(IClient $client, string $serverToken, string $userToken): GitHubIssueCreator {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->with('alice', 'openregister', 'github_token', '')->willReturn($userToken);
		$attribution = $this->createMock(AttributionFormatter::class);
		$attribution->method('format')->with('alice')->willReturn('[by alice] ');

		return new GitHubIssueCreator(
			client: $client,
			tokens: new GitHubTokens(
				client: $client,
				appConfig: $this->appConfig(token: $serverToken),
				config: $config,
				logger: $this->createMock(LoggerInterface::class)
			),
			attributionFormatter: $attribution,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end creator()

	/**
	 * Pull requests and non-issues are dropped and an issue keeps only its allowlisted fields.
	 *
	 * @return void
	 */
	public function testTheReaderDropsPullRequestsAndStripsFields(): void {
		$requests = [];
		$raw      = [
			['number' => 7, 'title' => 'Seven', 'email' => 'x@y', 'user' => ['login' => 'a', 'id' => 1], 'labels' => [['name' => 'bug', 'color' => 'f00', 'id' => 2]]],
			['number' => 8, 'title' => 'A PR', 'pull_request' => []],
			'junk',
		];
		$client   = $this->client(body: $raw, requests: $requests);
		$reader   = new GitHubIssueReader(
			client: $client,
			tokens: new GitHubTokens(
				client: $client,
				appConfig: $this->appConfig(token: ''),
				config: $this->createMock(IConfig::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);

		$result = $reader->listIssues(selection: new GitHubIssueSelection(owner: 'o', repo: 'r'));

		$this->assertCount(1, $requests);
		$this->assertSame('GET', $requests[0][0]);
		$this->assertStringEndsWith('/repos/o/r/issues', $requests[0][1]);
		$this->assertCount(1, $result['items']);
		$this->assertSame(7, $result['items'][0]['number']);
		$this->assertSame(['login' => 'a', 'avatar_url' => ''], $result['items'][0]['user']);
		$this->assertSame([['name' => 'bug', 'color' => 'f00']], $result['items'][0]['labels']);
		$this->assertArrayNotHasKey('email', $result['items'][0]);
	}//end testTheReaderDropsPullRequestsAndStripsFields()

	/**
	 * Without a user PAT or a server PAT nothing is sent and the creator says so.
	 *
	 * @return void
	 */
	public function testTheCreatorRefusesWithoutAnyPat(): void {
		$requests = [];
		$creator  = $this->creator(client: $this->client(body: [], requests: $requests), serverToken: '', userToken: '');

		try {
			$creator->createIssue(submission: new GitHubIssueSubmission(owner: 'o', repo: 'r', userId: 'alice', specRef: null), text: new GitHubIssueText(title: 'T', body: 'B'));
			$this->fail('A create without any PAT must be refused');
		} catch (RuntimeException $refusal) {
			$this->assertSame('github_pat_not_configured', $refusal->getMessage());
		}

		$this->assertSame([], $requests);
	}//end testTheCreatorRefusesWithoutAnyPat()

	/**
	 * The user's own PAT is preferred and the body goes out unattributed.
	 *
	 * @return void
	 */
	public function testTheCreatorPrefersTheUsersPat(): void {
		$requests = [];
		$creator  = $this->creator(client: $this->client(body: ['number' => 12, 'html_url' => 'h', 'state' => 'open'], requests: $requests), serverToken: 'server', userToken: 'mine');

		$result = $creator->createIssue(submission: new GitHubIssueSubmission(owner: 'o', repo: 'r', userId: 'alice', specRef: null), text: new GitHubIssueText(title: 'T', body: 'B'));

		$this->assertSame(['number' => 12, 'html_url' => 'h', 'state' => 'open', 'used_server_pat' => false], $result);
		$this->assertSame('POST', $requests[0][0]);
		$this->assertSame('Bearer mine', $requests[0][2]['headers']['Authorization']);
		$this->assertSame(['title' => 'T', 'body' => 'B'], json_decode($requests[0][2]['body'], true));
	}//end testTheCreatorPrefersTheUsersPat()

	/**
	 * The server PAT carries the attribution prefix and the spec reference becomes a label and a footer.
	 *
	 * @return void
	 */
	public function testTheServerPatAttributesTheSubmitterAndLabelsTheSpec(): void {
		$requests = [];
		$creator  = $this->creator(client: $this->client(body: ['number' => 3], requests: $requests), serverToken: 'server', userToken: '');

		$result = $creator->createIssue(
			submission: new GitHubIssueSubmission(owner: 'o', repo: 'r', userId: 'alice', specRef: 'search'),
			text: new GitHubIssueText(title: 'T', body: 'B')
		);

		$this->assertTrue($result['used_server_pat']);
		$this->assertSame('search', $result['specRef']);
		$this->assertSame('Bearer server', $requests[0][2]['headers']['Authorization']);
		$payload = json_decode($requests[0][2]['body'], true);
		$this->assertSame("[by alice] B\n\n---\nRelated capability: `search`\n", $payload['body']);
		$this->assertSame(['specRef:search'], $payload['labels']);
	}//end testTheServerPatAttributesTheSubmitterAndLabelsTheSpec()
}//end class
