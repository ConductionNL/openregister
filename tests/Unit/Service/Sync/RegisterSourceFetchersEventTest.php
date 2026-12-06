<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * RegisterSourceFetchersEvent directly: a listener's fetcher reaches the
 * registry with its app id.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Sync\RegisterSourceFetchersEvent;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherRegistry;
use PHPUnit\Framework\TestCase;

class RegisterSourceFetchersEventTest extends TestCase
{
    public function testFetcherReachesTheRegistryWithItsApp(): void
    {
        $fetcher  = $this->createMock(SourceFetcherInterface::class);
        $registry = $this->createMock(SourceFetcherRegistry::class);
        $apps     = [];
        $registry->expects($this->exactly(2))->method('register')->willReturnCallback(
            function (SourceFetcherInterface $given, ?string $appId) use ($fetcher, &$apps): bool {
                $this->assertSame($fetcher, $given);
                $apps[] = $appId;

                return true;
            }
        );
        $event = new RegisterSourceFetchersEvent($registry);

        $event->registerFetcher($fetcher, 'integriq');
        $event->registerFetcher($fetcher);

        $this->assertSame(['integriq', null], $apps);
    }
}
