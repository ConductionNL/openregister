<?php

/**
 * AuthFailureRun: one failed inbound authentication being counted keeps the key,
 * the identity and the ceiling it was built with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\AuthFailureRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * @spec openspec/specs/auth-system/spec.md#requirement-rate-limiting-must-protect-against-brute-force-attacks-and-api-abuse
 */
#[CoversClass(\OCA\OpenRegister\Service\AuthFailureRun::class)]
class AuthFailureRunTest extends TestCase
{
    public function testItHoldsTheKeyTheIdentityAndTheCeilingItWasBuiltWith(): void
    {
        $who     = ['identity' => 'alice', 'ip_address' => '203.0.113.7'];
        $ceiling = ['attemptsPerIdentity' => 5, 'attemptsPerAddress' => 20, 'windowSeconds' => 300, 'lockoutSeconds' => 900];

        $run = new AuthFailureRun(compositeKey: 'alice|203.0.113.7', who: $who, ceiling: $ceiling);

        $this->assertSame(expected: 'alice|203.0.113.7', actual: $run->compositeKey);
        $this->assertSame(expected: $who, actual: $run->who);
        $this->assertSame(expected: $ceiling, actual: $run->ceiling);
    }

    public function testTwoRunsDoNotShareTheirValues(): void
    {
        $first  = new AuthFailureRun(compositeKey: 'a|1.1.1.1', who: ['identity' => 'a'], ceiling: ['windowSeconds' => 60]);
        $second = new AuthFailureRun(compositeKey: 'b|2.2.2.2', who: ['identity' => 'b'], ceiling: ['windowSeconds' => 120]);

        $this->assertNotSame(expected: $first->compositeKey, actual: $second->compositeKey);
        $this->assertSame(expected: 'a', actual: $first->who['identity']);
        $this->assertSame(expected: 120, actual: $second->ceiling['windowSeconds']);
    }

    public function testTheValuesCannotBeChangedAfterwards(): void
    {
        $run = new AuthFailureRun(compositeKey: 'k', who: [], ceiling: []);

        $this->assertTrue(condition: (new ReflectionProperty(class: $run, property: 'compositeKey'))->isReadOnly());
        $this->assertTrue(condition: (new ReflectionProperty(class: $run, property: 'who'))->isReadOnly());
        $this->assertTrue(condition: (new ReflectionProperty(class: $run, property: 'ceiling'))->isReadOnly());

        $this->expectException(exception: \Error::class);
        $run->compositeKey = 'other';
    }
}
