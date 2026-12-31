<?php

/**
 * Covers ConceptResults: object data with its uuid, concepts keyed by uri, and lookup by notation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Vocabulary
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Vocabulary;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Vocabulary\ConceptResults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * ConceptResults shapes search results without touching a mapper.
 */
#[CoversClass(\OCA\OpenRegister\Service\Vocabulary\ConceptResults::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ConceptResultsTest extends TestCase
{
    /**
     * An object's data comes back with its uuid under `@uuid`; anything else is null.
     *
     * @return void
     */
    public function testEntityDataAddsTheUuidAndRefusesNonObjects(): void
    {
        $results = new ConceptResults();

        $this->assertSame(
            ['id' => 'u-1', 'uri' => 'https://example.org/a', '@uuid' => 'u-1'],
            $results->entityData(entity: self::entity(uuid: 'u-1', data: ['uri' => 'https://example.org/a']))
        );
        $this->assertNull($results->entityData(entity: null));
        $this->assertNull($results->entityData(entity: ['uri' => 'https://example.org/a']));
    }//end testEntityDataAddsTheUuidAndRefusesNonObjects()

    /**
     * Concepts are keyed by their trimmed uri; results without a uri, or that are not objects, are left out.
     *
     * @return void
     */
    public function testKeyedByUriKeepsOnlyConceptsWithAUri(): void
    {
        $results = new ConceptResults();

        $keyed = $results->keyedByUri(
            results: [
                self::entity(uuid: 'u-1', data: ['uri' => '  https://example.org/a ', 'notation' => 'A']),
                self::entity(uuid: 'u-2', data: ['uri' => '   ']),
                self::entity(uuid: 'u-3', data: ['notation' => 'C']),
                'not an object',
                self::entity(uuid: 'u-4', data: ['uri' => 'https://example.org/b']),
            ]
        );

        $this->assertSame(['https://example.org/a', 'https://example.org/b'], array_keys($keyed));
        $this->assertSame('u-1', $keyed['https://example.org/a']['@uuid']);
        $this->assertSame('A', $keyed['https://example.org/a']['notation']);
        $this->assertSame([], $results->keyedByUri(results: []));
    }//end testKeyedByUriKeepsOnlyConceptsWithAUri()

    /**
     * The first concept with the notation is found, a concept without one matches the empty notation, and an unknown notation answers null.
     *
     * @return void
     */
    public function testByNotationFindsTheFirstMatch(): void
    {
        $results  = new ConceptResults();
        $concepts = [
            'https://example.org/a' => ['uri' => 'https://example.org/a', 'notation' => 'A'],
            'https://example.org/b' => ['uri' => 'https://example.org/b', 'notation' => 'B'],
            'https://example.org/c' => ['uri' => 'https://example.org/c', 'notation' => 'B'],
            'https://example.org/d' => ['uri' => 'https://example.org/d'],
        ];

        $this->assertSame('https://example.org/b', $results->byNotation(concepts: $concepts, notation: 'B')['uri']);
        $this->assertNull($results->byNotation(concepts: $concepts, notation: 'Z'));
        $this->assertSame('https://example.org/d', $results->byNotation(concepts: $concepts, notation: '')['uri']);
        $this->assertNull($results->byNotation(concepts: [], notation: 'A'));
    }//end testByNotationFindsTheFirstMatch()

    /**
     * An object entity with a uuid and data.
     *
     * @param string               $uuid The uuid.
     * @param array<string, mixed> $data The object data.
     *
     * @return ObjectEntity
     */
    private static function entity(string $uuid, array $data): ObjectEntity
    {
        $entity = new ObjectEntity();
        $entity->setUuid($uuid);
        $entity->setObject($data);

        return $entity;
    }//end entity()
}//end class
