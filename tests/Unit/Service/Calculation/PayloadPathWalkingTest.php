<?php

/**
 * PayloadPathWalkingTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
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

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\PayloadPathWalking;
use PHPUnit\Framework\TestCase;

/**
 * Walking a payload down a list of keys returns the value or null.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
class PayloadPathWalkingTest extends TestCase
{
    private function walk(array $payload, array $parts): mixed
    {
        $walker = new class {
            use PayloadPathWalking;

            public function run(array $payload, array $parts): mixed
            {
                return $this->walkPath($payload, $parts);
            }
        };

        return $walker->run($payload, $parts);
    }

    public function testReadsANestedValue(): void
    {
        $this->assertSame(7, $this->walk(['a' => ['b' => ['c' => 7]]], ['a', 'b', 'c']));
    }

    public function testEmptyPathReturnsThePayload(): void
    {
        $this->assertSame(['a' => 1], $this->walk(['a' => 1], []));
    }

    public function testMissingKeyGivesNull(): void
    {
        $this->assertNull($this->walk(['a' => ['b' => 1]], ['a', 'x']));
    }

    public function testStepThroughAScalarGivesNull(): void
    {
        $this->assertNull($this->walk(['a' => 5], ['a', 'b']));
    }

    public function testAnExistingNullValueIsReturnedAsNull(): void
    {
        $this->assertNull($this->walk(['a' => null], ['a']));
    }
}
