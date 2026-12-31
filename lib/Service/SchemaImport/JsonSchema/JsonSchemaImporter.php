<?php

/**
 * Schema import: JSON Schema dialect importer (json-schema-url and json-schema-tree providers).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\JsonSchema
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

namespace OCA\OpenRegister\Service\SchemaImport\JsonSchema;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\BrowseResult;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchOptions;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\ProbeResult;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefPointer;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use OCA\OpenRegister\Service\SchemaImport\SchemaDialectImporter;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;

/**
 * Reads JSON Schema from a document URL (`json-schema-url`) or a GitHub folder (`json-schema-tree`).
 *
 * A reference is the document URL (url kind) or its path under the provider path (tree kind),
 * optionally followed by a `#/$defs/<Name>` pointer to import one definition.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A dialect importer touches the fetch, ref and result value objects.
 * @SuppressWarnings(PHPMD.StaticAccess) SchemaImportException::unknownReference is the shared named constructor.
 */
class JsonSchemaImporter implements SchemaDialectImporter
{
    public const DIALECT = 'json-schema';

    private const TREE = 'json-schema-tree';

    /**
     * Reads the document identity and the provider's id rewrite.
     *
     * @var RefUrl
     */
    private readonly RefUrl $urls;

    /**
     * @param SchemaDocumentFetcher $fetcher Guarded, cached fetcher.
     * @param SchemaDocumentMapper  $mapper  Object schema to properties.
     * @param GithubTreeListing     $tree    GitHub trees listing for tree providers.
     */
    public function __construct(
        private readonly SchemaDocumentFetcher $fetcher,
        private readonly SchemaDocumentMapper $mapper,
        private readonly GithubTreeListing $tree,
    ) {
        $this->urls = new RefUrl();
    }//end __construct()

    /**
     * The dialect identifier.
     *
     * @return string The dialect key.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
     */
    #[\Override]
    public function dialect(): string
    {
        return self::DIALECT;
    }//end dialect()

    /**
     * Test the provider's reachability. Never writes.
     *
     * @param SchemaProvider $provider The provider to probe.
     *
     * @return ProbeResult Whether it answered, with counts.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
     */
    #[\Override]
    public function probe(SchemaProvider $provider): ProbeResult
    {
        if ($provider->kind === self::TREE) {
            $count   = count($this->tree->files(provider: $provider));
            $message = sprintf('%s answered with %d schema files.', $provider->title, $count);
            $detail  = ['files' => $count, 'upstreamVersion' => $this->tree->version(provider: $provider)->toArray()];
            return new ProbeResult(record: ['reachable' => true, 'message' => $message, 'detail' => $detail]);
        }

        $document = $this->load(provider: $provider, url: $this->documentUrl(provider: $provider));
        $count    = count($this->definitions(document: $document['decoded']));
        $message  = sprintf('%s answered with a schema document (%d definitions).', $provider->title, $count);
        return new ProbeResult(record: ['reachable' => true, 'message' => $message, 'detail' => ['definitions' => $count]]);
    }//end probe()

    /**
     * Search or walk the provider.
     *
     * @param SchemaProvider $provider The provider to browse.
     * @param BrowseQuery    $query    Search term, folder and page.
     *
     * @return BrowseResult One page of candidates.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
     */
    #[\Override]
    public function browse(SchemaProvider $provider, BrowseQuery $query): BrowseResult
    {
        if ($provider->kind === self::TREE) {
            return $query->pageOf(
                candidates: $this->tree->candidates(provider: $provider, query: $query),
                upstreamVersion: $this->tree->version(provider: $provider)
            );
        }

        $url      = $this->documentUrl(provider: $provider);
        $document = $this->load(provider: $provider, url: $url);
        $rows     = $this->matching(rows: $this->rows(document: $document['decoded'], url: $url), query: $query->query);
        return $query->pageOf(candidates: $rows, upstreamVersion: $document['fetched']->version());
    }//end browse()

    /**
     * Map one reference into a register schema without persisting it.
     *
     * @param SourceReference $source  The provider and reference.
     * @param ImportOptions   $options Import options.
     *
     * @return ImportedSchema The mapped schema with warnings and references.
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface passes the options; a whole-document import has none to apply.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
     */
    #[\Override]
    public function import(SourceReference $source, ImportOptions $options): ImportedSchema
    {
        $pointer = (string) (explode('#', $source->reference, 2)[1] ?? '');
        $notes  = [];
        $loaded = $this->loadListed(source: $source, notes: $notes);
        [$target, $name] = $this->picked(loaded: $loaded['decoded'], source: $source);
        $fetchUrl   = $loaded['fetched']->url;
        $resolution = $this->mapper->map(provider: $source->provider, source: new RefDocument(document: $target, fetchUrl: $fetchUrl));
        $resolution->warnings = array_merge($resolution->warnings, $notes);
        $upstream   = $this->upstreamOf(source: $source, loaded: $loaded + ['pointer' => $pointer]);
        $mapped     = ['dialect' => self::DIALECT, 'name' => $name, 'target' => $target, 'resolution' => $resolution];
        return MappedSchema::of(source: $source, mapped: $mapped + ['fetchUrl' => $fetchUrl, 'upstream' => $upstream]);
    }//end import()

    /**
     * The document, or the definition the reference's pointer finds in it, with its name.
     *
     * @param array<string, mixed> $loaded The decoded document.
     * @param SourceReference      $source The provider and reference.
     *
     * @return array{0: array<string, mixed>, 1: string} The target schema and its name.
     */
    private function picked(array $loaded, SourceReference $source): array
    {
        $file    = explode('#', $source->reference, 2)[0];
        $pointer = (string) substr($source->reference, (strlen($file) + 1));
        if (str_contains($source->reference, '#') === false || $pointer === '') {
            return [$loaded, $this->nameOf(file: $file)];
        }

        return [$this->definition(document: $loaded, reference: $source->reference), basename($pointer)];
    }//end picked()

    /**
     * The upstream block of an imported document: its version and canonical URL, with the pointer.
     *
     * @param SourceReference                                                                $source The provider and reference.
     * @param array{fetched: FetchedDocument, decoded: array<string, mixed>, pointer: string} $loaded The loaded document and the pointer.
     *
     * @return array<string, mixed> The upstream block.
     */
    private function upstreamOf(SourceReference $source, array $loaded): array
    {
        $provider = $source->provider;
        $upstream = $this->versionFor(provider: $provider, fetched: $loaded['fetched'])->toArray();
        $upstream['url'] = $this->canonical(provider: $provider, loaded: $loaded);
        if ($loaded['pointer'] !== '') {
            $upstream['url'] .= '#' . $loaded['pointer'];
        }

        return $upstream;
    }//end upstreamOf()

    /**
     * The upstream version the provider is at now.
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return UpstreamVersion The current version.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
     */
    #[\Override]
    public function upstreamVersion(SchemaProvider $provider): UpstreamVersion
    {
        if ($provider->kind === self::TREE) {
            return $this->tree->version(provider: $provider);
        }

        return $this->load(provider: $provider, url: $this->documentUrl(provider: $provider))['fetched']->version();
    }//end upstreamVersion()

    /**
     * Load a listed document; a tree file the published site does not have yet is read from the repository.
     *
     * @param SourceReference   $source The provider and the listed file (or document URL) before any `#` pointer.
     * @param array<int, mixed> $notes  Receives the "served from the repository" notice.
     *
     * @return array{fetched: FetchedDocument, decoded: array<string, mixed>} The raw and decoded document.
     *
     * @throws SchemaFetchException When neither the published site nor the repository has it.
     */
    private function loadListed(SourceReference $source, array &$notes): array
    {
        $provider = $source->provider;
        $file     = explode('#', $source->reference, 2)[0];
        try {
            return $this->load(provider: $provider, url: $this->fetchUrl(provider: $provider, file: $file));
        } catch (SchemaFetchException $error) {
            if ($provider->kind !== self::TREE || $error->errorCode !== 'reference_not_found') {
                throw $error;
            }
        }

        return $this->fromRepository(source: $source, notes: $notes);
    }//end loadListed()

    /**
     * Read a listed file from the repository at the listed commit, with the notice that says so.
     *
     * @param SourceReference   $source The provider and the listed file.
     * @param array<int, mixed> $notes  Receives the "served from the repository" notice.
     *
     * @return array{fetched: FetchedDocument, decoded: array<string, mixed>} The raw and decoded document.
     *
     * @throws SchemaFetchException When the repository does not have it either.
     */
    private function fromRepository(SourceReference $source, array &$notes): array
    {
        $file    = explode('#', $source->reference, 2)[0];
        $url     = $this->tree->repositoryUrlOf(provider: $source->provider, file: ltrim($file, '/'));
        $message = 'served from the repository, not yet published on the static site';
        $notes[] = ['code' => 'served_from_repository', 'path' => '', 'message' => $message, 'resolvedUrl' => $url];
        return $this->load(provider: $source->provider, url: $url);
    }//end fromRepository()

    /**
     * Fetch and decode one document with the provider's Accept header.
     *
     * @param SchemaProvider $provider The provider.
     * @param string         $url      The document URL.
     *
     * @return array{fetched: FetchedDocument, decoded: array<string, mixed>} The raw and decoded document.
     *
     * @throws SchemaFetchException When it cannot be fetched or is no JSON object.
     */
    private function load(SchemaProvider $provider, string $url): array
    {
        $accept  = $provider->config['accept'] ?? null;
        $record  = ['url' => $url, 'accept' => $accept];
        if (is_string($accept) === false) {
            $record['accept'] = null;
        }

        $fetched = $this->fetcher->fetch(provider: $provider, options: new FetchOptions(record: $record));
        $decoded = json_decode($fetched->body, true);
        if (is_array($decoded) === false) {
            throw SchemaFetchException::unsupportedFormat(message: 'This document is not a JSON schema.', url: $url);
        }

        return ['fetched' => $fetched, 'decoded' => $decoded];
    }//end load()

    /**
     * @param SchemaProvider $provider A json-schema-url provider.
     *
     * @return string Its configured document URL.
     */
    private function documentUrl(SchemaProvider $provider): string
    {
        return (string) ($provider->config['url'] ?? '');
    }//end documentUrl()

    /**
     * Where a reference's document is fetched from.
     *
     * @param SchemaProvider $provider The provider.
     * @param string         $file     The reference without its pointer.
     *
     * @return string The URL.
     *
     * @throws SchemaImportException When a url provider is asked for another document.
     * @throws SchemaFetchException  When a tree provider is asked for a folder, which is no schema file.
     */
    private function fetchUrl(SchemaProvider $provider, string $file): string
    {
        if ($provider->kind === self::TREE) {
            if (str_ends_with($file, '.json') === false) {
                throw SchemaFetchException::notASchema(reference: $file);
            }

            return $this->tree->urlOf(provider: $provider, file: ltrim($file, '/'));
        }

        if ($file !== $this->documentUrl(provider: $provider)) {
            throw SchemaImportException::unknownReference($file, self::DIALECT);
        }

        return $file;
    }//end fetchUrl()

    /**
     * The object definitions (`$defs`, then `definitions`) of a document, keyed by their path under the root (`$defs/<name>`, `definitions/<name>`).
     *
     * @param array<string, mixed> $document The decoded document.
     *
     * @return array<string, array<string, mixed>> Definitions that are objects, by path.
     */
    private function definitions(array $document): array
    {
        $found = [];
        foreach (['$defs', 'definitions'] as $key) {
            foreach ((array) ($document[$key] ?? []) as $name => $definition) {
                if ($this->isObject(definition: $definition) === true) {
                    $found[$key . '/' . $name] = $definition;
                }
            }
        }

        return $found;
    }//end definitions()

    /**
     * @param mixed $definition A `$defs` or `definitions` entry.
     *
     * @return bool Whether it describes an object.
     */
    private function isObject(mixed $definition): bool
    {
        if (is_array($definition) === false) {
            return false;
        }

        return isset($definition['properties']) === true || ($definition['type'] ?? '') === 'object';
    }//end isObject()

    /**
     * @param array<string, mixed> $document  The decoded document.
     * @param string               $reference The full reference (`<file>#/$defs/<Name>`), also for the error.
     *
     * @return array<string, mixed> The definition with the document's `$defs` carried along.
     *
     * @throws SchemaImportException When the pointer finds nothing.
     */
    private function definition(array $document, string $reference): array
    {
        $found = (new RefPointer())->find(document: $document, ref: '#' . explode('#', $reference, 2)[1]);
        if ($found === null) {
            throw SchemaImportException::unknownReference($reference, self::DIALECT);
        }

        return $found + array_intersect_key($document, array_flip(['$id', '$defs', 'definitions']));
    }//end definition()

    /**
     * Browse rows of a single document: the document itself and each object definition.
     *
     * @param array<string, mixed> $document The decoded document.
     * @param string               $url      The document URL.
     *
     * @return array<int, array<string, string>> The rows.
     */
    private function rows(array $document, string $url): array
    {
        $rows = [];
        if (isset($document['properties']) === true) {
            $rows[] = $this->row(id: $url, definition: $document + ['title' => $this->nameOf(file: $url)]);
        }

        foreach ($this->definitions(document: $document) as $path => $definition) {
            $rows[] = $this->row(id: $url . '#/' . $path, definition: $definition + ['title' => substr($path, (strpos($path, '/') + 1))]);
        }

        return $rows;
    }//end rows()

    /**
     * The rows whose label or id contains the search term (all rows when it is empty).
     *
     * @param array<int, array<string, string>> $rows  The rows.
     * @param string                            $query The search term.
     *
     * @return array<int, array<string, string>> The matching rows.
     */
    private function matching(array $rows, string $query): array
    {
        $needle = strtolower($query);
        $match  = static fn (array $row): bool => str_contains(strtolower($row['label'] . ' ' . $row['id']), $needle);
        return array_values(array_filter($rows, $match));
    }//end matching()

    /**
     * One browse row.
     *
     * @param string               $id         The reference.
     * @param array<string, mixed> $definition The schema it points at, with its fallback `title` filled in.
     *
     * @return array<string, string> The row.
     */
    private function row(string $id, array $definition): array
    {
        return [
            'id' => $id,
            'label' => (string) $definition['title'],
            'description' => (string) ($definition['description'] ?? ''),
            'kind' => 'schema',
        ];
    }//end row()

    /**
     * The identity URL of a document: its `$id` (or fetch URL) after the provider's `idRewrite`.
     *
     * @param SchemaProvider                                                  $provider The provider.
     * @param array{fetched: FetchedDocument, decoded: array<string, mixed>} $loaded   The loaded document.
     *
     * @return string The URL a bound schema is matched on.
     */
    private function canonical(SchemaProvider $provider, array $loaded): string
    {
        return $this->urls->rewrite(url: $this->urls->base(document: $loaded['decoded'], fetchUrl: $loaded['fetched']->url), provider: $provider);
    }//end canonical()

    /**
     * @param string $file A path or URL.
     *
     * @return string Its file name without `.schema.json` or `.json`.
     */
    private function nameOf(string $file): string
    {
        return (string) preg_replace('/(\.schema)?\.json$/', '', basename($file));
    }//end nameOf()

    /**
     * @param SchemaProvider $provider The provider.
     * @param FetchedDocument $fetched The fetched document.
     *
     * @return UpstreamVersion The head commit for a tree, the document's validators otherwise.
     */
    private function versionFor(SchemaProvider $provider, FetchedDocument $fetched): UpstreamVersion
    {
        if ($provider->kind === self::TREE) {
            return $this->tree->version(provider: $provider);
        }

        return $fetched->version();
    }//end versionFor()
}//end class
