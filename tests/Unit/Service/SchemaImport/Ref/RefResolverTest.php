<?php

/**
 * Unit test for the $ref resolver (L1.5).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref;

use InvalidArgumentException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefContext;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-003: relative refs against $id with idRewrite, local definitions inlined or listed,
 * bound suggestion, unresolvable refs kept as strings.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefPointer::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefPass::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets::class)]
class RefResolverTest extends TestCase {

	private const DON_API = 'https://schemas.developer.overheid.nl/schemas/don/api';

	private const STATIC_DON = 'https://static.developer.overheid.nl/schemas/don/';

	private RefResolver $resolver;

	protected function setUp(): void {
		parent::setUp();
		$guard = new FetchUrlGuard(static function (string $url): void {
			if (str_contains($url, '127.0.0.1') === true) {
				throw new InvalidArgumentException('private');
			}
		});
		$this->resolver = new RefResolver(new RefUrl(), new RefHostPolicy($guard));
	}

	private function don(): SchemaProvider {
		$provider = (new SchemaProviderPresets())->get('don');
		$this->assertNotNull($provider);
		return $provider;
	}

	/**
	 * @param array<string, string> $bound url => slug
	 */
	private function context(array $bound = []): RefContext {
		$lookup = new class($bound) implements BoundSchemaLookup {
			/** @param array<string, string> $bound */
			public function __construct(private array $bound) {
			}

			public function slugForUpstreamUrl(string $url): ?string {
				return $this->bound[$url] ?? null;
			}
		};
		return new RefContext($this->don(), $lookup);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function apiDocument(): array {
		return [
			'$id' => self::DON_API,
			'properties' => [
				'organisation' => ['$ref' => 'organisation'],
				'lifecycle' => ['$ref' => 'apilifecycle'],
				'name' => ['type' => 'string'],
			],
		];
	}

	public function testDonRelativeReferencesAreRewrittenAndOfferedForImport(): void {
		$result = $this->resolver->resolve(new RefDocument($this->apiDocument(), self::DON_API), $this->context());

		$this->assertCount(2, $result->references);
		$this->assertSame('organisation', $result->references[0]['property']);
		$this->assertSame(self::STATIC_DON . 'organisation', $result->references[0]['resolvedUrl']);
		$this->assertSame('imported', $result->references[0]['suggested']);
		$this->assertSame(self::STATIC_DON . 'apilifecycle', $result->references[1]['resolvedUrl']);
		$this->assertSame(['type' => 'string'], $result->properties['name']);
		$this->assertSame([], $result->warnings);
	}

	public function testAReferenceToAnAlreadyImportedSchemaIsBound(): void {
		$result = $this->resolver->resolve(
			new RefDocument($this->apiDocument(), self::DON_API),
			$this->context([self::STATIC_DON . 'organisation' => 'don-organisation'])
		);

		$this->assertSame('bound', $result->references[0]['suggested']);
		$this->assertSame('don-organisation', $result->references[0]['boundTo']);
		$this->assertSame('imported', $result->references[1]['suggested']);
	}

	public function testAParentPathReferenceIsResolvedAgainstTheBase(): void {
		$document = ['$id' => self::DON_API, 'properties' => ['problem' => ['$ref' => '../adr/2.2/problemdetails']]];
		$result   = $this->resolver->resolve(new RefDocument($document, self::DON_API), $this->context());

		$this->assertSame('https://static.developer.overheid.nl/schemas/adr/2.2/problemdetails', $result->references[0]['resolvedUrl']);
	}

	public function testWithoutAnIdTheFetchUrlIsTheBase(): void {
		$document = ['properties' => ['organisation' => ['$ref' => 'organisation']]];
		$result   = $this->resolver->resolve(new RefDocument($document, self::STATIC_DON . 'api'), $this->context());

		$this->assertSame(self::STATIC_DON . 'organisation', $result->references[0]['resolvedUrl']);
	}

	public function testALocalNonObjectDefinitionIsInlined(): void {
		$document = [
			'$id' => self::DON_API,
			'$defs' => ['status' => ['type' => 'string', 'enum' => ['draft', 'live']]],
			'properties' => ['status' => ['$ref' => '#/$defs/status', 'description' => 'The status']],
		];
		$result = $this->resolver->resolve(new RefDocument($document, self::DON_API), $this->context());

		$this->assertSame(['description' => 'The status', 'type' => 'string', 'enum' => ['draft', 'live']], $result->properties['status']);
		$this->assertSame([], $result->references);
	}

	public function testALocalObjectDefinitionInItemsBecomesAnArrayReference(): void {
		$document = [
			'$id' => self::DON_API,
			'components' => ['schemas' => ['Contact' => ['type' => 'object', 'title' => 'Contact', 'properties' => []]]],
			'properties' => ['contacts' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Contact']]],
		];
		$result = $this->resolver->resolve(new RefDocument($document, self::DON_API), $this->context());

		$this->assertTrue($result->references[0]['array']);
		$this->assertSame('Contact', $result->references[0]['title']);
		$this->assertSame('https://static.developer.overheid.nl/schemas/don/api#/components/schemas/Contact', $result->references[0]['resolvedUrl']);
	}

	public function testAReferenceOutsideTheAllowedHostsIsKeptAsAString(): void {
		$document = ['$id' => self::DON_API, 'properties' => ['other' => ['$ref' => 'https://example.org/thing', 'title' => 'Other']]];
		$result   = $this->resolver->resolve(new RefDocument($document, self::DON_API), $this->context());

		$this->assertSame(['type' => 'string', 'title' => 'Other', 'x-source-ref' => 'https://example.org/thing'], $result->properties['other']);
		$this->assertSame('ref_unresolvable', $result->warnings[0]['code']);
		$this->assertSame('properties.other', $result->warnings[0]['path']);
		$this->assertSame([], $result->references);
	}

	public function testAReferenceTheFetchGuardRefusesIsKeptAsAString(): void {
		$provider = SchemaProvider::fromArray(['id' => 'local', 'kind' => 'json-schema-url', 'title' => 'Local', 'config' => ['url' => 'http://127.0.0.1/a.json']]);
		$lookup   = $this->createMock(BoundSchemaLookup::class);
		$document = ['properties' => ['b' => ['$ref' => 'b.json']]];
		$result   = $this->resolver->resolve(new RefDocument($document, 'http://127.0.0.1/a.json'), new RefContext($provider, $lookup));

		$this->assertSame('b.json', $result->properties['b']['x-source-ref']);
		$this->assertSame('http://127.0.0.1/b.json', $result->warnings[0]['resolvedUrl']);
	}

	public function testAMissingLocalDefinitionIsUnresolvable(): void {
		$document = ['$id' => self::DON_API, 'properties' => ['x' => ['$ref' => '#/definitions/Nope']]];
		$result   = $this->resolver->resolve(new RefDocument($document, self::DON_API), $this->context());

		$this->assertSame('ref_unresolvable', $result->warnings[0]['code']);
		$this->assertSame('#/definitions/Nope', $result->properties['x']['x-source-ref']);
	}
}
