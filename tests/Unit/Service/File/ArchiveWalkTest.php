<?php

/**
 * ArchiveWalkTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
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

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\ArchiveBounds;
use OCA\OpenRegister\Service\File\ArchiveListing;
use OCA\OpenRegister\Service\File\ArchiveWalk;
use PHPUnit\Framework\TestCase;

/**
 * The running byte total and the two size bounds of an archive walk.
 */
class ArchiveWalkTest extends TestCase
{
    private function walk(int $maxTotalBytes=1000, int $maxRatio=10): ArchiveWalk
    {
        $bounds = new ArchiveBounds(maxTotalBytes: $maxTotalBytes, maxRatio: $maxRatio);

        return new ArchiveWalk(bounds: $bounds, listing: new ArchiveListing());
    }

    public function testMemberWithinBoundsAddsItsSizeToTheTotal(): void
    {
        $walk = $this->walk();

        $this->assertNull($walk->exceeds(100, 50));
        $this->assertNull($walk->exceeds(200, 100));
        $this->assertSame(300, $walk->bytes);
    }

    public function testRatioAboveTheBoundIsRefusedAndNotCounted(): void
    {
        $walk = $this->walk(maxRatio: 10);

        $this->assertSame('maxRatio', $walk->exceeds(101, 10));
        $this->assertSame(0, $walk->bytes);
    }

    public function testRatioExactlyAtTheBoundIsAccepted(): void
    {
        $walk = $this->walk(maxRatio: 10);

        $this->assertNull($walk->exceeds(100, 10));
        $this->assertSame(100, $walk->bytes);
    }

    public function testNonPositiveCompressedSizeWithContentIsRefusedAsRatio(): void
    {
        $walk = $this->walk();

        $this->assertSame('maxRatio', $walk->exceeds(5, 0));
        $this->assertSame('maxRatio', $walk->exceeds(5, -1));
    }

    public function testEmptyMemberIsAcceptedWhateverItsCompressedSize(): void
    {
        $walk = $this->walk();

        $this->assertNull($walk->exceeds(0, 0));
        $this->assertSame(0, $walk->bytes);
    }

    public function testTotalAboveTheBoundIsRefusedAndNotCounted(): void
    {
        $walk = $this->walk(maxTotalBytes: 1000, maxRatio: 100);

        $this->assertNull($walk->exceeds(600, 600));
        $this->assertSame('maxTotalBytes', $walk->exceeds(401, 401));
        $this->assertSame(600, $walk->bytes);
    }

    public function testTotalExactlyAtTheBoundIsAccepted(): void
    {
        $walk = $this->walk(maxTotalBytes: 1000, maxRatio: 100);

        $this->assertNull($walk->exceeds(600, 600));
        $this->assertNull($walk->exceeds(400, 400));
        $this->assertSame(1000, $walk->bytes);
    }
}
