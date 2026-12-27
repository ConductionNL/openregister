<?php

/**
 * Schema import: maps one JSON Schema object document into register properties.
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

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefContext;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefPointer;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;

/**
 * Turns an object schema (JSON Schema or an OpenAPI component) into properties.
 *
 * `allOf` members are merged into one property list, `$ref`s are resolved by the
 * shared RefResolver (local ones inline, remote ones into the reference plan),
 * and the document's `required` list becomes `required: true` per property. The
 * OpenRegister guard (type unions, formats, presentation hints) runs afterwards.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
 */
class SchemaDocumentMapper
{
    private const DROPPED = [
        '$schema',
        '$id',
        'examples',
        'example',
        'readOnly',
        'writeOnly',
        'deprecated',
        'xml',
        'externalDocs',
        'discriminator',
    ];

    /**
     * @param RefResolver       $resolver The shared reference resolver.
     * @param BoundSchemaLookup $bound    Finds local schemas already imported from a URL.
     *
     * @spec openspec/specs/schema-import/spec.md
     */
    public function __construct(
        private readonly RefResolver $resolver,
        private readonly BoundSchemaLookup $bound,
    ) {
    }//end __construct()

    /**
     * Map one object document.
     *
     * @param SchemaProvider $provider The provider the document came from.
     * @param RefDocument    $source   The decoded object schema (with `$defs` or `components` for local refs) and the URL it was fetched from.
     *
     * @return RefResolution Properties (with `required` flags), references and warnings.
     *
     * @spec openspec/specs/schema-import/spec.md
     */
    public function map(SchemaProvider $provider, RefDocument $source): RefResolution
    {
        $document   = $source->document;
        $flattened  = $this->flattened(document: $document);
        $flat       = $flattened['schema'];
        $resolution = $this->resolver->resolve(
            document: new RefDocument(document: $flat + $this->carried(document: $document), fetchUrl: $source->fetchUrl),
            context: new RefContext(provider: $provider, bound: $this->bound)
        );

        $required = array_map('strval', (array) ($flat['required'] ?? []));
        foreach ($resolution->properties as $name => $property) {
            $resolution->properties[$name] = $this->cleaned(property: (array) $property, required: in_array((string) $name, $required, true));
        }

        $resolution->warnings = array_merge($resolution->warnings, $flattened['warnings']);
        return $resolution;
    }//end map()

    /**
     * Flatten a document and collect the notices on the way.
     *
     * @param array<string, mixed> $document The object schema, also the scope for local `$ref` members.
     *
     * @return array{schema: array<string, mixed>, warnings: array<int, mixed>} The merged schema and its notices.
     */
    private function flattened(array $document): array
    {
        $state  = new FlattenState(scope: $document);
        $schema = $this->flatten(document: $document, state: $state);
        return ['schema' => $schema, 'warnings' => $state->warnings];
    }//end flattened()

    /**
     * Merge `allOf` members into the document's own properties and required list.
     *
     * @param array<string, mixed> $document The object schema.
     * @param FlattenState         $state    The whole document (to find local `$ref` members), the nesting depth and the notices.
     *
     * @return array<string, mixed> The schema with `properties` and `required` merged.
     */
    private function flatten(array $document, FlattenState $state): array
    {
        $document += ['properties' => (array) ($document['properties'] ?? []), 'required' => (array) ($document['required'] ?? [])];
        foreach ((array) ($document['allOf'] ?? []) as $member) {
            $member = $this->member(member: (array) $member, scope: $state->scope);
            if ($member === null || $state->depth > 5) {
                $state->warnings[] = ['path' => '', 'message' => 'an allOf member could not be merged and was left out'];
                continue;
            }

            $state->depth++;
            $part = $this->flatten(document: $member, state: $state);
            $state->depth--;
            $document = $this->mergePart(document: $document, part: $part);
        }

        $state->warnings = array_merge($state->warnings, $this->unmappedVariants(document: $document));
        unset($document['allOf'], $document['oneOf'], $document['anyOf']);
        return $document;
    }//end flatten()

    /**
     * Merge one flattened allOf member: its properties after the document's own, its required names first.
     *
     * @param array<string, mixed> $document The schema being flattened.
     * @param array<string, mixed> $part     The flattened member.
     *
     * @return array<string, mixed> The schema with the member merged.
     */
    private function mergePart(array $document, array $part): array
    {
        $document['properties'] = (array) $document['properties'] + (array) $part['properties'];
        $document['required']   = array_values(array_unique(array_merge((array) $part['required'], (array) $document['required'])));
        return $document;
    }//end mergePart()

    /**
     * Notices for the `oneOf` / `anyOf` keywords the mapping leaves out.
     *
     * @param array<string, mixed> $document The schema.
     *
     * @return array<int, array{path: string, message: string}> One notice per keyword present.
     */
    private function unmappedVariants(array $document): array
    {
        $notices = [];
        foreach (['oneOf', 'anyOf'] as $keyword) {
            if (isset($document[$keyword]) === true) {
                $notices[] = ['path' => '', 'message' => sprintf('%s is not mapped; choose the variant after importing', $keyword)];
            }
        }

        return $notices;
    }//end unmappedVariants()

    /**
     * An allOf member as an inline schema: a local `$ref` is looked up, anything else is used as is.
     *
     * @param array<string, mixed> $member The allOf member.
     * @param array<string, mixed> $scope  The whole document.
     *
     * @return array<string, mixed>|null The member, or null when it cannot be found locally.
     */
    private function member(array $member, array $scope): ?array
    {
        if (isset($member['$ref']) === false) {
            return $member;
        }

        if (str_starts_with((string) $member['$ref'], '#') === false) {
            return null;
        }

        return (new RefPointer())->find(document: $scope, ref: (string) $member['$ref']);
    }//end member()

    /**
     * The parts of the document that local `$ref`s point into.
     *
     * @param array<string, mixed> $document The document.
     *
     * @return array<string, mixed> `$id`, `$defs`, `definitions` and `components`.
     */
    private function carried(array $document): array
    {
        return array_intersect_key($document, array_flip(['$id', '$defs', 'definitions', 'components']));
    }//end carried()

    /**
     * One property without annotation keys the register does not use.
     *
     * @param array<string, mixed> $property The resolved property.
     * @param bool                 $required Whether the document lists it as required.
     *
     * @return array<string, mixed> The property.
     */
    private function cleaned(array $property, bool $required): array
    {
        $property = array_diff_key($property, array_flip(self::DROPPED));
        if ($required === true) {
            $property['required'] = true;
        }

        return $property;
    }//end cleaned()
}//end class
