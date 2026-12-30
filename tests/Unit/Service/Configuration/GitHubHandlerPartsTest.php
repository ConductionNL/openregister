<?php

/**
 * The parts GitHubHandler delegates to, tested on their own.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use Exception;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubTokensInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Service\Configuration\AttributionFormatter;
use OCA\OpenRegister\Service\Configuration\GitHubConfigDetails;
use OCA\OpenRegister\Service\Configuration\GitHubHandler;
use OCA\OpenRegister\Service\Configuration\GitHubHandlerFactory;
use OCA\OpenRegister\Service\Configuration\GitHubIssueCreator;
use OCA\OpenRegister\Service\Configuration\GitHubIssueReader;
use OCA\OpenRegister\Service\Configuration\GitHubPublisher;
use OCA\OpenRegister\Service\Configuration\GitHubRepositoryReader;
use OCA\OpenRegister\Service\Configuration\GitHubTokens;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * GitHubTokens, GitHubPublisher, GitHubRepositoryReader and GitHubHandlerFactory.
 *
 * The GitHubHandler golden tests drive these through the handler; these tests
 * pin each part's own contract.
 */
class GitHubHandlerPartsTest extends TestCase {

	/**
	 * Tokens built over an app token.
	 *
	 * @param string       $appToken The app's GitHub token.
	 * @param IClient|null $client   The HTTP client.
	 * @param IConfig|null $config   The user configuration.
	 *
	 * @return GitHubTokens
	 */
	private function tokens(string $appToken, ?IClient $client=null, ?IConfig $config=null): GitHubTokens {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->with('openregister', 'github_api_token', '')->willReturn($appToken);

		return new GitHubTokens(
			client: $client ?? $this->createMock(IClient::class),
			appConfig: $appConfig,
			config: $config ?? $this->createMock(IConfig::class),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end tokens()

	/**
	 * The app token goes into the headers as a bearer token; without one there is no Authorization header.
	 *
	 * @return void
	 */
	public function testTheHeadersCarryTheAppTokenWhenOneIsConfigured(): void {
		$this->assertSame(
			['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28', 'Authorization' => 'Bearer tok'],
			$this->tokens(appToken: 'tok')->headers()
		);
		$this->assertSame(
			['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'],
			$this->tokens(appToken: '')->headers()
		);
		$this->assertSame('tok', $this->tokens(appToken: 'tok')->appToken());
	}//end testTheHeadersCarryTheAppTokenWhenOneIsConfigured()

	/**
	 * An empty stored user token reads as none, and storing null removes it.
	 *
	 * @return void
	 */
	public function testAUserTokenIsReadStoredAndRemoved(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnMap(
			[
				['alice', 'openregister', 'github_token', '', 'ghp_alice'],
				['bob', 'openregister', 'github_token', '', ''],
			]
		);
		$config->expects($this->once())->method('deleteUserValue')->with('bob', 'openregister', 'github_token');
		$config->expects($this->once())->method('setUserValue')->with('alice', 'openregister', 'github_token', 'ghp_new');
		$tokens = $this->tokens(appToken: '', config: $config);

		$this->assertSame('ghp_alice', $tokens->getUserToken(userId: 'alice'));
		$this->assertNull($tokens->getUserToken(userId: 'bob'));
		$tokens->setUserToken(token: null, userId: 'bob');
		$tokens->setUserToken(token: 'ghp_new', userId: 'alice');
	}//end testAUserTokenIsReadStoredAndRemoved()

	/**
	 * Without any token the validation fails without asking GitHub.
	 *
	 * @return void
	 */
	public function testValidatingWithoutATokenAsksNothing(): void {
		$client = $this->createMock(IClient::class);
		$client->expects($this->never())->method('request');

		$this->assertFalse($this->tokens(appToken: '', client: $client)->validateToken());
	}//end testValidatingWithoutATokenAsksNothing()

	/**
	 * A file GitHub does not have has no SHA; any other failure is refused.
	 *
	 * @return void
	 */
	public function testAMissingFileHasNoShaAndAnotherFailureThrows(): void {
		$location = new GitHubFileLocation(owner: 'acme', repo: 'conf', path: 'a b/c.json', branch: 'main');
		$status   = 404;
		$client   = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			static function (string $method, string $url) use (&$status): IResponse {
				throw new RequestException('HTTP '.$status, new Request($method, $url), new Response($status));
			}
		);
		$publisher = new GitHubPublisher(client: $client, tokens: $this->tokens(appToken: 'tok'), logger: $this->createMock(LoggerInterface::class));

		$this->assertNull($publisher->getFileSha(location: $location));

		$status = 500;
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Failed to get file SHA: HTTP 500');
		$publisher->getFileSha(location: $location);
	}//end testAMissingFileHasNoShaAndAnotherFailureThrows()

	/**
	 * Without an app token the repository list is empty and GitHub is not asked.
	 *
	 * @return void
	 */
	public function testRepositoriesNeedTheAppToken(): void {
		$client = $this->createMock(IClient::class);
		$client->expects($this->never())->method('request');
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->with('openregister_github_configs')->willReturn($this->createMock(ICache::class));

		$reader = new GitHubRepositoryReader(
			client: $client,
			tokens: $this->tokens(appToken: ''),
			cacheFactory: $cacheFactory,
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame([], $reader->getRepositories());
	}//end testRepositoriesNeedTheAppToken()

	/**
	 * A configuration's details are cached under its SHA: a cached entry is served without
	 * a request, a fetched one is stored, and a file without a SHA is never cached.
	 *
	 * @return void
	 */
	public function testConfigDetailsAreCachedByTheFileSha(): void {
		$location = new GitHubFileLocation(owner: 'acme', repo: 'conf', path: 'zaken.json', branch: 'main');
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn('{"info":{"title":"Zaken","version":"1.2.0"},"x-openregister":{"type":"application"}}');
		$client = $this->createMock(IClient::class);
		$client->expects($this->exactly(2))->method('request')->willReturn($response);
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnMap([['config_acme_conf_cached', ['title' => 'From cache']], ['config_acme_conf_new', null]]);
		$stored = $this->callback(static fn (array $d): bool => $d['title'] === 'Zaken');
		$cache->expects($this->once())->method('set')->with('config_acme_conf_new', $stored, 604800);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);
		$details = new GitHubConfigDetails(client: $client, cacheFactory: $cacheFactory, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame(['title' => 'From cache'], $details->getEnrichedConfigDetails(location: $location, fileSha: 'cached'));
		$this->assertSame('1.2.0', $details->getEnrichedConfigDetails(location: $location, fileSha: 'new')['version']);
		$this->assertSame('application', $details->getEnrichedConfigDetails(location: $location, fileSha: null)['type']);
	}//end testConfigDetailsAreCachedByTheFileSha()

	/**
	 * The factory builds a handler whose token methods reach the user configuration.
	 *
	 * @return void
	 */
	public function testTheFactoryWiresTheHandlerToItsParts(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->with('alice', 'openregister', 'github_token', '')->willReturn('ghp_alice');
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));

		$githubClient = $this->createMock(IClient::class);
		$githubLogger = $this->createMock(LoggerInterface::class);
		$handler = (new GitHubHandlerFactory(client: $githubClient, logger: $githubLogger))->build(
			tokens: new GitHubTokens(
				client: $githubClient,
				appConfig: $this->createMock(IAppConfig::class),
				config: $config,
				logger: $githubLogger
			),
			cacheFactory: $cacheFactory,
			attributionFormatter: $this->createMock(AttributionFormatter::class)
		);

		$this->assertInstanceOf(GitHubHandler::class, $handler);
		$this->assertSame('ghp_alice', $handler->getUserToken(userId: 'alice'));
	}//end testTheFactoryWiresTheHandlerToItsParts()
	/**
	 * The handler hands a user's token to whatever GitHubTokensInterface it was given, and asks it for nothing else.
	 *
	 * @return void
	 */
	public function testTheHandlerKeepsAUsersTokenThroughTheTokensInterface(): void {
		$userTokens = $this->createMock(GitHubTokensInterface::class);
		$userTokens->expects($this->once())->method('getUserToken')->with('alice')->willReturn('ghp_alice');
		$userTokens->expects($this->once())->method('setUserToken')->with(null, 'alice');
		$userTokens->expects($this->once())->method('validateToken')->with('alice')->willReturn(false);

		$appTokens = $this->tokens(appToken: '');
		$client    = $this->createMock(IClient::class);
		$logger    = $this->createMock(LoggerInterface::class);
		$handler   = new GitHubHandler(
			reader: new GitHubRepositoryReader(client: $client, tokens: $appTokens, cacheFactory: $this->createMock(ICacheFactory::class), logger: $logger),
			publisher: new GitHubPublisher(client: $client, tokens: $appTokens, logger: $logger),
			tokens: $userTokens,
			issueReader: $this->createMock(GitHubIssueReader::class),
			issueCreator: $this->createMock(GitHubIssueCreator::class)
		);

		$this->assertInstanceOf(GitHubTokensInterface::class, $appTokens);
		$this->assertSame('ghp_alice', $handler->getUserToken(userId: 'alice'));
		$handler->setUserToken(token: null, userId: 'alice');
		$this->assertFalse($handler->validateToken(userId: 'alice'));
	}//end testTheHandlerKeepsAUsersTokenThroughTheTokensInterface()
}//end class
