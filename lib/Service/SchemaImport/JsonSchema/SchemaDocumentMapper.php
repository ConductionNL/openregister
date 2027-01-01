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
use OCA\OpenRegister\Service\SchemaImport\Ref\RefOrigin;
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
        $flattened  = $this->flattened(source: $source, provider: $provider);
        $merged     = new RefDocument(document: $flattened['schema'] + $this->carried(document: $source->document), fetchUrl: $source->fetchUrl);
        $resolution = $this->resolver->resolve(document: $merged, context: new RefContext(provider: $provider, bound: $this->bound));

        $cleaner = new PropertyCleaner();
        $resolution->properties = $cleaner->all(properties: $resolution->properties, required: (array) ($flattened['schema']['required'] ?? []));
        return $this->withExtras(resolution: $resolution, extras: $this->extras(flattened: $flattened, cleaner: $cleaner));
    }//end map()

    /**
     * The notices and allOf parent references the mapping adds to the resolution.
     *
     * @param array<string, mixed> $flattened The flattened document: warnings and parents.
     * @param PropertyCleaner      $cleaner   The cleaner that reported the dropped keywords.
     *
     * @return array<string, array<int, mixed>> `warnings` and `references`.
     */
    private function extras(array $flattened, PropertyCleaner $cleaner): array
    {
        return [
            'warnings' => array_merge($flattened['warnings'], $cleaner->warnings),
            'references' => $this->parentReferences(parents: $flattened['parents']),
        ];
    }//end extras()

    /**
     * The resolution with the notices and the allOf parent references of the mapping added.
     *
     * @param RefResolution        $resolution The resolution.
     * @param array<string, mixed> $extras     The `warnings` and `references` to add.
     *
     * @return RefResolution The resolution.
     */
    private function withExtras(RefResolution $resolution, array $extras): RefResolution
    {
        $resolution->warnings   = array_merge($resolution->warnings, $extras['warnings']);
        $resolution->references = array_merge($resolution->references, $extras['references']);
        return $resolution;
    }//end withExtras()

    /**
     * Flatten a document and collect the notices on the way.
     *
     * @param RefDocument    $source   The document (also the scope for local `$ref` members) with its fetch URL.
     * @param SchemaProvider $provider The provider it came from.
     *
     * @return array{schema: array<string, mixed>, warnings: array<int, mixed>, parents: array<int, array>} Schema, notices, parents.
     */
    private function flattened(RefDocument $source, SchemaProvider $provider): array
    {
        $state  = new FlattenState(scope: $source->document, source: $source, provider: $provider);
        $schema = $this->flatten(document: $source->document, state: $state);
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
        return array_map(fn (array $parent): array => $this->parentReference(parent: $parent), $parents);
    }//end parentReferences()

    /**
     * The reference-list entry of one remote allOf parent.
     *
     * @param array<string, mixed> $parent The parent fetched while flattening.
     *
     * @return array<string, mixed> The entry, kind `allOf`.
     */
    private function parentReference(array $parent): array
    {
        $entry = ['kind' => 'allOf', 'property' => 'allOf:'.$parent['title'], 'array' => false, 'suggested' => 'imported'];
        return $entry + array_intersect_key($parent, array_flip(['ref', 'resolvedUrl', 'title', 'inherited']));
    }//end parentReference()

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
        $first     = count($state->parents);
        $own       = array_map('strval', array_keys($document['properties']));
        $document  = $this->withMembers(document: $document, state: $state);

        $state->warnings = array_merge($state->warnings, $this->unmappedVariants(document: $document));
        $state->childWins(first: $first, own: $own);
        unset($document['allOf'], $document['oneOf'], $document['anyOf']);
        return $document;
    }//end flatten()

    /**
     * Merge every `allOf` member of the document into it.
     *
     * @param array<string, mixed> $document The object schema.
     * @param FlattenState         $state    The scope, the nesting depth and the notices.
     *
     * @return array<string, mixed> The schema with its members merged.
     */
    private function withMembers(array $document, FlattenState $state): array
    {
        foreach ((array) ($document['allOf'] ?? []) as $member) {
            $part = $this->flattenedMember(member: (array) $member, state: $state);
            if ($part !== null) {
                $document = $this->mergePart(document: $document, part: $part);
            }
        }

        return $document;
    }//end withMembers()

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

        $brought = count($state->parents) > $before;
        $part    = $this->flattenedDeeper(document: $resolved, state: $state);
        if ($brought === true) {
            $state->parents[$before]['inherited'] = array_map('strval', array_keys((array) ($part['properties'] ?? [])));
        }

        return $part;
    }//end flattenedMember()

    /**
     * Flatten a member one level down.
     *
     * @param array<string, mixed> $document The resolved member.
     * @param FlattenState         $state    The scope, the nesting depth and the notices.
     *
     * @return array<string, mixed> The flattened member.
     */
    private function flattenedDeeper(array $document, FlattenState $state): array
    {
        $state->depth++;
        $part = $this->flatten(document: $document, state: $state);
        $state->depth--;
        return $part;
    }//end flattenedDeeper()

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
        $origin = $state->origin();
        if ($origin === null) {
            return null;
        }

        $url = $this->resolver->allowedUrl(origin: $origin, ref: $ref);
        if ($url === null) {
            return null;
        }

        $parent = ['ref' => $ref, 'resolvedUrl' => $url];
        return $state->noted(parent: $parent, document: $this->fetchedParent(origin: $origin, url: $url));
    }//end remoteMember()

    /**
     * Fetch an allowed remote parent.
     *
     * @param RefOrigin $origin The document and provider the `$ref` is read from.
     * @param string    $url    The parent's resolved URL.
     *
     * @return array<string, mixed>|null The parent schema, or null when it cannot be fetched.
     */
    private function fetchedParent(RefOrigin $origin, string $url): ?array
    {
        try {
            return $this->source?->document(provider: $origin->provider, url: $url)->document;
        } catch (SchemaFetchException) {
            return null;
        }
    }//end fetchedParent()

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
}//end class
