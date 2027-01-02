<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

use OCA\OpenRegister\Service\SchemaImport\Fetch\CredentialHeaders;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A provider's secret is sent only to a host the provider itself names, and
 * under the header it declares (or the default for its kind).
 */
#[CoversClass(CredentialHeaders::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider::class)]
class CredentialHeadersTest extends TestCase {

	/**
	 * The provider store, mocked.
	 *
	 * @var SchemaProviderStore&MockObject
	 */
	private SchemaProviderStore&MockObject $store;

	protected function setUp(): void {
		$this->store = $this->createMock(SchemaProviderStore::class);
	}

	private function provider(array $overrides = []): SchemaProvider {
		return new SchemaProvider(
			$overrides + [
				'id' => 'p1',
				'preset' => null,
				'kind' => 'custom',
				'dialect' => 'json-schema',
				'title' => 'P1',
				'enabled' => true,
				'config' => ['url' => 'https://schemas.example.org/catalogue.json'],
				'license' => [],
				'hasSecret' => true,
			]
		);
	}

	public function testTheSecretGoesToAHostTheProviderNamesAsABearerTokenByDefault(): void {
		$this->store->method('secretFor')->with('p1')->willReturn('s3cret');

		$headers = (new CredentialHeaders($this->store))
			->forUrl($this->provider(), 'https://SCHEMAS.example.org/other/path.json');

		$this->assertSame(['Authorization' => 'Bearer s3cret'], $headers);
	}

	public function testTheSecretNeverGoesToAHostTheProviderDoesNotName(): void {
		$this->store->expects($this->never())->method('secretFor');

		$headers = (new CredentialHeaders($this->store))
			->forUrl($this->provider(), 'https://evil.example.net/catalogue.json');

		$this->assertSame([], $headers);
	}

	public function testAProviderWithoutAStoredSecretSendsNothing(): void {
		$this->store->expects($this->never())->method('secretFor');

		$headers = (new CredentialHeaders($this->store))
			->forUrl($this->provider(['hasSecret' => false]), 'https://schemas.example.org/a.json');

		$this->assertSame([], $headers);
	}

	public function testASecretThatCannotBeReadSendsNothing(): void {
		$this->store->method('secretFor')->willReturn(null);

		$headers = (new CredentialHeaders($this->store))
			->forUrl($this->provider(), 'https://schemas.example.org/a.json');

		$this->assertSame([], $headers);
	}

	public function testADeclaredHeaderNameAndSchemeAreUsed(): void {
		$this->store->method('secretFor')->willReturn('abc');
		$provider = $this->provider(
			['config' => ['url' => 'https://schemas.example.org/c.json', 'secretHeader' => 'X-Api-Key']]
		);

		$headers = (new CredentialHeaders($this->store))->forUrl($provider, 'https://schemas.example.org/c.json');

		$this->assertSame(['X-Api-Key' => 'abc'], $headers);
	}

	public function testTheObjecttypenKindDefaultsToTheTokenScheme(): void {
		$this->store->method('secretFor')->willReturn('abc');
		$provider = $this->provider(['kind' => 'objecttypen-api']);

		$headers = (new CredentialHeaders($this->store))->forUrl($provider, 'https://schemas.example.org/c.json');

		$this->assertSame(['Authorization' => 'Token abc'], $headers);
	}

	public function testAGithubRepositoryProviderMayReachTheGithubHostsButNoOther(): void {
		$this->store->method('secretFor')->willReturn('abc');
		$provider = $this->provider(['config' => ['repository' => 'ConductionNL/schemas']]);
		$sut = new CredentialHeaders($this->store);

		$this->assertSame(['Authorization' => 'Bearer abc'], $sut->forUrl($provider, 'https://api.github.com/repos/x'));
		$this->assertSame(['Authorization' => 'Bearer abc'], $sut->forUrl($provider, 'https://raw.githubusercontent.com/x'));
		$this->assertSame([], $sut->forUrl($provider, 'https://github.com.evil.example/x'));
	}

	public function testAUrlNestedInTheConfigCountsAsANamedHost(): void {
		$this->store->method('secretFor')->willReturn('abc');
		$provider = $this->provider(['config' => ['sources' => [['url' => 'https://deep.example.org/x']]]]);

		$headers = (new CredentialHeaders($this->store))->forUrl($provider, 'https://deep.example.org/y');

		$this->assertSame(['Authorization' => 'Bearer abc'], $headers);
	}
}
