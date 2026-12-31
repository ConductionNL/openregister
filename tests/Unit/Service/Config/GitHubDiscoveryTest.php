<?php

/**
 * GitHubDiscovery: finding shared configuration repositories by topic on GitHub.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the GitHub configuration discovery.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInterface;
use OCA\OpenRegister\Service\Config\BrokerIdentity;
use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\FederatedConfigRuntime;
use OCA\OpenRegister\Service\Config\FederatedConfigService;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\GitHubDiscovery;
use OCA\OpenRegister\Service\Config\GitHubReadAccess;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for GitHubDiscovery.
 */
class GitHubDiscoveryTest extends TestCase {

	/**
	 * The broker.
	 *
	 * @var CredentialBrokerInterface&MockObject
	 */
	private CredentialBrokerInterface&MockObject $broker;

	/**
	 * The anonymous HTTP client.
	 *
	 * @var IClient&MockObject
	 */
	private IClient&MockObject $client;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The unit under test.
	 *
	 * @var GitHubDiscovery
	 */
	private GitHubDiscovery $discovery;

	/**
	 * Wire discovery with the default API base.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->broker = $this->createMock(CredentialBrokerInterface::class);
		$this->client = $this->createMock(IClient::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$clients      = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($this->client);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$this->discovery = new GitHubDiscovery(
			transport: new FederatedConfigTransport(
				broker: $this->broker,
				signer: (new ReflectionClass(BundleSigner::class))->newInstanceWithoutConstructor(),
				clientService: $clients
			),
			runtime: new FederatedConfigRuntime(appConfig: $appConfig, logger: $this->logger)
		);
	}

	/**
	 * Read access through credential $credentialId (null for anonymous).
	 *
	 * @param string|null $credentialId The credential.
	 *
	 * @return GitHubReadAccess
	 */
	private static function access(?string $credentialId): GitHubReadAccess {
		return new GitHubReadAccess(credentialId: $credentialId, identity: BrokerIdentity::of(appId: 'myapp', actingUserId: 'alice'));
	}

	/**
	 * An HTTP response with this status and body.
	 *
	 * @param int    $status The status.
	 * @param string $body   The body.
	 *
	 * @return IResponse
	 */
	private function response(int $status, string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);
		return $response;
	}

	/**
	 * A search body with one full item and one junk item.
	 *
	 * @return string
	 */
	private static function searchBody(): string {
		return (string)json_encode(
			[
				'items' => [
					[
						'full_name' => 'acme/configs',
						'name' => 'configs',
						'description' => 'Shared',
						'html_url' => 'https://github.com/acme/configs',
						'stargazers_count' => '7',
						'updated_at' => '2026-12-01',
						'topics' => ['openregister', 5],
					],
					'junk',
				],
			]
		);
	}

	/**
	 * The search path asks for the topic plus an optional term, newest first, 50 per page.
	 *
	 * @return void
	 */
	public function testSearchPath(): void {
		$this->assertSame('/search/repositories?q=topic%3Aopenregister&sort=updated&per_page=50', $this->discovery->searchPath('openregister', ''));
		$this->assertSame('/search/repositories?q=topic%3Aopenregister%20zaak&sort=updated&per_page=50', $this->discovery->searchPath('openregister', 'zaak'));
	}

	/**
	 * A successful search answers ok with one card per repository item.
	 *
	 * @return void
	 */
	public function testASuccessfulSearch(): void {
		$answer = $this->discovery->searchAnswer('openregister', ['ok' => true, 'status' => 200, 'body' => self::searchBody(), 'rateLimited' => false, 'brokerUsed' => true]);
		$this->assertSame(FederatedConfigService::DISCOVERY_OK, $answer['outcome']);
		$this->assertTrue($answer['brokerUsed']);
		$this->assertSame(
			[[
				'repo' => 'acme/configs',
				'name' => 'configs',
				'description' => 'Shared',
				'url' => 'https://github.com/acme/configs',
				'stars' => 7,
				'updated' => '2026-12-01',
				'topics' => ['openregister'],
			]],
			$answer['cards']
		);
	}

	/**
	 * A failed search is rate limited on 403/429, unreachable otherwise, logged, and has no cards.
	 *
	 * @return void
	 */
	public function testAFailedSearch(): void {
		$this->logger->expects($this->exactly(2))->method('warning');
		$limited = $this->discovery->searchAnswer('t', ['ok' => false, 'status' => 429, 'body' => self::searchBody(), 'rateLimited' => true, 'brokerUsed' => false]);
		$this->assertSame([FederatedConfigService::DISCOVERY_RATE_LIMITED, []], [$limited['outcome'], $limited['cards']]);
		$down = $this->discovery->searchAnswer('t', ['ok' => false, 'status' => 0, 'body' => '', 'rateLimited' => false, 'brokerUsed' => false]);
		$this->assertSame([FederatedConfigService::DISCOVERY_UNREACHABLE, 0], [$down['outcome'], $down['status']]);
	}

	/**
	 * The empty answer is an ok answer without cards.
	 *
	 * @return void
	 */
	public function testEmptyAnswer(): void {
		$this->assertSame(
			['outcome' => FederatedConfigService::DISCOVERY_OK, 'cards' => [], 'brokerUsed' => false, 'rateLimited' => false, 'status' => 200],
			$this->discovery->emptyAnswer()
		);
	}

	/**
	 * A brokered read goes through the broker as the access's app and user.
	 *
	 * @return void
	 */
	public function testABrokeredRead(): void {
		$this->broker->expects($this->once())->method('request')
			->with('cred-1', 'myapp', 'GET', '/x', ['Accept' => 'application/vnd.github+json'], null, 'alice')
			->willReturn(['status' => 403, 'body' => 'limit']);
		$this->client->expects($this->never())->method('get');
		$this->assertSame(
			['ok' => false, 'status' => 403, 'body' => 'limit', 'rateLimited' => true, 'brokerUsed' => true],
			$this->discovery->read('/x', self::access('cred-1'))
		);
	}

	/**
	 * A broker refusal falls back to an anonymous read of the default API base.
	 *
	 * @return void
	 */
	public function testABrokerRefusalFallsBackToAnonymous(): void {
		$this->broker->method('request')->willThrowException(new RuntimeException('no grant'));
		$this->logger->expects($this->once())->method('debug');
		$this->client->expects($this->once())->method('get')
			->with('https://api.github.com/x', ['headers' => ['Accept' => 'application/vnd.github+json'], 'http_errors' => false])
			->willReturn($this->response(200, 'ok'));
		$this->assertSame(
			['ok' => true, 'status' => 200, 'body' => 'ok', 'rateLimited' => false, 'brokerUsed' => false],
			$this->discovery->read('/x', self::access('cred-1'))
		);
	}

	/**
	 * An anonymous read that cannot connect is status 0, not ok.
	 *
	 * @return void
	 */
	public function testAnUnreachableAnonymousRead(): void {
		$this->broker->expects($this->never())->method('request');
		$this->client->method('get')->willThrowException(new RuntimeException('dns'));
		$this->assertSame(
			['ok' => false, 'status' => 0, 'body' => '', 'rateLimited' => false, 'brokerUsed' => false],
			$this->discovery->read('/x', self::access(''))
		);
	}

	/**
	 * cards() searches the topic anonymously; a failure is logged and gives no cards.
	 *
	 * @return void
	 */
	public function testCards(): void {
		$this->client->method('get')->willReturnOnConsecutiveCalls(
			$this->response(200, self::searchBody()),
			$this->throwException(new RuntimeException('dns'))
		);
		$this->assertSame(['acme/configs'], array_column($this->discovery->cards('openregister', self::access(null)), 'repo'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('discovery failed for topic openregister: dns'));
		$this->assertSame([], $this->discovery->cards('openregister', self::access(null)));
	}
}
