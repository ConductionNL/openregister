<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Service\Configuration\GitHubConfigDetails;
use OCA\OpenRegister\Service\Configuration\GitHubSearchResult;
use OCP\Http\Client\IClient;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A Code Search hit becomes a configuration result with its repository, file and organization fields.
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
 */
#[CoversClass(GitHubSearchResult::class)]
#[UsesClass(GitHubConfigDetails::class)]
#[UsesClass(GitHubFileLocation::class)]
final class GitHubSearchResultTest extends TestCase {

	/**
	 * A result builder whose cache holds the details under the given key, and whose HTTP client always fails.
	 *
	 * @param array<string, array<string, mixed>> $cached The cache content.
	 */
	private function results(array $cached = []): GitHubSearchResult {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(static fn (string $key): ?array => ($cached[$key] ?? null));
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		$client = $this->createMock(IClient::class);
		$client->method('get')->willThrowException(new Exception('offline'));
		$client->method('request')->willThrowException(new Exception('offline'));

		return new GitHubSearchResult($client, $factory, new NullLogger());
	}//end results()

	private static function item(?string $sha): array {
		return [
			'path' => 'config/zaken.json',
			'sha' => $sha,
			'html_url' => 'https://github.com/acme/registers/blob/main/config/zaken.json',
			'repository' => [
				'full_name' => 'acme/registers',
				'name' => 'registers',
				'default_branch' => 'develop',
				'stargazers_count' => 4,
				'description' => 'Registers',
				'owner' => ['login' => 'acme', 'type' => 'Organization', 'avatar_url' => 'a.png', 'html_url' => 'https://github.com/acme'],
			],
		];
	}//end item()

	public function testAHitKeepsItsRepositoryFileAndOrganizationFields(): void {
		$details = ['title' => 'Zaken', 'version' => '1.0'];
		$result  = $this->results(['config_acme_registers_abc' => $details])->fromItem(self::item('abc'));

		$this->assertSame('acme/registers', $result['repository']);
		$this->assertSame(['acme', 'registers', 'config/zaken.json', 'develop'], [$result['owner'], $result['repo'], $result['path'], $result['branch']]);
		$this->assertSame('zaken', $result['name']);
		$this->assertSame(4, $result['stars']);
		$this->assertSame('https://raw.githubusercontent.com/acme/registers/develop/config/zaken.json', $result['raw_url']);
		$this->assertSame(['name' => 'acme', 'avatar_url' => 'a.png', 'type' => 'Organization', 'url' => 'https://github.com/acme'], $result['organization']);
		$this->assertSame($details, $result['config'], 'The details come from the cache under the file SHA.');
	}//end testAHitKeepsItsRepositoryFileAndOrganizationFields()

	public function testDefaultsFillWhatTheHitLeavesOut(): void {
		$item = self::item(null);
		unset($item['repository']['default_branch'], $item['repository']['stargazers_count'], $item['repository']['description']);
		$item['repository']['owner'] = ['login' => 'jan'];

		$result = $this->results()->fromItem($item);

		$this->assertSame(['main', 0, '', null], [$result['branch'], $result['stars'], $result['description'], $result['sha']]);
		$this->assertSame(['name' => 'jan', 'avatar_url' => '', 'type' => 'User', 'url' => ''], $result['organization']);
		$this->assertSame('v.unknown', $result['config']['version'], 'Unreadable details fall back to a placeholder.');
	}//end testDefaultsFillWhatTheHitLeavesOut()

	public function testEnrichAnswersNullWhenTheFileCannotBeRead(): void {
		$this->assertNull($this->results()->enrich(new GitHubFileLocation(owner: 'acme', repo: 'registers', path: 'x.json', branch: 'main')));
	}//end testEnrichAnswersNullWhenTheFileCannotBeRead()
}//end class
