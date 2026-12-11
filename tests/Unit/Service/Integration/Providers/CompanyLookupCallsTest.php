<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the CompanyLookupCalls trait, through KvkProvider: a list
 * caps the page size at 100 and passes the page, sends nothing for empty or
 * zero filters, keeps only array rows, and a lookup that fails for any other
 * reason than an unavailable provider degrades as upstream-service-down and
 * logs the operation.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting;
use OCA\OpenRegister\Service\Integration\Providers\KvkProvider;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use OCP\App\IAppManager;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class CompanyLookupCallsTest extends TestCase
{
    /** @var ExternalIntegrationRouter&MockObject */
    private $router;

    /** @var LoggerInterface&MockObject */
    private $logger;

    /** @var KvkProvider */
    private KvkProvider $provider;

    /** @var array<int, array<string, mixed>> */
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->router = $this->createMock(ExternalIntegrationRouter::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $l10n         = $this->createMock(IL10N::class);
        $l10n->method('t')->willReturnArgument(0);
        $routing        = new ConnectorRouting(router: $this->router, appManager: $this->createMock(IAppManager::class), l10n: $l10n);
        $this->provider = new KvkProvider(routing: $routing, logger: $this->logger);
    }

    private function answer(array $response): void
    {
        $this->router->method('call')->willReturnCallback(
            function ($provider, UpstreamRequest $request) use ($response): array {
                $this->queries[] = $request->options['query'];
                return $response;
            }
        );
    }

    private function ref(): ObjectRef
    {
        return new ObjectRef(register: '', schema: '', id: '');
    }

    public function testAListCapsThePageSizeAtAHundredAndPassesThePage(): void
    {
        $this->answer(['resultaten' => []]);
        $this->provider->list($this->ref(), ['_limit' => 500, '_page' => 3]);
        $this->provider->list($this->ref(), ['_limit' => 100]);
        self::assertSame([['aantal' => '100', 'pagina' => '3'], ['aantal' => '100']], $this->queries);
    }

    public function testEmptyOrZeroFiltersSendNothing(): void
    {
        $this->answer(['resultaten' => []]);
        $this->provider->list($this->ref(), ['_search' => '', '_limit' => 0, '_page' => 0]);
        $this->provider->list($this->ref(), ['_limit' => -5, '_page' => -1]);
        self::assertSame([[], []], $this->queries);
    }

    public function testOnlyArrayRowsAreKeptAndReindexed(): void
    {
        $this->answer(['resultaten' => ['skip', ['kvkNummer' => '1'], null, ['kvkNummer' => '2']]]);
        $rows = $this->provider->list($this->ref(), ['_search' => 'Acme']);
        self::assertSame([['kvkNummer' => '1'], ['kvkNummer' => '2']], $rows);
        self::assertSame([['naam' => 'Acme']], $this->queries);
    }

    public function testAnyOtherFailureDegradesAsUpstreamDownAndIsLogged(): void
    {
        $this->router->method('call')->willThrowException(new RuntimeException('socket closed'));
        $this->logger->expects(self::once())->method('warning')
            ->with('KvkProvider::lookupByKvkNumber failed: socket closed');

        $result = $this->provider->lookupByKvkNumber('12345678');
        self::assertSame(
            ['unavailable' => true, 'cause' => ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN, 'results' => [], 'total' => 0],
            $result
        );
    }
}
