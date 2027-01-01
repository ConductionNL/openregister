<?php

/**
 * Unit tests for ConfigurationSourceFetcher: which source each source type reads, what it
 * passes on, and when it refuses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use Exception;
use GuzzleHttp\Client;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubFilesInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Service\Config\ConfigurationGitSources;
use OCA\OpenRegister\Service\Config\ConfigurationSourceFetcher;
use OCA\OpenRegister\Service\Configuration\GitLabHandlerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * GitHub, GitLab and plain URL sources, and the refusals for missing or malformed locations.
 */
class ConfigurationSourceFetcherTest extends TestCase {

	/**
	 * The GitHub file reader.
	 *
	 * @var GitHubFilesInterface&MockObject
	 */
	private GitHubFilesInterface&MockObject $github;

	/**
	 * The GitLab handler.
	 *
	 * @var GitLabHandlerInterface&MockObject
	 */
	private GitLabHandlerInterface&MockObject $gitlab;

	/**
	 * The HTTP client.
	 *
	 * @var Client&MockObject
	 */
	private Client&MockObject $http;

	protected function setUp(): void {
		$this->github = $this->createMock(GitHubFilesInterface::class);
		$this->gitlab = $this->createMock(GitLabHandlerInterface::class);
		$this->http = $this->createMock(Client::class);
	}

	private function fetcher(): ConfigurationSourceFetcher {
		return new ConfigurationSourceFetcher(new ConfigurationGitSources($this->github, $this->gitlab), $this->http);
	}

	/**
	 * A configuration with the given fields set.
	 *
	 * @param array<string, string|null> $fields Field name to value.
	 *
	 * @return Configuration
	 */
	private function configuration(array $fields): Configuration {
		$configuration = new Configuration();
		foreach ($fields as $name => $value) {
			$configuration->{'set'.ucfirst($name)}($value);
		}

		return $configuration;
	}

	/**
	 * Make the HTTP client answer with the given body.
	 *
	 * @param string $body The response body.
	 *
	 * @return void
	 */
	private function answer(string $body): void {
		$stream = $this->createMock(StreamInterface::class);
		$stream->method('getContents')->willReturn($body);
		$response = $this->createMock(ResponseInterface::class);
		$response->method('getBody')->willReturn($stream);
		$this->http->method('request')->willReturn($response);
	}

	public function testGitHubReadsTheFileAtOwnerRepoPathAndBranch(): void {
		$seen = null;
		$this->github->expects($this->once())->method('getFileContent')
			->willReturnCallback(static function (GitHubFileLocation $location) use (&$seen): array {
				$seen = $location;
				return ['registers' => []];
			});

		$result = $this->fetcher()->fetch($this->configuration([
			'sourceType'   => 'github',
			'githubRepo'   => 'ConductionNL/demo',
			'githubPath'   => 'config/register.json',
			'githubBranch' => 'release',
		]));

		$this->assertSame(['registers' => []], $result);
		$this->assertInstanceOf(GitHubFileLocation::class, $seen);
		$this->assertSame(['ConductionNL', 'demo', 'config/register.json', 'release'], [$seen->owner, $seen->repo, $seen->path, $seen->branch]);
	}

	public function testGitHubDefaultsToTheMainBranch(): void {
		$this->github->expects($this->once())->method('getFileContent')
			->with($this->callback(static fn (GitHubFileLocation $location): bool => $location->branch === 'main'))
			->willReturn([]);

		$this->fetcher()->fetch($this->configuration([
			'sourceType' => 'github',
			'githubRepo' => 'o/r',
			'githubPath' => 'a.json',
		]));
	}

	public function testGitHubWithoutRepositoryOrPathIsRefused(): void {
		$this->github->expects($this->never())->method('getFileContent');

		foreach ([['githubRepo' => 'o/r'], ['githubPath' => 'a.json'], ['githubRepo' => '', 'githubPath' => 'a.json']] as $fields) {
			try {
				$this->fetcher()->fetch($this->configuration(['sourceType' => 'github'] + $fields));
				$this->fail('A GitHub source without repository or path was accepted.');
			} catch (Exception $refused) {
				$this->assertSame('GitHub repository and path are required', $refused->getMessage());
			}
		}
	}

	public function testGitLabResolvesTheProjectAndReadsTheFileAtItsRef(): void {
		$this->gitlab->expects($this->once())->method('getProjectByPath')
			->with('conduction', 'demo-app')
			->willReturn(['id' => 42]);
		$this->gitlab->expects($this->once())->method('getFileContent')
			->with(42, 'lib/Settings/register.json', 'v2')
			->willReturn(['schemas' => ['a']]);

		$result = $this->fetcher()->fetch($this->configuration([
			'sourceType' => 'gitlab',
			'sourceUrl'  => 'https://gitlab.com/conduction/demo-app/-/blob/v2/lib/Settings/register.json',
		]));

		$this->assertSame(['schemas' => ['a']], $result);
	}

	public function testGitLabWithoutAUrlIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Source URL is required for GitLab sync');

		$this->fetcher()->fetch($this->configuration(['sourceType' => 'gitlab']));
	}

	public function testAGitLabUrlThatIsNotABlobLinkIsRefused(): void {
		$this->gitlab->expects($this->never())->method('getProjectByPath');
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid GitLab URL format');

		$this->fetcher()->fetch($this->configuration([
			'sourceType' => 'gitlab',
			'sourceUrl'  => 'https://gitlab.com/conduction/demo-app/raw/main/register.json',
		]));
	}

	public function testAUrlSourceIsFetchedWithGetAndDecoded(): void {
		$stream = $this->createMock(StreamInterface::class);
		$stream->method('getContents')->willReturn('{"version":"1.2.0","schemas":{"a":1}}');
		$response = $this->createMock(ResponseInterface::class);
		$response->method('getBody')->willReturn($stream);
		$this->http->expects($this->once())->method('request')
			->with('GET', 'https://example.org/config.json')
			->willReturn($response);

		$result = $this->fetcher()->fetch($this->configuration([
			'sourceType' => 'url',
			'sourceUrl'  => 'https://example.org/config.json',
		]));

		$this->assertSame(['version' => '1.2.0', 'schemas' => ['a' => 1]], $result);
	}

	public function testAUrlSourceAnsweringWithInvalidJsonIsRefused(): void {
		$this->answer('<html>not json</html>');
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid JSON in URL response: Syntax error');

		$this->fetcher()->fetch($this->configuration(['sourceType' => 'url', 'sourceUrl' => 'https://example.org/x']));
	}

	public function testAUrlSourceWithoutAUrlIsRefused(): void {
		$this->http->expects($this->never())->method('request');
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Source URL is required');

		$this->fetcher()->fetch($this->configuration(['sourceType' => 'url', 'sourceUrl' => '']));
	}

	public function testAnUnknownSourceTypeIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Unsupported source type: local');

		$this->fetcher()->fetch($this->configuration(['sourceType' => 'local']));
	}
}
