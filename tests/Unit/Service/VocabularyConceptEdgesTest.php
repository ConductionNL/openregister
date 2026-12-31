<?php

/**
 * VocabularyConceptEdgesTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\VocabularyConceptEdges;
use PHPUnit\Framework\TestCase;

/**
 * The broader, narrower and related edges between the concepts of a vocabulary.
 */
class VocabularyConceptEdgesTest extends TestCase
{
    private function edges(): VocabularyConceptEdges
    {
        return new VocabularyConceptEdges(uuidByUri: ['u:a' => 'a', 'u:b' => 'b', 'u:c' => 'c']);
    }

    public function testAConceptWithoutEdgesHasEmptyRelations(): void
    {
        $this->assertSame(
            ['broader' => [], 'narrower' => [], 'related' => []],
            $this->edges()->relationsOf(uuid: 'a')
        );
        $this->assertSame(
            ['broader' => [], 'narrower' => [], 'related' => []],
            $this->edges()->relationsOf(uuid: 'unknown')
        );
    }

    public function testABroaderEdgeAlsoGivesTheTargetANarrowerEdgeBack(): void
    {
        $edges = $this->edges();
        $edges->add(uuid: 'a', targetsByPredicate: ['broader' => ['u:b']]);

        $this->assertSame(['broader' => ['b'], 'narrower' => [], 'related' => []], $edges->relationsOf(uuid: 'a'));
        $this->assertSame(['broader' => [], 'narrower' => ['a'], 'related' => []], $edges->relationsOf(uuid: 'b'));
    }

    public function testANarrowerEdgeAlsoGivesTheTargetABroaderEdgeBack(): void
    {
        $edges = $this->edges();
        $edges->add(uuid: 'a', targetsByPredicate: ['narrower' => ['u:b']]);

        $this->assertSame(['b'], $edges->relationsOf(uuid: 'a')['narrower']);
        $this->assertSame(['a'], $edges->relationsOf(uuid: 'b')['broader']);
    }

    public function testRelatedIsSymmetric(): void
    {
        $edges = $this->edges();
        $edges->add(uuid: 'a', targetsByPredicate: ['related' => ['u:b', 'u:c']]);

        $this->assertSame(['b', 'c'], $edges->relationsOf(uuid: 'a')['related']);
        $this->assertSame(['a'], $edges->relationsOf(uuid: 'b')['related']);
        $this->assertSame(['a'], $edges->relationsOf(uuid: 'c')['related']);
    }

    public function testTargetsOutsideTheVocabularyAreDropped(): void
    {
        $edges = $this->edges();
        $edges->add(uuid: 'a', targetsByPredicate: ['broader' => ['u:missing', 'u:b']]);

        $this->assertSame(['b'], $edges->relationsOf(uuid: 'a')['broader']);
    }

    public function testTheSameEdgeGivenTwiceIsListedOnce(): void
    {
        $edges = $this->edges();
        $edges->add(uuid: 'a', targetsByPredicate: ['related' => ['u:b']]);
        $edges->add(uuid: 'b', targetsByPredicate: ['related' => ['u:a']]);

        $this->assertSame(['b'], $edges->relationsOf(uuid: 'a')['related']);
        $this->assertSame(['a'], $edges->relationsOf(uuid: 'b')['related']);
    }
}
