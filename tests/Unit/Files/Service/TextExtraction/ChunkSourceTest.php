<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where a chunk comes from: its source, its owner and organisation, and the
 * object it belongs to once the extraction names one.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\ChunkOwnership;
use OCA\OpenRegister\Files\Service\TextExtraction\ChunkSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChunkSource::class)]
#[UsesClass(ChunkOwnership::class)]
final class ChunkSourceTest extends TestCase
{
    private function source(): ChunkSource
    {
        return new ChunkSource(
            sourceType: 'file',
            sourceId: 42,
            ownership: new ChunkOwnership(owner: 'ines', organisation: 'org-1'),
            sourceTimestamp: 1767225600
        );
    }

    public function testTheSourceCarriesItsOwnershipAndHasNoObjectYet(): void
    {
        $source = $this->source();

        $this->assertSame('file', $source->sourceType);
        $this->assertSame(42, $source->sourceId);
        $this->assertSame(1767225600, $source->sourceTimestamp);
        $this->assertSame('ines', $source->owner);
        $this->assertSame('org-1', $source->organisation);
        $this->assertNull($source->objectUuid());
    }

    public function testForObjectGivesACopyForThatObjectAndLeavesTheOriginal(): void
    {
        $source = $this->source();

        $forObject = $source->forObject('9f1c2a3b-0000-4000-8000-000000000001');

        $this->assertNotSame($source, $forObject);
        $this->assertSame('9f1c2a3b-0000-4000-8000-000000000001', $forObject->objectUuid());
        $this->assertNull($source->objectUuid());
        $this->assertSame(['file', 42, 'ines', 'org-1'], [$forObject->sourceType, $forObject->sourceId, $forObject->owner, $forObject->organisation]);
    }

    public function testAnOwnershipWithoutOwnerOrOrganisationIsKeptAsNull(): void
    {
        $source = new ChunkSource(sourceType: 'object', sourceId: 1, ownership: new ChunkOwnership(owner: null, organisation: null), sourceTimestamp: 0);

        $this->assertNull($source->owner);
        $this->assertNull($source->organisation);
    }
}
