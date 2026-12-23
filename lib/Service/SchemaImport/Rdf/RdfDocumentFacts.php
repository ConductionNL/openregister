<?php

/**
 * OpenRegister RDF Document Facts
 *
 * The class list and the upstream version of a parsed document.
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
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;

/**
 * Counts and lists the classes and names the version of a document.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfDocumentFacts
{

    /**
     * The document version reader.
     *
     * @var RdfDocumentVersion
     */
    private readonly RdfDocumentVersion $versions;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->versions = new RdfDocumentVersion();
    }//end __construct()

    /**
     * The classes that match a search, labelled in the provider's language order.
     *
     * @param Graph          $graph    The parsed document.
     * @param SchemaProvider $provider The provider (its labelLanguages).
     * @param string         $query    The search text, empty for every class.
     *
     * @return array<int, array<string, mixed>> The rows.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    public function classes(Graph $graph, SchemaProvider $provider, string $query): array
    {
        $labels = new RdfLabels(languages: (new RdfSchemaBuilder())->languagesOf(provider: $provider));
        return (new RdfClassIndex(labels: $labels))->search(graph: $graph, query: $query);
    }//end classes()

    /**
     * The upstream version: the document's own, else its ETag, else a hash prefix.
     *
     * @param FetchedDocument $document The fetched document.
     * @param Graph           $graph    The graph.
     *
     * @return UpstreamVersion The version.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    public function version(FetchedDocument $document, Graph $graph): UpstreamVersion
    {
        $version = ($this->versions->of(graph: $graph) ?? $document->etag ?? substr(hash('sha256', $document->body), 0, 12));

        return new UpstreamVersion(
            record: [
                'version'   => (string) $version,
                'url'       => $document->url,
                'etag'      => $document->etag,
                'commit'    => null,
                'fetchedAt' => gmdate('c'),
            ]
        );
    }//end version()

}//end class
