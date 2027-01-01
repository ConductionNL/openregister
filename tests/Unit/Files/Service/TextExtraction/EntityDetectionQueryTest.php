<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One entity-detection run: which entity types it asks for, and whether it
 * carries a filter at all.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EntityDetectionQuery::class)]
final class EntityDetectionQueryTest extends TestCase
{
    public function testWithoutAFilterEveryTypeIsWanted(): void
    {
        $query = new EntityDetectionQuery(text: 'Jan woont in Utrecht', entityTypes: null, confidenceThreshold: 0.5);

        $this->assertTrue($query->wants('PERSON'));
        $this->assertTrue($query->wants('LOCATION'));
        $this->assertFalse($query->hasEntityFilter());
    }

    public function testAFilterWantsOnlyTheTypesItLists(): void
    {
        $query = new EntityDetectionQuery(text: 'x', entityTypes: ['PERSON', 'EMAIL'], confidenceThreshold: 0.5);

        $this->assertTrue($query->wants('PERSON'));
        $this->assertTrue($query->wants('EMAIL'));
        $this->assertFalse($query->wants('LOCATION'));
        $this->assertFalse($query->wants('person'));
        $this->assertTrue($query->hasEntityFilter());
    }

    public function testAnEmptyFilterIsNoFilterButWantsNothing(): void
    {
        $query = new EntityDetectionQuery(text: 'x', entityTypes: [], confidenceThreshold: 0.5);

        $this->assertFalse($query->hasEntityFilter());
        $this->assertFalse($query->wants('PERSON'));
    }

    public function testTheInputsAreKeptAsGivenAndTheSourceIsOptional(): void
    {
        $query = new EntityDetectionQuery(text: 'tekst', entityTypes: ['IBAN'], confidenceThreshold: 0.75);

        $this->assertSame('tekst', $query->text);
        $this->assertSame(['IBAN'], $query->entityTypes);
        $this->assertSame(0.75, $query->confidenceThreshold);
        $this->assertNull($query->source);
    }
}
