<?php

/**
 * OpenRegister ConceptResults
 *
 * Turns the object search results that {@see ConceptRepository} reads into the
 * plain arrays its callers use: one object's data with its uuid, a scheme's
 * concepts keyed by uri, and the concept that carries a given notation.
 *
 * It holds no state and touches no mapper, so the shaping can be tested on
 * its own and the repository keeps only the reading and the caching.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vocabulary
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Vocabulary;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Shapes concept search results into arrays.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */
final class ConceptResults
{
    /**
     * The concepts among the search results, keyed by their trimmed URI.
     *
     * @param array<int, mixed> $results The search results.
     *
     * @return array<string, array<string, mixed>> The concepts.
     *
     * @spec openspec/specs/skos-concept-registers/spec.md
     */
    public function keyedByUri(array $results): array
    {
        $byUri = [];
        foreach ($results as $entity) {
            $data = $this->conceptData(entity: $entity);
            if ($data !== null) {
                $byUri[trim((string) $data['uri'])] = $data;
            }
        }

        return $byUri;
    }//end keyedByUri()

    /**
     * A result's object data with its uuid added, or null when it is not an object with array data.
     *
     * @param mixed $entity One search result.
     *
     * @return array<string, mixed>|null The data.
     *
     * @spec openspec/specs/skos-concept-registers/spec.md
     */
    public function entityData(mixed $entity): ?array
    {
        if ($entity instanceof ObjectEntity === false) {
            return null;
        }

        $data = $entity->getObject();

        $data['@uuid'] = (string) $entity->getUuid();
        return $data;
    }//end entityData()

    /**
     * The first concept whose notation is the given value, or null when none has it.
     *
     * @param array<string, array<string, mixed>> $concepts The concepts keyed by uri.
     * @param string                              $notation The notation to look for.
     *
     * @return array<string, mixed>|null The concept.
     *
     * @spec openspec/specs/skos-concept-registers/spec.md
     */
    public function byNotation(array $concepts, string $notation): ?array
    {
        foreach ($concepts as $concept) {
            if ((string) ($concept['notation'] ?? '') === $notation) {
                return $concept;
            }
        }

        return null;
    }//end byNotation()

    /**
     * A result's concept data with its uuid added, or null when it is not a concept with a URI.
     *
     * @param mixed $entity One search result.
     *
     * @return array<string, mixed>|null The concept data.
     */
    private function conceptData(mixed $entity): ?array
    {
        $data = $this->entityData(entity: $entity);
        if ($data === null || trim((string) ($data['uri'] ?? '')) === '') {
            return null;
        }

        return $data;
    }//end conceptData()
}//end class
