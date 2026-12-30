<?php

/**
 * Schema import: the imported schema a document importer returns for one mapped document.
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

use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;

/**
 * Builds the imported schema, with its provenance block, from a mapped JSON Schema or OpenAPI document.
 *
 * Both document importers return the same shape: title and description from the document (the
 * name as fallback title), the mapped properties, and an `importSource` block naming the dialect,
 * the reference, the fetch URL and the upstream version.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
 */
final class MappedSchema
{
    /**
     * Build the imported schema.
     *
     * @param SourceReference      $source The provider and reference.
     * @param array<string, mixed> $mapped The mapped document: dialect, name, target, resolution, fetchUrl, upstream.
     *
     * @return ImportedSchema The mapped schema with warnings and references.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
     */
    public static function of(SourceReference $source, array $mapped): ImportedSchema
    {
        $target     = $mapped['target'];
        $title      = (string) ($target['title'] ?? $mapped['name']);
        $resolution = $mapped['resolution'];
        $record     = [
            'heading' => new ImportedSchemaHeading(title: $title, description: (string) ($target['description'] ?? '')),
            'definition' => new ImportedSchemaDefinition(properties: $resolution->properties, jsonld: []),
            'importSource' => self::importSource(source: $source, mapped: $mapped),
            'warnings' => $resolution->warnings,
            'references' => $resolution->references,
            'license' => $source->provider->license,
        ];
        return new ImportedSchema(record: $record);
    }//end of()

    /**
     * The `configuration.importSource` provenance block.
     *
     * @param SourceReference      $source The provider and reference.
     * @param array<string, mixed> $mapped The mapped document: dialect, resolution, fetchUrl, upstream.
     *
     * @return array<string, mixed> The block.
     */
    private static function importSource(SourceReference $source, array $mapped): array
    {
        return [
            'dialect' => $mapped['dialect'],
            'reference' => $source->reference,
            'url' => $mapped['fetchUrl'],
            'upstream' => $mapped['upstream'],
            'importedAt' => gmdate('c'),
            'baseline' => $mapped['resolution']->properties,
        ];
    }//end importSource()
}//end class
