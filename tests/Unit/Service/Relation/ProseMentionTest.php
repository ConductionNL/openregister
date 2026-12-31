<?php

/**
 * ProseMentionTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use OCA\OpenRegister\Service\Relation\ProseMention;
use OCA\OpenRegister\Service\Relation\RelationEndpoint;
use PHPUnit\Framework\TestCase;

/**
 * A mention seen from the object it names swaps its ends and keeps the rest.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
class ProseMentionTest extends TestCase
{
    public function testReversedSwapsSourceAndTarget(): void
    {
        $source  = new RelationEndpoint(uuid: 'aaa', register: 1, schema: 2);
        $target  = new RelationEndpoint(uuid: 'bbb', register: 3, schema: 4);
        $mention = new ProseMention(source: $source, target: $target, anchor: 'field:body', relationType: 'cites');

        $reversed = $mention->reversed();

        $this->assertSame($target, $reversed->source);
        $this->assertSame($source, $reversed->target);
        $this->assertSame('field:body', $reversed->anchor);
        $this->assertSame('cites', $reversed->relationType);
    }

    public function testReversingTwiceRestoresTheOriginalEnds(): void
    {
        $source  = new RelationEndpoint(uuid: 'aaa');
        $target  = new RelationEndpoint(uuid: 'bbb');
        $mention = new ProseMention(source: $source, target: $target, anchor: 'x');

        $twice = $mention->reversed()->reversed();

        $this->assertSame($source, $twice->source);
        $this->assertSame($target, $twice->target);
        $this->assertNull($twice->relationType);
    }
}
