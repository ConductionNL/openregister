<?php

/**
 * Unit tests for RdfReleaseIndex.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Rdf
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

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Rdf;

use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfReleaseIndex;
use PHPUnit\Framework\TestCase;

/**
 * The release index pins a document that names no version of its own.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfReleaseIndex
 * @uses \OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument
 * @uses \OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
 */
class RdfReleaseIndexTest extends TestCase {

	private function fetcherReturning(string $body, ?string &$askedUrl=null): SchemaDocumentFetcher {
		$fetcher = $this->createMock(SchemaDocumentFetcher::class);
		$fetcher->method('get')->willReturnCallback(
			static function (SchemaProvider $provider, string $url) use ($body, &$askedUrl): FetchedDocument {
				$askedUrl = $url;
				return new FetchedDocument([
					'url' => $url, 'body' => $body, 'contentType' => 'text/html',
					'etag' => null, 'lastModified' => null, 'source' => 'live',
				]);
			}
		);
		return $fetcher;
	}

	private function recordedIndex(): string {
		return (string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/schemaorg-releases.html');
	}

	public function testTheSchemaOrgPresetReadsTheNewestReleaseFromItsReleasePage(): void {
		$asked = null;
		$index = new RdfReleaseIndex($this->fetcherReturning($this->recordedIndex(), $asked));

		$version = $index->latest((new SchemaProviderPresets())->get('schemaorg'));

		$this->assertSame('30.1', $version);
		$this->assertSame('https://schema.org/docs/releases.html', $asked);
	}

	public function testAProviderWithoutAnIndexAsksNothing(): void {
		$fetcher = $this->createMock(SchemaDocumentFetcher::class);
		$fetcher->expects($this->never())->method('get');

		$provider = SchemaProvider::fromArray([
			'id' => 'trees', 'kind' => 'rdf-vocabulary', 'title' => 'Trees',
			'config' => ['url' => 'https://example.org/trees.ttl', 'versionIndexUrl' => 'https://example.org/releases'],
		]);

		$this->assertNull((new RdfReleaseIndex($fetcher))->latest($provider));
	}

	public function testAnUnreachableIndexGivesNoVersion(): void {
		$fetcher = $this->createMock(SchemaDocumentFetcher::class);
		$fetcher->method('get')->willThrowException(new SchemaFetchException(['errorCode' => 'provider_unreachable', 'httpStatus' => 502, 'message' => 'down']));

		$this->assertNull((new RdfReleaseIndex($fetcher))->latest((new SchemaProviderPresets())->get('schemaorg')));
	}

	public function testAPatternThatDoesNotMatchGivesNoVersion(): void {
		$index = new RdfReleaseIndex($this->createMock(SchemaDocumentFetcher::class));

		$this->assertNull($index->match('/id="v([0-9.]+)"/', '<p>no releases here</p>'));
	}

	public function testAnInvalidPatternGivesNoVersionAndNoWarning(): void {
		$index = new RdfReleaseIndex($this->createMock(SchemaDocumentFetcher::class));

		$this->assertNull($index->match('/id="v([0-9.]+"/', 'id="v30.1"'));
	}

	public function testACaptureThatIsNotAVersionIsRefused(): void {
		$index = new RdfReleaseIndex($this->createMock(SchemaDocumentFetcher::class));

		$this->assertNull($index->match('/id="([^"]+)"/', 'id="../../etc"'));
	}
}
