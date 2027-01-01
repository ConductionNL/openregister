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
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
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
        $rows   = $this->matching(rows: $this->rows(provider: $provider, decoded: $loaded['decoded']), query: $query->query);
        return $query->pageOf(candidates: $rows, upstreamVersion: $loaded['fetched']->version());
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
        $upstream = $found['fetched']->version()->toArray();
        $upstream['url'] = $fetchUrl . self::COMPONENT . $found['name'];
        $mapped   = ['dialect' => self::DIALECT, 'name' => $found['name'], 'target' => $found['component'], 'fetchUrl' => $fetchUrl];
        $resolved = $this->mapper->map(provider: $source->provider, source: new RefDocument(document: $document, fetchUrl: $fetchUrl));
        $mapped  += ['resolution' => $resolved];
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
        return $this->load(provider: $provider)['fetched']->version();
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
            $message = 'This document is not an OpenAPI 3 document with components.schemas.';
            throw SchemaFetchException::unsupportedFormat(message: $message, url: $fetched->url);
        }

        return ['fetched' => $fetched, 'decoded' => $decoded];
    }//end load()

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
     * One browse row per object component.
     *
     * @param SchemaProvider       $provider The provider.
     * @param array<string, mixed> $decoded  The OpenAPI document.
     *
     * @return array<int, array<string, string>> The rows.
     */
    private function rows(SchemaProvider $provider, array $decoded): array
    {
        $rows = [];
        foreach ($this->components(decoded: $decoded) as $name => $component) {
            $rows[] = [
                'id' => $this->url(provider: $provider) . self::COMPONENT . $name,
                'label' => (string) ($component['title'] ?? $name),
                'description' => (string) ($component['description'] ?? ''),
                'kind' => 'schema',
            ];
        }

        return $rows;
    }//end rows()

    /**
     * The rows whose label contains the search term (all rows when it is empty).
     *
     * @param array<int, array<string, string>> $rows  The rows.
     * @param string                            $query The search term.
     *
     * @return array<int, array<string, string>> The matching rows.
     */
    private function matching(array $rows, string $query): array
    {
        $needle = strtolower($query);
        return array_values(array_filter($rows, static fn (array $row): bool => str_contains(strtolower($row['label']), $needle)));
    }//end matching()

    /**
     * @param mixed $component A `components.schemas` entry.
     *
     * @return bool Whether it describes an object.
     */
    private function isObject(mixed $component): bool
    {
        if (is_array($component) === false) {
            return false;
        }

        return isset($component['properties']) === true || isset($component['allOf']) === true || ($component['type'] ?? '') === 'object';
    }//end isObject()

    /**
     * @param array<string, mixed> $decoded The OpenAPI document.
     *
     * @return array<string, array<string, mixed>> Object components by name.
     */
    private function components(array $decoded): array
    {
        $found = [];
        foreach ((array) ($decoded['components']['schemas'] ?? []) as $name => $component) {
            if ($this->isObject(component: $component) === true) {
                $found[(string) $name] = $component;
            }
        }

        return $found;
    }//end components()
}//end class
