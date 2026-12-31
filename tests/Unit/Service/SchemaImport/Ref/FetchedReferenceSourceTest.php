<?php

/**
 * Unit test for the fetched reference source (L1.5).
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

use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Ref\FetchedReferenceSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-003: a referenced document is fetched through the guarded fetcher; a fragment answers
 * the local definition with the document's $id and definitions; a non-JSON body is refused.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\FetchedReferenceSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefPointer::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets::class)]
class FetchedReferenceSourceTest extends TestCase {

	private const URL = 'https://static.developer.overheid.nl/schemas/don/api';

	private function source(string $body): FetchedReferenceSource {
		$fetcher = $this->createMock(SchemaDocumentFetcher::class);
		$fetcher->expects($this->once())->method('get')
			->with($this->anything(), self::URL)
			->willReturn(new FetchedDocument(['url' => self::URL, 'body' => $body, 'contentType' => 'application/json', 'etag' => null, 'lastModified' => null, 'source' => 'live']));
		return new FetchedReferenceSource($fetcher);
	}

	public function testTheWholeDocumentIsAnswered(): void {
		$provider = (new SchemaProviderPresets())->get('don');
		$this->assertNotNull($provider);
		$document = $this->source('{"title":"Api","properties":{}}')->document($provider, self::URL);

		$this->assertSame(['title' => 'Api', 'properties' => []], $document->document);
		$this->assertSame(self::URL, $document->fetchUrl);
	}

	public function testAFragmentAnswersTheDefinitionWithTheDocumentsDefinitions(): void {
		$provider = (new SchemaProviderPresets())->get('don');
		$this->assertNotNull($provider);
		$body     = '{"$id":"' . self::URL . '","$defs":{"Contact":{"type":"object","properties":{"name":{"type":"string"}}}},"title":"Api"}';
		$document = $this->source($body)->document($provider, self::URL . '#/$defs/Contact');

		$this->assertSame('object', $document->document['type']);
		$this->assertSame(self::URL, $document->document['$id']);
		$this->assertArrayHasKey('Contact', $document->document['$defs']);
		$this->assertArrayNotHasKey('title', $document->document);
	}

	public function testANonJsonBodyIsRefused(): void {
		$provider = (new SchemaProviderPresets())->get('don');
		$this->assertNotNull($provider);

		$this->expectException(SchemaFetchException::class);
		$this->source('<html>')->document($provider, self::URL);
	}
}
