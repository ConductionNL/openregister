<?php

/**
 * Tests for the OpenAPI importer over a petstore document.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\OpenApi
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


namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\OpenApi;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\SchemaDocumentMapper;
use OCA\OpenRegister\Service\SchemaImport\OpenApi\OpenApiImporter;
use OCA\OpenRegister\Service\SchemaImport\OpenRegisterMapper;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
 */
class OpenApiImporterTest extends TestCase {

	private const URL = 'https://example.com/petstore.json';

	private function provider(): SchemaProvider {
		return SchemaProvider::fromArray(['id' => 'petstore', 'kind' => 'openapi-document', 'title' => 'Petstore', 'config' => ['url' => self::URL]]);
	}

	private function importer(string $body): OpenApiImporter {
		$fetcher = $this->createMock(SchemaDocumentFetcher::class);
		$fetcher->method('get')->willReturn(new FetchedDocument(['url' => self::URL, 'body' => $body, 'contentType' => 'application/json', 'etag' => '"v7"', 'lastModified' => null, 'source' => 'live']));
		$bound = new class implements BoundSchemaLookup {

			public function slugForUpstreamUrl(string $url): ?string {
				return null;
			}
		};
		$mapper = new SchemaDocumentMapper(new RefResolver(new RefUrl(), new RefHostPolicy(new FetchUrlGuard(static function (string $url): void {
		}))), $bound);
		return new OpenApiImporter($fetcher, $mapper);
	}

	private function petstore(): string {
		return (string) file_get_contents(__DIR__ . '/../../../../fixtures/schema-import/openapi/petstore.json');
	}

	private function ref(string $name): SourceReference {
		return new SourceReference($this->provider(), self::URL . '#/components/schemas/' . $name);
	}

	public function testBrowseListsObjectComponentsOnly(): void {
		$result = $this->importer($this->petstore())->browse($this->provider(), BrowseQuery::fromArray([]));

		$this->assertSame(['Pet', 'Category', 'Dog'], array_column($result->items, 'label'));
		$this->assertSame(self::URL . '#/components/schemas/Pet', $result->items[0]['id']);
		$this->assertSame('v7', $result->upstreamVersion->version);
	}

	public function testPetKeepsItsCategoryAsAReferenceAndInlinesTheStatusEnum(): void {
		$result = $this->importer($this->petstore())->import($this->ref('Pet'), ImportOptions::fromArray([]));

		$this->assertSame(['Category'], array_map(static fn (array $r): string => $r['title'], $result->references));
		$this->assertSame(self::URL . '#/components/schemas/Category', $result->references[0]['resolvedUrl']);
		$this->assertSame(['available', 'sold'], $result->properties['status']['enum']);
		$this->assertTrue($result->properties['name']['required']);
		$this->assertArrayNotHasKey('required', $result->properties['id']);
	}

	public function testNullableIsDroppedByTheGuardWithAWarning(): void {
		$result  = $this->importer($this->petstore())->import($this->ref('Pet'), ImportOptions::fromArray([]));
		$guarded = (new OpenRegisterMapper())->guard($result->properties);

		$this->assertArrayNotHasKey('nullable', $guarded->properties['nickname']);
		$this->assertContains(OpenRegisterMapper::NULLABLE_WARNING, array_column($guarded->warnings, 'message'));
	}

	public function testAllOfMembersAreMergedIntoOnePropertyList(): void {
		$result = $this->importer($this->petstore())->import($this->ref('Dog'), ImportOptions::fromArray([]));

		$this->assertSame(['id', 'name', 'nickname', 'category', 'status', 'bark'], array_keys($result->properties));
	}

	public function testProvenanceNamesTheComponentUrl(): void {
		$result = $this->importer($this->petstore())->import($this->ref('Category'), ImportOptions::fromArray([]));

		$this->assertSame('openapi', $result->importSource['dialect']);
		$this->assertSame(self::URL . '#/components/schemas/Category', $result->importSource['upstream']['url']);
	}

	public function testAnUnknownComponentIsAReferenceError(): void {
		$this->expectException(SchemaImportException::class);
		$this->importer($this->petstore())->import($this->ref('Missing'), ImportOptions::fromArray([]));
	}

	public function testAnOpenApiDocumentWithoutSchemasIsRefused(): void {
		$this->expectException(SchemaFetchException::class);
		$this->importer('{"openapi":"3.0.0"}')->probe($this->provider());
	}

}
