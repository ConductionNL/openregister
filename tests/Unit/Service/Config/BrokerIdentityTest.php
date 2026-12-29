<?php

/**
 * BrokerIdentityTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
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

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BrokerIdentity;
use PHPUnit\Framework\TestCase;

/**
 * Who a credential lookup is made as: the app and the acting user.
 */
class BrokerIdentityTest extends TestCase
{
    public function testNothingGivenFallsBackToOpenRegisterWithoutAUser(): void
    {
        $identity = BrokerIdentity::of();

        $this->assertSame(BrokerIdentity::DEFAULT_APP_ID, $identity->appId);
        $this->assertSame('openregister', $identity->appId);
        $this->assertNull($identity->actingUserId);
    }

    public function testBlankValuesCountAsMissing(): void
    {
        $identity = BrokerIdentity::of(appId: '   ', actingUserId: " \t ");

        $this->assertSame('openregister', $identity->appId);
        $this->assertNull($identity->actingUserId);
    }

    public function testGivenValuesAreKeptAndTrimmed(): void
    {
        $identity = BrokerIdentity::of(appId: ' pipelinq ', actingUserId: ' alice ');

        $this->assertSame('pipelinq', $identity->appId);
        $this->assertSame('alice', $identity->actingUserId);
    }

    public function testAnAppWithoutAUserKeepsTheApp(): void
    {
        $identity = BrokerIdentity::of(appId: 'hermiq');

        $this->assertSame('hermiq', $identity->appId);
        $this->assertNull($identity->actingUserId);
    }
}
