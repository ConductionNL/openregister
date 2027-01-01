<?php

/**
 * ConfiguredSourceUpstreamTest
 *
 * The integration provider a schema's configured OpenConnector source is read through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\ObjectSource\ConfiguredSourceUpstream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\ConfiguredSourceUpstream::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
class ConfiguredSourceUpstreamTest extends TestCase
{
    public function testTheIdAndLabelNameTheSource(): void
    {
        $upstream = new ConfiguredSourceUpstream(sourceId: 'kvk-api');

        $this->assertSame('openconnector-http:kvk-api', $upstream->getId());
        $this->assertSame('OpenConnector source kvk-api', $upstream->getLabel());
        $this->assertSame('kvk-api', $upstream->getOpenConnectorSource());
    }

    public function testTwoSourcesGetDifferentIds(): void
    {
        $this->assertNotSame(
            (new ConfiguredSourceUpstream(sourceId: 'a'))->getId(),
            (new ConfiguredSourceUpstream(sourceId: 'b'))->getId()
        );
    }

    public function testItIsAnEnabledExternalProviderThatNeedsOpenConnector(): void
    {
        $upstream = new ConfiguredSourceUpstream(sourceId: 'kvk-api');

        $this->assertInstanceOf(IntegrationProvider::class, $upstream);
        $this->assertTrue($upstream->isEnabled());
        $this->assertSame('openconnector', $upstream->getRequiredApp());
        $this->assertSame('external', $upstream->getStorageStrategy());
        $this->assertSame('Web', $upstream->getIcon());
    }

    public function testListReturnsNothingLocally(): void
    {
        $upstream = new ConfiguredSourceUpstream(sourceId: 'kvk-api');

        $this->assertSame([], $upstream->list(new ObjectRef(register: 1, schema: 2, id: 'abc'), ['q' => 'x']));
    }
}
