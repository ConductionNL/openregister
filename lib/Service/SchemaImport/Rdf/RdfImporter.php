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

use EasyRdf\Graph;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\BrowseResult;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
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
     * The parser.
     *
     * @var RdfDocumentParser
     */
    private readonly RdfDocumentParser $parser;

    /**
     * The document version reader.
     *
     * @var RdfDocumentVersion
     */
    private readonly RdfDocumentVersion $versions;

    /**
     * Constructor.
     *
     * @param SchemaDocumentFetcher $fetcher The guarded fetcher.
     */
    public function __construct(
        private readonly SchemaDocumentFetcher $fetcher,
    ) {
        $this->parser   = new RdfDocumentParser();
        $this->versions = new RdfDocumentVersion();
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
        [$document, $graph] = $this->load(provider: $provider);
        $classes            = count((new RdfClassIndex())->search(graph: $graph, query: ''));

        return new ProbeResult(
            record: [
                'reachable' => true,
                'message'   => sprintf('%s answered with %d classes.', $provider->title, $classes),
                'detail'    => ['classes' => $classes, 'upstreamVersion' => $this->versionOf(document: $document, graph: $graph)],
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
        [$document, $graph] = $this->load(provider: $provider);
        $labels             = new RdfLabels(languages: $this->languagesOf(provider: $provider));
        $rows               = (new RdfClassIndex(labels: $labels))->search(graph: $graph, query: $query->query);

        return $query->pageOf(
            candidates: $rows,
            upstreamVersion: $this->versionOf(document: $document, graph: $graph)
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
     * @throws SchemaImportException When the class is not in the document.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    #[\Override]
    public function import(SourceReference $source, ImportOptions $options): ImportedSchema
    {
        $provider           = $source->provider;
        [$document, $graph] = $this->load(provider: $provider);
        $iri                = $this->classIri(graph: $graph, reference: $source->reference);

        $draftOptions = new RdfDraftOptions(
            record: [
                'preferShapes'     => (($provider->config['preferShapes'] ?? true) !== false),
                'shapes'           => $this->shapesOf(provider: $provider),
                'includeAncestors' => $options->includeAncestors,
                'labelLanguages'   => $this->languagesOf(provider: $provider),
            ]
        );
        $draft        = (new RdfClassDraft(options: $draftOptions))->draft(graph: $graph, classIri: $iri);

        [$properties, $unknown] = $this->subset(properties: ($draft['properties'] ?? []), options: $options);

        return new ImportedSchema(
            record: [
                'heading'          => new ImportedSchemaHeading(title: (string) $draft['title'], description: (string) $draft['description']),
                'definition'       => new ImportedSchemaDefinition(properties: $properties, jsonld: ($draft['jsonld'] ?? [])),
                'importSource'     => $this->importSource(document: $document, graph: $graph, iri: $iri, properties: $properties, fileName: (string) ($provider->config['fileName'] ?? '')),
                'unknownRequested' => $unknown,
                'warnings'         => ($draft['warnings'] ?? []),
                'references'       => ($draft['references'] ?? []),
                'license'          => $provider->license,
            ]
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
        [$document, $graph] = $this->load(provider: $provider);
        return $this->versionOf(document: $document, graph: $graph);
    }//end upstreamVersion()

    /**
     * Fetches and parses the provider document.
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return array{0: FetchedDocument, 1: Graph} The document and its graph.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function load(SchemaProvider $provider): array
    {
        $document = $this->documentOf(provider: $provider);
        $graph    = $this->parser->parse(
            body: $document->body,
            options: array_filter(['format' => (string) ($provider->config['format'] ?? 'auto'), 'url' => $document->url], static fn (string $value): bool => $value !== '')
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
    private function shapesOf(SchemaProvider $provider): ?Graph
    {
        $url = ($provider->config['shapesUrl'] ?? null);
        if (is_string($url) === false || $url === '') {
            return null;
        }

        $document = $this->fetcher->get(provider: $provider, url: $url);
        return $this->parser->parse(body: $document->body, options: ['url' => $document->url]);
    }//end shapesOf()

    /**
     * The label languages of a provider, nl then en by default.
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return array<int, string> The language codes.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function languagesOf(SchemaProvider $provider): array
    {
        $languages = ($provider->config['labelLanguages'] ?? null);
        if (is_array($languages) === true && $languages !== []) {
            return array_values(array_map('strval', $languages));
        }

        return ['nl', 'en'];
    }//end languagesOf()

    /**
     * Resolves a reference (full IRI, or a bare name) to a class IRI of the document.
     *
     * @param Graph  $graph     The graph.
     * @param string $reference The reference.
     *
     * @return string The class IRI.
     *
     * @throws SchemaImportException When no class matches.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) SchemaImportException is built through its named constructor.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function classIri(Graph $graph, string $reference): string
    {
        $rows = (new RdfClassIndex())->search(graph: $graph, query: '');
        $name = (new RdfLocalName())->of(iri: $reference);
        foreach ($rows as $row) {
            if ($row['id'] === $reference) {
                return $reference;
            }
        }

        foreach ($rows as $row) {
            if ((new RdfLocalName())->of(iri: (string) $row['id']) === $name) {
                return (string) $row['id'];
            }
        }

        throw SchemaImportException::unknownReference($reference, self::DIALECT);
    }//end classIri()

    /**
     * Narrows the properties to the requested subset.
     *
     * @param array<string, array<string, mixed>> $properties The mapped properties.
     * @param ImportOptions                       $options    The options.
     *
     * @return array{0: array<string, array<string, mixed>>, 1: array<int, string>} The kept properties and the unknown names.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function subset(array $properties, ImportOptions $options): array
    {
        if ($options->hasSubset() === false) {
            return [$properties, []];
        }

        $kept    = [];
        $unknown = [];
        foreach ($options->propertySubset as $name) {
            if (isset($properties[$name]) === true) {
                $kept[$name] = $properties[$name];
                continue;
            }

            $unknown[] = $name;
        }

        return [$kept, $unknown];
    }//end subset()

    /**
     * The provenance block.
     *
     * @param FetchedDocument      $document   The fetched document.
     * @param Graph                $graph      The graph.
     * @param string               $iri        The class IRI.
     * @param array<string, mixed> $properties The mapped properties (the three-way merge baseline).
     * @param string               $fileName   The uploaded file name, empty for a fetched document.
     *
     * @return array<string, mixed> The importSource block.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function importSource(FetchedDocument $document, Graph $graph, string $iri, array $properties, string $fileName=''): array
    {
        return [
            'dialect'         => self::DIALECT,
            'reference'       => $iri,
            'url'             => $document->url,
            'upstream'        => [
                'version'  => $this->versionOf(document: $document, graph: $graph)->version,
                'etag'     => $document->etag,
                'sha256'   => hash('sha256', $document->body),
                'fileName' => $fileName,
            ],
            'importedAt'      => gmdate('c'),
            'baseline'        => $properties,
        ];
    }//end importSource()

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
    private function versionOf(FetchedDocument $document, Graph $graph): UpstreamVersion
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
    }//end versionOf()
}//end class
