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
     * @param SourceReference      $source The provider and class reference.
     * @param array<string, mixed> $parsed document (FetchedDocument), graph (Graph), shapes (Graph|null), version (string)
     *                                     and options (ImportOptions).
     *
     * @return ImportedSchema The schema.
     *
     * @throws SchemaImportException When the class is not in the document.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    public function build(SourceReference $source, array $parsed): ImportedSchema
    {
        $provider = $source->provider;
        $options  = $parsed['options'];
        $iri      = (new RdfClassResolver())->resolve(graph: $parsed['graph'], reference: $source->reference);
        $drafter  = new RdfClassDraft(options: $this->draftOptions(provider: $provider, parsed: $parsed));
        $draft    = $drafter->draft(graph: $parsed['graph'], classIri: $iri);

        $marked = $this->markedRequired(properties: ($draft['properties'] ?? []), required: ($draft['required'] ?? []));
        [$properties, $unknown] = $this->subset(properties: $marked, options: $options);
        $provenance = ['version' => $parsed['version'], 'iri' => $iri, 'properties' => $properties];
        $provenance['fileName'] = ($provider->config['fileName'] ?? '');
        $parts      = ['properties' => $properties, 'unknown' => $unknown, 'license' => $provider->license];
        $parts['importSource'] = $this->importSource(document: $parsed['document'], provenance: $provenance);

        return $this->schemaOf(draft: $draft, parts: $parts);
    }//end build()

    /**
     * The draft options a provider and the import options ask for.
     *
     * @param SchemaProvider       $provider The provider.
     * @param array<string, mixed> $parsed   The parsed document: shapes is the parsed shapes graph, if the provider names
     *                                       one, and options the import options.
     *
     * @return RdfDraftOptions The draft options.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function draftOptions(SchemaProvider $provider, array $parsed): RdfDraftOptions
    {
        $options = $parsed['options'];
        return new RdfDraftOptions(
            record: [
                'preferShapes'        => (($provider->config['preferShapes'] ?? true) !== false),
                'shapes'              => $parsed['shapes'],
                'includeAncestors'    => $options->includeAncestors,
                'arraysWhenUnbounded' => (($provider->config['arraysWhenUnbounded'] ?? false) === true),
                'labelLanguages'      => $this->languagesOf(provider: $provider),
            ]
        );
    }//end draftOptions()

    /**
     * The imported schema of a draft.
     *
     * @param array<string, mixed> $draft The class draft.
     * @param array<string, mixed> $parts properties (the kept subset), unknown, importSource and license.
     *
     * @return ImportedSchema The schema.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function schemaOf(array $draft, array $parts): ImportedSchema
    {
        return new ImportedSchema(
            record: [
                'heading'          => new ImportedSchemaHeading(title: (string) $draft['title'], description: (string) $draft['description']),
                'definition'       => new ImportedSchemaDefinition(properties: $parts['properties'], jsonld: ($draft['jsonld'] ?? [])),
                'importSource'     => $parts['importSource'],
                'unknownRequested' => $parts['unknown'],
                'warnings'         => ($draft['warnings'] ?? []),
                'references'       => ($draft['references'] ?? []),
                'license'          => $parts['license'],
                'configuration'    => ($draft['configuration'] ?? []),
            ]
        );
    }//end schemaOf()

    /**
     * The properties with `required: true` on each one the draft lists as required, the flag the import path reads.
     *
     * @param array<string, array<string, mixed>> $properties The mapped properties.
     * @param array<int, string>                  $required   The names the shape or class marks required.
     *
     * @return array<string, array<string, mixed>> The properties.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function markedRequired(array $properties, array $required): array
    {
        foreach ($required as $name) {
            if (isset($properties[$name]) === true) {
                $properties[$name]['required'] = true;
            }
        }

        return $properties;
    }//end markedRequired()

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

        // Kept in the requested order, with the mapped definitions.
        $wanted = array_flip($options->propertySubset);
        $kept   = array_intersect_key(array_replace($wanted, $properties), $properties, $wanted);

        return [$kept, array_values(array_diff($options->propertySubset, array_keys($properties)))];
    }//end subset()

    /**
     * The provenance block.
     *
     * @param FetchedDocument      $document   The fetched document.
     * @param array<string, mixed> $provenance version (upstream), iri (class), properties (the three-way merge baseline)
     *                                         and fileName (empty for a fetched document).
     *
     * @return array<string, mixed> The importSource block.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function importSource(FetchedDocument $document, array $provenance): array
    {
        $upstream = ['version' => $provenance['version'], 'etag' => $document->etag, 'fileName' => (string) $provenance['fileName']];
        $upstream['sha256'] = hash('sha256', $document->body);

        return [
            'dialect'    => RdfImporter::DIALECT,
            'reference'  => $provenance['iri'],
            'url'        => $document->url,
            'upstream'   => $upstream,
            'importedAt' => gmdate('c'),
            'baseline'   => $provenance['properties'],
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
