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

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefContext;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefPointer;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceSource;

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
     * @param ReferenceSource|null $source Fetches a remote allOf parent (guarded); without it a remote parent is left out.
     *
     * @spec openspec/specs/schema-import/spec.md
     */
    public function __construct(
        private readonly RefResolver $resolver,
        private readonly BoundSchemaLookup $bound,
        private readonly ?ReferenceSource $source = null,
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
        $flattened  = $this->flattened(document: $document, source: $source, provider: $provider);
        $flat       = $flattened['schema'];
        $resolution = $this->resolver->resolve(
            document: new RefDocument(document: $flat + $this->carried(document: $document), fetchUrl: $source->fetchUrl),
            context: new RefContext(provider: $provider, bound: $this->bound)
        );

        $dropped = [];
        $resolution->properties = $this->cleanedAll(
            properties: $resolution->properties,
            required: (array) ($flat['required'] ?? []),
            warnings: $dropped
        );
        $resolution->warnings   = array_merge($resolution->warnings, $flattened['warnings'], $dropped);
        $resolution->references = array_merge($resolution->references, $this->parentReferences(parents: $flattened['parents']));
        return $resolution;
    }//end map()

    /**
     * Clean every resolved property, flagging the ones the schema requires.
     *
     * @param array<string, mixed> $properties The resolved properties.
     * @param array<int, mixed>    $required   The required property names.
     * @param array<int, mixed>    $warnings   Receives one entry per dropped keyword.
     *
     * @return array<string, mixed> The cleaned properties.
     */
    private function cleanedAll(array $properties, array $required, array &$warnings): array
    {
        $names = array_map('strval', $required);
        foreach ($properties as $name => $property) {
            $properties[$name] = $this->cleaned(
                property: (array) $property,
                required: in_array((string) $name, $names, true),
                path: 'properties.'.$name,
                warnings: $warnings
            );
        }

        return $properties;
    }//end cleanedAll()

    /**
     * Flatten a document and collect the notices on the way.
     *
     * @param array<string, mixed> $document The object schema, also the scope for local `$ref` members.
     * @param RefDocument          $source   The document with its fetch URL.
     * @param SchemaProvider       $provider The provider it came from.
     *
     * @return array{schema: array<string, mixed>, warnings: array<int, mixed>, parents: array<int, array>} Schema, notices, parents.
     */
    private function flattened(array $document, RefDocument $source, SchemaProvider $provider): array
    {
        $state  = new FlattenState(scope: $document, source: $source, provider: $provider);
        $schema = $this->flatten(document: $document, state: $state);
        return ['schema' => $schema, 'warnings' => $state->warnings, 'parents' => $state->parents];
    }//end flattened()

    /**
     * The reference-list entries of the remote allOf parents: import the parent too and link it (the default), use an existing schema, or inline it.
     *
     * @param array<int, array<string, mixed>> $parents The parents fetched while flattening.
     *
     * @return array<int, array<string, mixed>> One entry per parent, kind `allOf`.
     */
    private function parentReferences(array $parents): array
    {
        return array_map(
            static fn (array $parent): array => [
                'kind' => 'allOf',
                'property' => 'allOf:' . $parent['title'],
                'ref' => $parent['ref'],
                'resolvedUrl' => $parent['resolvedUrl'],
                'title' => $parent['title'],
                'array' => false,
                'suggested' => 'imported',
                'inherited' => $parent['inherited'],
            ],
            $parents
        );
    }//end parentReferences()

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
            $part = $this->flattenedMember(member: (array) $member, state: $state);
            if ($part !== null) {
                $document = $this->mergePart(document: $document, part: $part);
            }
        }

        $state->warnings = array_merge($state->warnings, $this->unmappedVariants(document: $document));
        unset($document['allOf'], $document['oneOf'], $document['anyOf']);
        return $document;
    }//end flatten()

    /**
     * Flatten one allOf member, or note that it was left out.
     *
     * @param array<string, mixed> $member The allOf member.
     * @param FlattenState         $state  The scope, the nesting depth and the notices.
     *
     * @return array<string, mixed>|null The flattened member, or null when it could not be merged.
     */
    private function flattenedMember(array $member, FlattenState $state): ?array
    {
        $before   = count($state->parents);
        $resolved = $this->member(member: $member, state: $state);
        if ($resolved === null || $state->depth > 5) {
            $state->warnings[] = ['path' => '', 'message' => 'an allOf member could not be merged and was left out'];
            return null;
        }

        $state->depth++;
        $part = $this->flatten(document: $resolved, state: $state);
        $state->depth--;
        if (count($state->parents) > $before) {
            $state->parents[$before]['inherited'] = array_map('strval', array_keys((array) ($part['properties'] ?? [])));
        }

        return $part;
    }//end flattenedMember()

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
     * An allOf member as an inline schema: a local `$ref` is looked up, a remote one is fetched, anything else is used as is.
     *
     * @param array<string, mixed> $member The allOf member.
     * @param FlattenState         $state  The whole document, its fetch URL and provider.
     *
     * @return array<string, mixed>|null The member, or null when it cannot be found or fetched.
     */
    private function member(array $member, FlattenState $state): ?array
    {
        if (isset($member['$ref']) === false) {
            return $member;
        }

        if (str_starts_with((string) $member['$ref'], '#') === false) {
            return $this->remoteMember(ref: (string) $member['$ref'], state: $state);
        }

        return (new RefPointer())->find(document: $state->scope, ref: (string) $member['$ref']);
    }//end member()

    /**
     * Fetch a remote allOf parent through the guarded source, when its host may be fetched.
     *
     * @param string       $ref   The remote `$ref`.
     * @param FlattenState $state The document, its fetch URL and provider.
     *
     * @return array<string, mixed>|null The parent schema, or null when it may not or cannot be fetched.
     */
    private function remoteMember(string $ref, FlattenState $state): ?array
    {
        if ($this->source === null || $state->source === null || $state->provider === null) {
            return null;
        }

        $url = $this->resolver->allowedUrl(document: $state->source, ref: $ref, provider: $state->provider);
        if ($url === null) {
            return null;
        }

        try {
            $document = $this->source->document(provider: $state->provider, url: $url)->document;
            $title    = (string) ($document['title'] ?? pathinfo($url, PATHINFO_FILENAME));
            $state->parents[] = ['ref' => $ref, 'resolvedUrl' => $url, 'title' => $title, 'inherited' => []];
            return $document;
        } catch (SchemaFetchException) {
            $state->warnings[] = ['code' => 'ref_unresolvable', 'path' => '', 'ref' => $ref, 'resolvedUrl' => $url];
            return null;
        }
    }//end remoteMember()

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
     * Every dropped keyword is listed in `$warnings` with its path, so nothing is lost silently.
     * A nested `required` name list becomes `required: true` on each named child, because the
     * register keeps `required` as a flag per property and the parent's own flag would overwrite a list.
     *
     * @param array<string, mixed> $property The resolved property, possibly an object or an array of objects.
     * @param bool                 $required Whether the document lists it as required.
     * @param string               $path     The property path, for the drop report.
     * @param array<int, mixed>    $warnings Receives one entry per dropped keyword.
     *
     * @return array<string, mixed> The property.
     */
    private function cleaned(array $property, bool $required, string $path, array &$warnings): array
    {
        foreach (self::DROPPED as $keyword) {
            if (array_key_exists($keyword, $property) === true) {
                $warnings[] = ['code' => 'keyword_dropped', 'path' => $path.'.'.$keyword, 'message' => sprintf('keyword "%s" dropped', $keyword)];
                unset($property[$keyword]);
            }
        }

        if (is_array($property['items'] ?? null) === true) {
            $property['items'] = $this->cleaned(property: $property['items'], required: false, path: $path.'.items', warnings: $warnings);
        }

        if (is_array($property['properties'] ?? null) === true) {
            $names = [];
            if (is_array($property['required'] ?? null) === true) {
                $names = array_map('strval', $property['required']);
            }

            unset($property['required']);
            foreach ($property['properties'] as $name => $child) {
                $property['properties'][$name] = $this->cleaned(
                    property: (array) $child,
                    required: in_array((string) $name, $names, true),
                    path: $path.'.properties.'.$name,
                    warnings: $warnings
                );
            }
        }

        if ($required === true) {
            $property['required'] = true;
        }

        return $property;
    }//end cleaned()
}//end class
