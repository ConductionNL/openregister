<?php

/**
 * Version of a fetched document and the unsupported-format refusal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use PHPUnit\Framework\TestCase;

/**
 * Covers FetchedDocument::version and SchemaFetchException::unsupportedFormat.
 */
class FetchedDocumentVersionTest extends TestCase
{
    /**
     * @param string|null $etag         The ETag.
     * @param string|null $lastModified The Last-Modified header.
     *
     * @return FetchedDocument A document with a fixed body.
     */
    private function document(?string $etag, ?string $lastModified): FetchedDocument
    {
        return new FetchedDocument(
            record: [
                'url' => 'https://example.test/a.json',
                'body' => '{"a":1}',
                'contentType' => 'application/json',
                'etag' => $etag,
                'lastModified' => $lastModified,
                'source' => 'live',
            ]
        );
    }//end document()

    /**
     * The ETag wins and loses its quotes.
     *
     * @return void
     */
    public function testVersionPrefersTheEtagWithoutQuotes(): void
    {
        $version = $this->document(etag: '"abc"', lastModified: 'Mon')->version()->toArray();
        self::assertSame('abc', $version['version']);
        self::assertSame('https://example.test/a.json', $version['url']);
    }//end testVersionPrefersTheEtagWithoutQuotes()

    /**
     * Without validators the version is a content hash.
     *
     * @return void
     */
    public function testVersionFallsBackToTheLastModifiedThenAHash(): void
    {
        self::assertSame('Mon', $this->document(etag: null, lastModified: 'Mon')->version()->toArray()['version']);
        $hash = $this->document(etag: null, lastModified: null)->version()->toArray()['version'];
        self::assertSame(substr(hash('sha256', '{"a":1}'), 0, 12), $hash);
    }//end testVersionFallsBackToTheLastModifiedThenAHash()

    /**
     * The refusal is a 422 naming the URL.
     *
     * @return void
     */
    public function testUnsupportedFormatIsA422WithTheUrl(): void
    {
        $error = SchemaFetchException::unsupportedFormat(message: 'Not JSON.', url: 'https://example.test/x');
        self::assertSame('unsupported_format', $error->errorCode);
        self::assertSame(422, $error->httpStatus);
        self::assertSame(['url' => 'https://example.test/x'], $error->detail);
        self::assertSame('Not JSON.', $error->getMessage());
    }//end testUnsupportedFormatIsA422WithTheUrl()
}//end class
