<?php

/**
 * OpenRegister RDF Source Reader
 *
 * Fetches (or takes the uploaded body of) a provider's RDF document and parses it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;

use EasyRdf\Graph;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Reads the document of an RDF provider: live through the guarded fetcher, or the uploaded body.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfSourceReader
{

    /**
     * The parser.
     *
     * @var RdfDocumentParser
     */
    private readonly RdfDocumentParser $parser;

    /**
     * Constructor.
     *
     * @param SchemaDocumentFetcher $fetcher The guarded fetcher.
     */
    public function __construct(
        private readonly SchemaDocumentFetcher $fetcher,
    ) {
        $this->parser = new RdfDocumentParser();
    }//end __construct()

    /**
     * Fetches and parses the provider document.
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return array{0: FetchedDocument, 1: Graph} The document and its graph.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    public function load(SchemaProvider $provider): array
    {
        $document = $this->documentOf(provider: $provider);
        $graph    = $this->parser->parse(
            body: $document->body,
            options: array_filter(
                ['format' => (string) ($provider->config['format'] ?? 'auto'), 'url' => $document->url],
                static fn (string $value): bool => $value !== ''
            )
        );

        return [$document, $graph];
    }//end load()

    /**
     * The provider's document: the uploaded body of an upload provider, else the live fetch.
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return FetchedDocument The document.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function documentOf(SchemaProvider $provider): FetchedDocument
    {
        if ($provider->kind === RdfUpload::KIND) {
            return new FetchedDocument(
                record: [
                    'url'          => '',
                    'body'         => (string) ($provider->config['body'] ?? ''),
                    'contentType'  => null,
                    'etag'         => null,
                    'lastModified' => null,
                    'source'       => 'upload',
                ]
            );
        }

        return $this->fetcher->get(provider: $provider, url: (string) ($provider->config['url'] ?? ''));
    }//end documentOf()

    /**
     * The shapes graph of a provider with a `shapesUrl`.
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return Graph|null The graph, or null without a shapesUrl.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    public function shapes(SchemaProvider $provider): ?Graph
    {
        $url = ($provider->config['shapesUrl'] ?? null);
        if (is_string($url) === false || $url === '') {
            return null;
        }

        $document = $this->fetcher->get(provider: $provider, url: $url);
        return $this->parser->parse(body: $document->body, options: ['url' => $document->url]);
    }//end shapes()

    /**
     * The latest release the provider's release index names, for a document that names none.
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return string|null The version, or null without an index or a match.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
     */
    public function released(SchemaProvider $provider): ?string
    {
        if ($provider->kind === RdfUpload::KIND) {
            return null;
        }

        return (new RdfReleaseIndex(fetcher: $this->fetcher))->latest(provider: $provider);
    }//end released()
}//end class
