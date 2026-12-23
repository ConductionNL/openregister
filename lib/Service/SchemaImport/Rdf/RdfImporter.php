<?php

/**
 * OpenRegister RDF Importer
 *
 * Reads an RDF vocabulary (Turtle or JSON-LD) from a provider URL and maps one class to a schema.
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

use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\BrowseResult;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\ProbeResult;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\SchemaDialectImporter;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;

/**
 * The live importer of the `rdf` dialect (kinds rdf-vocabulary and rdf-upload).
 *
 * The document is always fetched live through the guarded fetcher; a parse error answers
 * rdf_parse_failed (422) with line and column.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfImporter implements SchemaDialectImporter
{

    /**
     * The dialect key.
     *
     * @var string
     */
    public const DIALECT = 'rdf';

    /**
     * Fetches and parses a provider's document.
     *
     * @var RdfSourceReader
     */
    private readonly RdfSourceReader $reader;

    /**
     * Maps a class of the parsed document to an imported schema.
     *
     * @var RdfSchemaBuilder
     */
    private readonly RdfSchemaBuilder $builder;

    /**
     * The class list and version of a document.
     *
     * @var RdfDocumentFacts
     */
    private readonly RdfDocumentFacts $facts;

    /**
     * Constructor.
     *
     * @param RdfSourceReader $reader The reader of a provider's document (container-injected).
     */
    public function __construct(
        RdfSourceReader $reader,
    ) {
        $this->reader  = $reader;
        $this->builder = new RdfSchemaBuilder();
        $this->facts   = new RdfDocumentFacts();
    }//end __construct()

    /**
     * The dialect this importer reads.
     *
     * @return string The dialect key.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    #[\Override]
    public function dialect(): string
    {
        return self::DIALECT;
    }//end dialect()

    /**
     * Fetches and parses the provider's document and counts its classes.
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return ProbeResult The result.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    #[\Override]
    public function probe(SchemaProvider $provider): ProbeResult
    {
        [$document, $graph] = $this->reader->load(provider: $provider);
        $classes            = count($this->facts->classes(graph: $graph, provider: $provider, query: ''));

        return new ProbeResult(
            record: [
                'reachable' => true,
                'message'   => sprintf('%s answered with %d classes.', $provider->title, $classes),
                'detail'    => [
                    'classes'         => $classes,
                    'upstreamVersion' => $this->versionOf(provider: $provider, loaded: [$document, $graph]),
                ],
            ]
        );
    }//end probe()

    /**
     * Lists the classes of the document, filtered by the query.
     *
     * @param SchemaProvider $provider The provider.
     * @param BrowseQuery    $query    The query.
     *
     * @return BrowseResult One page of classes.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    #[\Override]
    public function browse(SchemaProvider $provider, BrowseQuery $query): BrowseResult
    {
        [$document, $graph] = $this->reader->load(provider: $provider);
        $rows               = $this->facts->classes(graph: $graph, provider: $provider, query: $query->query);

        return $query->pageOf(
            candidates: $rows,
            upstreamVersion: $this->versionOf(provider: $provider, loaded: [$document, $graph])
        );
    }//end browse()

    /**
     * Maps one class to an imported schema.
     *
     * @param SourceReference $source  The provider and class IRI.
     * @param ImportOptions   $options The options (property subset, ancestors).
     *
     * @return ImportedSchema The schema.
     *
     * @throws \OCA\OpenRegister\Exception\SchemaImportException When the class is not in the document.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    #[\Override]
    public function import(SourceReference $source, ImportOptions $options): ImportedSchema
    {
        $provider           = $source->provider;
        [$document, $graph] = $this->reader->load(provider: $provider);
        $version            = $this->versionOf(provider: $provider, loaded: [$document, $graph])->version;

        return $this->builder->build(
            source: $source,
            options: $options,
            parsed: ['document' => $document, 'graph' => $graph, 'shapes' => $this->reader->shapes(provider: $provider), 'version' => $version]
        );
    }//end import()

    /**
     * The upstream version of the provider's document.
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return UpstreamVersion The version.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    #[\Override]
    public function upstreamVersion(SchemaProvider $provider): UpstreamVersion
    {
        [$document, $graph] = $this->reader->load(provider: $provider);
        return $this->versionOf(provider: $provider, loaded: [$document, $graph]);
    }//end upstreamVersion()

    /**
     * The upstream version, asking the provider's release index only when the document names none.
     *
     * @param SchemaProvider                                       $provider The provider.
     * @param array{0: \OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument, 1: \EasyRdf\Graph} $loaded The document and its graph.
     *
     * @return UpstreamVersion The version.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
     */
    private function versionOf(SchemaProvider $provider, array $loaded): UpstreamVersion
    {
        [$document, $graph] = $loaded;
        $named = ($this->facts->named(graph: $graph) ?? $this->reader->released(provider: $provider));

        return $this->facts->pinnedVersion(document: $document, named: $named);
    }//end versionOf()

}//end class
