<?php

/**
 * Unit tests for RefUrl.
 *
 * RefUrl picks the base a document's $refs resolve against, resolves a $ref the way a browser
 * resolves a link (scheme-relative, root-relative, relative with dot segments, port kept,
 * fragment dropped), and applies a provider's idRewrite prefix rule.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider::class)]
final class RefUrlTest extends TestCase {

	/**
	 * A json-schema-url provider with the given config.
	 *
	 * @param array<string, mixed> $config The provider's config.
	 *
	 * @return SchemaProvider
	 */
	private function provider(array $config): SchemaProvider {
		return new SchemaProvider(
			record: [
				'id' => 'docs',
				'preset' => null,
				'kind' => 'json-schema-url',
				'dialect' => 'json-schema',
				'title' => 'Docs',
				'enabled' => true,
				'config' => $config,
				'license' => [],
			]
		);
	}//end provider()

	/**
	 * An absolute http(s) $id is the base; anything else falls back to the fetch URL.
	 *
	 * @return void
	 */
	public function testBaseIsTheAbsoluteIdOrTheFetchUrl(): void {
		$refUrl = new RefUrl();
		$fetch = 'https://mirror.example/person.json';

		$this->assertSame(
			expected: 'https://schemas.example/person.json',
			actual: $refUrl->base(document: ['$id' => 'https://schemas.example/person.json'], fetchUrl: $fetch)
		);
		$this->assertSame(
			expected: 'HTTP://schemas.example/a.json',
			actual: $refUrl->base(document: ['$id' => 'HTTP://schemas.example/a.json'], fetchUrl: $fetch)
		);
		$this->assertSame(expected: $fetch, actual: $refUrl->base(document: ['$id' => 'person.json'], fetchUrl: $fetch));
		$this->assertSame(expected: $fetch, actual: $refUrl->base(document: ['$id' => 42], fetchUrl: $fetch));
		$this->assertSame(expected: $fetch, actual: $refUrl->base(document: [], fetchUrl: $fetch));
	}//end testBaseIsTheAbsoluteIdOrTheFetchUrl()

	/**
	 * References and the URL each resolves to.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function references(): array {
		return [
			'absolute, fragment dropped' => ['https://x.example/s/b.json', 'https://other.example/a.json#/$defs/a', 'https://other.example/a.json'],
			'other scheme kept' => ['https://x.example/s/b.json', 'urn:example:person', 'urn:example:person'],
			'scheme-relative' => ['http://x.example/s/b.json', '//cdn.example/a.json', 'http://cdn.example/a.json'],
			'sibling file' => ['https://x.example/s/t/b.json', 'c.json#/defs/c', 'https://x.example/s/t/c.json'],
			'dot segment' => ['https://x.example/s/t/b.json', './c.json', 'https://x.example/s/t/c.json'],
			'parent segment' => ['https://x.example/s/t/b.json', '../d.json', 'https://x.example/s/d.json'],
			'root-relative, port kept' => ['https://x.example:8443/s/b.json', '/root.json', 'https://x.example:8443/root.json'],
			'relative, port kept' => ['https://x.example:8443/s/b.json', 'sub/e.json', 'https://x.example:8443/s/sub/e.json'],
		];
	}//end references()

	/**
	 * A $ref resolves against its base like a link does.
	 *
	 * @param string $base The base URL.
	 * @param string $ref The $ref.
	 * @param string $expected The resolved URL.
	 *
	 * @return void
	 */
	#[DataProvider('references')]
	public function testARefResolvesAgainstItsBase(string $base, string $ref, string $expected): void {
		$this->assertSame(expected: $expected, actual: (new RefUrl())->resolve(base: $base, ref: $ref));
	}//end testARefResolvesAgainstItsBase()

	/**
	 * The idRewrite rule replaces a matching prefix and leaves other URLs alone.
	 *
	 * @return void
	 */
	public function testRewriteReplacesAMatchingPrefix(): void {
		$refUrl = new RefUrl();
		$provider = $this->provider(config: ['idRewrite' => ['from' => 'https://schemas.example/', 'to' => 'https://mirror.example/v2/']]);

		$this->assertSame(
			expected: 'https://mirror.example/v2/person.json',
			actual: $refUrl->rewrite(url: 'https://schemas.example/person.json', provider: $provider)
		);
		$this->assertSame(
			expected: 'https://elsewhere.example/person.json',
			actual: $refUrl->rewrite(url: 'https://elsewhere.example/person.json', provider: $provider)
		);
	}//end testRewriteReplacesAMatchingPrefix()

	/**
	 * Without a usable idRewrite rule the URL is returned unchanged.
	 *
	 * @return void
	 */
	public function testRewriteWithoutARuleKeepsTheUrl(): void {
		$refUrl = new RefUrl();
		$url = 'https://schemas.example/person.json';

		$this->assertSame(expected: $url, actual: $refUrl->rewrite(url: $url, provider: $this->provider(config: [])));
		$this->assertSame(expected: $url, actual: $refUrl->rewrite(url: $url, provider: $this->provider(config: ['idRewrite' => 'not a rule'])));
		$this->assertSame(
			expected: $url,
			actual: $refUrl->rewrite(url: $url, provider: $this->provider(config: ['idRewrite' => ['from' => '', 'to' => 'https://mirror.example/']]))
		);
	}//end testRewriteWithoutARuleKeepsTheUrl()
}//end class
