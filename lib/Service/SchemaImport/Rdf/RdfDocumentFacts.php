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
     * The version the document names of itself, if any.
     *
     * @param Graph $graph The graph.
     *
     * @return string|null The version.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    public function named(Graph $graph): ?string
    {
        return $this->versions->of(graph: $graph);
    }//end named()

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
        return $this->pinnedVersion(document: $document, named: $this->named(graph: $graph));
    }//end version()

    /**
     * The upstream version for a known version (the document's own or its release index's), else
     * the ETag, else a hash prefix; a floating URL is pinned to the known version.
     *
     * @param FetchedDocument $document The fetched document.
     * @param string|null     $named    The known version, if any.
     *
     * @return UpstreamVersion The version.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
     */
    public function pinnedVersion(FetchedDocument $document, ?string $named): UpstreamVersion
    {
        $version = ($named ?? $document->etag ?? substr(hash('sha256', $document->body), 0, 12));

        return new UpstreamVersion(
            record: [
                'version'   => (string) $version,
                'url'       => $this->pinned(url: $document->url, version: $named),
                'etag'      => $document->etag,
                'commit'    => null,
                'fetchedAt' => gmdate('c'),
            ]
        );
    }//end pinnedVersion()

    /**
     * The document URL with a floating `/version/latest/` path pinned to the version the document names.
     *
     * @param string      $url     The URL the document came from.
     * @param string|null $version The version the document names, if any.
     *
     * @return string The URL, pinned when it floated and the document named its version.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
     */
    private function pinned(string $url, ?string $version): string
    {
        if ($version === null || str_contains($url, '/version/latest/') === false || preg_match('/^[0-9][0-9A-Za-z.\-]*$/', $version) !== 1) {
            return $url;
        }

        return str_replace('/version/latest/', '/version/'.$version.'/', $url);
    }//end pinned()
}//end class
