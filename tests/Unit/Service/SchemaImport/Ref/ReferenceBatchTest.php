<?php

/**
 * Unit test for the reference batch (L1.5).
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

use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Ref\BatchRequest;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefContext;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceBatch;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferencePlan;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceSource;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-003: a cycle imports each schema once, an undecided reference blocks the import, the
 * depth stops at five, children follow their suggestion, inline nests the referenced properties.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceBatch
 * @covers \OCA\OpenRegister\Service\SchemaImport\Ref\BatchRun
 * @covers \OCA\OpenRegister\Service\SchemaImport\Ref\BatchRequest
 * @uses \OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver
 * @uses \OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl
 * @uses \OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy
 * @uses \OCA\OpenRegister\Service\SchemaImport\Ref\RefPointer
 * @uses \OCA\OpenRegister\Service\SchemaImport\Ref\RefPass
 * @uses \OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution
 * @uses \OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument
 * @uses \OCA\OpenRegister\Service\SchemaImport\Ref\RefContext
 * @uses \OCA\OpenRegister\Service\SchemaImport\Ref\ReferencePlan
 * @uses \OCA\OpenRegister\Service\SchemaImport\OpenRegisterMapper
 * @uses \OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard
 * @uses \OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class ReferenceBatchTest extends TestCase {

	private const BASE = 'https://static.developer.overheid.nl/schemas/don/';

	/** @var array<string, array<string, mixed>> */
	private array $documents = [];

	/** @var array<int, string> */
	private array $fetched = [];

	private function batch(): ReferenceBatch {
		$guard  = new FetchUrlGuard(static function (string $url): void {
		});
		$source = new class($this) implements ReferenceSource {
			public function __construct(private ReferenceBatchTest $test) {
			}

			public function document(SchemaProvider $provider, string $url): RefDocument {
				return $this->test->serve($url);
			}
		};
		return new ReferenceBatch(new RefResolver(new RefUrl(), new RefHostPolicy($guard)), $source);
	}

	public function serve(string $url): RefDocument {
		$this->fetched[] = $url;
		$this->assertArrayHasKey($url, $this->documents, 'unexpected fetch ' . $url);
		return new RefDocument($this->documents[$url], $url);
	}

	private function request(array $plan, array $bound = []): BatchRequest {
		$provider = (new SchemaProviderPresets())->get('don');
		$this->assertNotNull($provider);
		$lookup = $this->createMock(BoundSchemaLookup::class);
		$lookup->method('slugForUpstreamUrl')->willReturnCallback(static fn (string $url): ?string => $bound[$url] ?? null);
		return new BatchRequest(new RefContext($provider, $lookup), new ReferencePlan($plan));
	}

	private function doc(string $title, array $properties): array {
		return ['title' => $title, 'properties' => $properties];
	}

	public function testACycleImportsEachSchemaOnce(): void {
		$this->documents[self::BASE . 'b'] = $this->doc('B', ['a' => ['$ref' => 'a']]);
		$root = new RefDocument($this->doc('A', ['b' => ['$ref' => 'b']]), self::BASE . 'a');

		$run = $this->batch()->plan($root, $this->request(['b' => ['mode' => 'imported']]));

		$this->assertCount(2, $run->schemas);
		$this->assertSame(['don-a', 'don-b'], array_column($run->schemas, 'slug'));
		$this->assertSame('don-b', $run->schemas[0]['properties']['b']['$ref']);
		$this->assertSame('don-a', $run->schemas[1]['properties']['a']['$ref']);
		$this->assertSame([self::BASE . 'b'], $this->fetched);
	}

	public function testAnUndecidedReferenceBlocksTheImport(): void {
		$root = new RefDocument($this->doc('A', ['b' => ['$ref' => 'b']]), self::BASE . 'a');

		$this->expectException(SchemaFetchException::class);
		$this->batch()->plan($root, $this->request([]));
	}

	public function testTheDepthStopsAtFiveWithAWarning(): void {
		for ($i = 1; $i <= 6; $i++) {
			$this->documents[self::BASE . 'n' . $i] = $this->doc('N' . $i, ['next' => ['$ref' => 'n' . ($i + 1)]]);
		}

		$root = new RefDocument($this->doc('N0', ['next' => ['$ref' => 'n1']]), self::BASE . 'n0');
		$run  = $this->batch()->plan($root, $this->request(['next' => ['mode' => 'imported']]));

		$this->assertCount(6, $run->schemas);
		$this->assertSame('depth_cap', $run->warnings[0]['code']);
		$this->assertSame('n6', $run->schemas[5]['properties']['next']['x-source-ref']);
	}

	public function testAChildFollowsItsBoundSuggestion(): void {
		$this->documents[self::BASE . 'api'] = $this->doc('Api', ['organisation' => ['$ref' => 'organisation']]);
		$root = new RefDocument($this->doc('Catalogue', ['api' => ['$ref' => 'api']]), self::BASE . 'catalogue');

		$run = $this->batch()->plan($root, $this->request(['api' => ['mode' => 'imported']], [self::BASE . 'organisation' => 'don-organisation']));

		$this->assertCount(2, $run->schemas);
		$this->assertSame('don-organisation', $run->schemas[1]['properties']['organisation']['$ref']);
		$this->assertSame('related-object', $run->schemas[1]['properties']['organisation']['objectConfiguration']['handling']);
	}

	public function testInlineNestsTheReferencedProperties(): void {
		$this->documents[self::BASE . 'address'] = $this->doc('Address', ['street' => ['type' => 'string']]);
		$root = new RefDocument($this->doc('Person', ['addresses' => ['type' => 'array', 'items' => ['$ref' => 'address']]]), self::BASE . 'person');

		$run = $this->batch()->plan($root, $this->request(['addresses' => ['mode' => 'inline']]));

		$this->assertCount(1, $run->schemas);
		$this->assertSame(['street' => ['type' => 'string']], $run->schemas[0]['properties']['addresses']['items']['properties']);
	}

	private function parentReference(): array {
		return [
			'kind' => 'allOf', 'property' => 'allOf:Parent', 'ref' => 'https://static.developer.overheid.nl/schemas/don/parent', 'resolvedUrl' => self::BASE . 'parent',
			'title' => 'Parent', 'array' => false, 'suggested' => 'imported', 'inherited' => ['type', 'title'],
		];
	}

	public function testAnAllOfParentIsImportedAndLinkedByDefault(): void {
		$this->documents[self::BASE . 'parent'] = $this->doc('Parent', ['type' => ['type' => 'string']]);
		$run = new \OCA\OpenRegister\Service\SchemaImport\Ref\BatchRun($this->request([]));

		$this->batch()->around([$this->parentReference()], $run);

		$this->assertSame(['don-parent'], $run->parents);
		$this->assertSame(['type', 'title'], $run->inherited);
		$this->assertSame([], $run->root);
		$this->assertSame(['don-parent'], array_column($run->schemas, 'slug'));
	}

	public function testAnInlinedAllOfParentIsNeitherImportedNorLinked(): void {
		$run = new \OCA\OpenRegister\Service\SchemaImport\Ref\BatchRun($this->request(['allOf:Parent' => ['mode' => 'inline']]));

		$this->batch()->around([$this->parentReference()], $run);

		$this->assertSame([], $run->parents);
		$this->assertSame([], $run->inherited);
		$this->assertSame([], $run->schemas);
		$this->assertSame([], $this->fetched);
	}

	public function testAnAllOfParentBoundToAnExistingSchemaLinksThatSlug(): void {
		$run = new \OCA\OpenRegister\Service\SchemaImport\Ref\BatchRun($this->request(['allOf:Parent' => ['mode' => 'bound', 'schema' => 'problem-details']]));

		$this->batch()->around([$this->parentReference()], $run);

		$this->assertSame(['problem-details'], $run->parents);
		$this->assertSame([], $run->schemas);
	}
}
