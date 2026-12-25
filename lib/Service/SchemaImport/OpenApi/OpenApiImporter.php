<?php

/**
 * Schema import: OpenAPI dialect importer (openapi-document providers).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\OpenApi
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

namespace OCA\OpenRegister\Service\SchemaImport\OpenApi;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\BrowseResult;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\MappedSchema;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\SchemaDocumentMapper;
use OCA\OpenRegister\Service\SchemaImport\ProbeResult;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\SchemaDialectImporter;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Reads the `components.schemas` of an OpenAPI 3 document (JSON or YAML).
 *
 * A reference is `<document url>#/components/schemas/<Name>`. Local `#/components/schemas/*`
 * references become entries of the reference plan, `nullable` is handled by the
 * OpenRegister guard (dropped with a warning).
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A dialect importer touches the fetch, ref and result value objects.
 * @SuppressWarnings(PHPMD.StaticAccess) SchemaImportException::unknownReference and Yaml::parse are the shared entry points.
 */
class OpenApiImporter implements SchemaDialectImporter
{
    public const DIALECT = 'openapi';

    private const COMPONENT = '#/components/schemas/';

    /**
     * @param SchemaDocumentFetcher $fetcher Guarded, cached fetcher.
     * @param SchemaDocumentMapper  $mapper  Object schema to properties.
     */
    public function __construct(
        private readonly SchemaDocumentFetcher $fetcher,
        private readonly SchemaDocumentMapper $mapper,
    ) {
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
        $count   = count($this->components(decoded: $this->load(provider: $provider)['decoded']));
        $message = sprintf('%s answered with an OpenAPI document (%d schemas).', $provider->title, $count);
        return new ProbeResult(record: ['reachable' => true, 'message' => $message, 'detail' => ['schemas' => $count]]);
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
        $loaded = $this->load(provider: $provider);
        $rows   = [];
        foreach ($this->components(decoded: $loaded['decoded']) as $name => $component) {
            $row = [
                'id' => $this->url(provider: $provider) . self::COMPONENT . $name,
                'label' => (string) ($component['title'] ?? $name),
                'description' => (string) ($component['description'] ?? ''),
                'kind' => 'schema',
            ];
            if ($query->query === '' || str_contains(strtolower($row['label']), strtolower($query->query)) === true) {
                $rows[] = $row;
            }
        }

        return $query->pageOf(candidates: $rows, upstreamVersion: $this->versionOf(document: $loaded['fetched']));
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
        $provider = $source->provider;
        $prefix   = $this->url(provider: $provider) . self::COMPONENT;
        if (str_starts_with($source->reference, $prefix) === false) {
            throw SchemaImportException::unknownReference($source->reference, self::DIALECT);
        }

        $name       = rawurldecode(substr($source->reference, strlen($prefix)));
        $loaded     = $this->load(provider: $provider);
        $component  = ($this->components(decoded: $loaded['decoded'])[$name] ?? null);
        if ($component === null) {
            throw SchemaImportException::unknownReference($source->reference, self::DIALECT);
        }

        return $this->mapped(source: $source, found: $loaded + ['name' => $name, 'component' => $component]);
    }//end import()

    /**
     * Map one found component into the imported schema.
     *
     * @param SourceReference      $source The provider and reference.
     * @param array<string, mixed> $found  The loaded document (fetched, decoded) with the component and its name.
     *
     * @return ImportedSchema The mapped schema with warnings and references.
     */
    private function mapped(SourceReference $source, array $found): ImportedSchema
    {
        $fetchUrl = $found['fetched']->url;
        $document = $found['component'] + ['components' => $found['decoded']['components']];
        $upstream = $this->versionOf(document: $found['fetched'])->toArray();
        $upstream['url'] = $fetchUrl . self::COMPONENT . $found['name'];
        $mapped   = ['dialect' => self::DIALECT, 'name' => $found['name'], 'target' => $found['component'], 'fetchUrl' => $fetchUrl];
        $mapped  += ['resolution' => $this->mapper->map(provider: $source->provider, document: $document, fetchUrl: $fetchUrl)];
        return MappedSchema::of(source: $source, mapped: $mapped + ['upstream' => $upstream]);
    }//end mapped()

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
        return $this->versionOf(document: $this->load(provider: $provider)['fetched']);
    }//end upstreamVersion()

    /**
     * @param SchemaProvider $provider An openapi-document provider.
     *
     * @return string Its configured document URL.
     */
    private function url(SchemaProvider $provider): string
    {
        return (string) ($provider->config['url'] ?? '');
    }//end url()

    /**
     * Fetch and decode the OpenAPI document (JSON, else YAML).
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return array{fetched: FetchedDocument, decoded: array<string, mixed>} The raw and decoded document.
     *
     * @throws SchemaFetchException When it cannot be fetched or is no OpenAPI document.
     */
    private function load(SchemaProvider $provider): array
    {
        $fetched = $this->fetcher->get(provider: $provider, url: $this->url(provider: $provider));
        $decoded = json_decode($fetched->body, true);
        if (is_array($decoded) === false && class_exists(Yaml::class) === true) {
            $decoded = $this->yaml(body: $fetched->body);
        }

        if (is_array($decoded) === false || isset($decoded['components']['schemas']) === false) {
            throw $this->unsupported(url: $fetched->url);
        }

        return ['fetched' => $fetched, 'decoded' => $decoded];
    }//end load()

    /**
     * The refusal for a document that is not in this dialect.
     *
     * @param string $url The document URL.
     *
     * @return SchemaFetchException The 422 `unsupported_format` error.
     */
    private function unsupported(string $url): SchemaFetchException
    {
        return new SchemaFetchException(
            record: [
                'errorCode' => 'unsupported_format',
                'httpStatus' => 422,
                'message' => 'This document is not an OpenAPI 3 document with components.schemas.',
                'detail' => ['url' => $url],
            ]
        );
    }//end unsupported()

    /**
     * @param string $body The document text.
     *
     * @return mixed The parsed YAML, null when it does not parse.
     */
    private function yaml(string $body): mixed
    {
        try {
            return Yaml::parse($body);
        } catch (Throwable) {
            return null;
        }
    }//end yaml()

    /**
     * @param array<string, mixed> $decoded The OpenAPI document.
     *
     * @return array<string, array<string, mixed>> Object components by name.
     */
    private function components(array $decoded): array
    {
        $found = [];
        foreach ((array) ($decoded['components']['schemas'] ?? []) as $name => $component) {
            $isObject = is_array($component) === true && (isset($component['properties']) === true || isset($component['allOf']) === true);
            if ($isObject === true || (is_array($component) === true && ($component['type'] ?? '') === 'object')) {
                $found[(string) $name] = $component;
            }
        }

        return $found;
    }//end components()

    /**
     * @param FetchedDocument $document The fetched document.
     *
     * @return UpstreamVersion Version from its ETag or Last-Modified, else a content hash.
     */
    private function versionOf(FetchedDocument $document): UpstreamVersion
    {
        $version = ($document->etag ?? $document->lastModified ?? substr(hash('sha256', $document->body), 0, 12));
        return new UpstreamVersion(
            record: [
                'version' => trim($version, '"'),
                'url' => $document->url,
                'etag' => $document->etag,
                'fetchedAt' => gmdate('c'),
            ]
        );
    }//end versionOf()
}//end class
