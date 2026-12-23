<?php

/**
 * OpenRegister RDF Schema Builder
 *
 * Maps one class of a parsed RDF document to an imported schema.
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
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Resolves the class, drafts it (shapes or RDFS), narrows it to the requested subset and adds provenance.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfSchemaBuilder
{

    /**
     * The imported schema of one class.
     *
     * @param SourceReference      $source  The provider and class reference.
     * @param ImportOptions        $options The options.
     * @param array<string, mixed> $parsed  document (FetchedDocument), graph (Graph), shapes (Graph|null) and version (string).
     *
     * @return ImportedSchema The schema.
     *
     * @throws SchemaImportException When the class is not in the document.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    public function build(SourceReference $source, ImportOptions $options, array $parsed): ImportedSchema
    {
        $provider = $source->provider;
        $graph    = $parsed['graph'];
        $iri      = (new RdfClassResolver())->resolve(graph: $graph, reference: $source->reference);

        $draftOptions = new RdfDraftOptions(
            record: [
                'preferShapes'     => (($provider->config['preferShapes'] ?? true) !== false),
                'shapes'           => $parsed['shapes'],
                'includeAncestors' => $options->includeAncestors,
                'arraysWhenUnbounded' => (($provider->config['arraysWhenUnbounded'] ?? false) === true),
                'labelLanguages'   => $this->languagesOf(provider: $provider),
            ]
        );
        $draft        = (new RdfClassDraft(options: $draftOptions))->draft(graph: $graph, classIri: $iri);

        [$properties, $unknown] = $this->subset(properties: ($draft['properties'] ?? []), options: $options);
        $fileName               = (string) ($provider->config['fileName'] ?? '');

        return new ImportedSchema(
            record: [
                'heading'          => new ImportedSchemaHeading(
                    title: (string) $draft['title'],
                    description: (string) $draft['description']
                ),
                'definition'       => new ImportedSchemaDefinition(properties: $properties, jsonld: ($draft['jsonld'] ?? [])),
                'importSource'     => $this->importSource(
                    document: $parsed['document'],
                    version: $parsed['version'],
                    iri: $iri,
                    properties: $properties,
                    fileName: $fileName
                ),
                'unknownRequested' => $unknown,
                'warnings'         => ($draft['warnings'] ?? []),
                'references'       => ($draft['references'] ?? []),
                'license'          => $provider->license,
            ]
        );
    }//end build()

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
     * @param string               $version    The upstream version.
     * @param string               $iri        The class IRI.
     * @param array<string, mixed> $properties The mapped properties (the three-way merge baseline).
     * @param string               $fileName   The uploaded file name, empty for a fetched document.
     *
     * @return array<string, mixed> The importSource block.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function importSource(FetchedDocument $document, string $version, string $iri, array $properties, string $fileName=''): array
    {
        return [
            'dialect'         => RdfImporter::DIALECT,
            'reference'       => $iri,
            'url'             => $document->url,
            'upstream'        => [
                'version'  => $version,
                'etag'     => $document->etag,
                'sha256'   => hash('sha256', $document->body),
                'fileName' => $fileName,
            ],
            'importedAt'      => gmdate('c'),
            'baseline'        => $properties,
        ];
    }//end importSource()

    /**
     * The label languages of a provider, nl then en by default.
     *
     * @param SchemaProvider $provider The provider.
     *
     * @return array<int, string> The language codes.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    public function languagesOf(SchemaProvider $provider): array
    {
        $languages = ($provider->config['labelLanguages'] ?? null);
        if (is_array($languages) === true && $languages !== []) {
            return array_values(array_map('strval', $languages));
        }

        return ['nl', 'en'];
    }//end languagesOf()
}//end class
