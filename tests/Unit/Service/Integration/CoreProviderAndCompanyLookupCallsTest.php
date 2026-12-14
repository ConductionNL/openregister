<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for CoreIntegrationProvider and the CompanyLookupCalls trait
 * through one host provider. A core provider sits in the core group, needs
 * no app and is always on. A company lookup asks the register's search path
 * for JSON through the router; it answers the rows it found, a register
 * that is down degrades to the router's cause (any other failure to
 * upstream-service-down, logged), the search term and paging are renamed to
 * the register's own parameters with the page size capped at 100, and only
 * array entries count as rows.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\Integration\CoreIntegrationProvider;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface;
use OCA\OpenRegister\Service\Integration\Providers\CompanyLookupCalls;
use OCA\OpenRegister\Service\Integration\Providers\CompanyLookupRun;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class CoreProviderAndCompanyLookupCallsTest extends TestCase
{
    private function host(ExternalIntegrationRouterInterface $router, ?LoggerInterface $logger = null): object
    {
        $logger ??= $this->createStub(LoggerInterface::class);
        return new class ($router, $logger) extends CoreIntegrationProvider {
            use CompanyLookupCalls;

            public const SOURCE_ID = 'handelsregister';

            private const SEARCH_PATH = 'zoeken';

            private const LIST_PARAMS = ['_search' => 'naam', '_limit' => 'aantal', '_page' => 'pagina'];

            public function __construct(
                private ExternalIntegrationRouterInterface $router,
                private LoggerInterface $logger
            ) {
            }

            public function getId(): string
            {
                return 'handelsregister';
            }

            public function getLabel(): string
            {
                return 'Handelsregister';
            }

            public function getIcon(): string
            {
                return 'Domain';
            }

            public function getStorageStrategy(): string
            {
                return 'external';
            }

            private function extractRows(array $response): array
            {
                return $this->rowsOf(entries: ($response['items'] ?? []));
            }

            public function call(string $method, mixed ...$args): mixed
            {
                return $this->$method(...$args);
            }
        };
    }

    public function testACoreProviderSitsInTheCoreGroupNeedsNoAppAndIsAlwaysOn(): void
    {
        $provider = $this->host($this->createStub(ExternalIntegrationRouterInterface::class));

        $this->assertSame('core', $provider->getGroup());
        $this->assertNull($provider->getRequiredApp());
        $this->assertTrue($provider->isEnabled());
    }

    public function testACompanyLookupDeclaresAnApiKeyThroughOpenConnector(): void
    {
        $provider = $this->host($this->createStub(ExternalIntegrationRouterInterface::class));

        $this->assertSame(
            ['type' => 'external', 'configuredVia' => 'openconnector', 'source' => 'handelsregister', 'supports' => ['apikey']],
            $provider->authRequirements()
        );
    }

    public function testALookupAsksTheSearchPathForJsonAndAnswersTheRowsItFound(): void
    {
        $router = $this->createMock(ExternalIntegrationRouterInterface::class);
        $router->expects($this->once())->method('call')->with(
            $this->anything(),
            $this->callback(static fn (UpstreamRequest $request): bool => $request->method === 'GET'
                && $request->path === 'zoeken'
                && $request->options === ['query' => ['naam' => 'Bakkerij'], 'headers' => ['Accept' => 'application/json']])
        )->willReturn(['items' => [['naam' => 'Bakkerij De Korf'], 'not-a-row', ['naam' => 'Bakkerij Zoet']]]);

        $answer = $this->host($router)->call('lookup', ['naam' => 'Bakkerij'], new CompanyLookupRun(operation: 'search', limit: 10, page: 1));

        $this->assertSame(
            ['results' => [['naam' => 'Bakkerij De Korf'], ['naam' => 'Bakkerij Zoet']], 'total' => 2, 'limit' => 10, 'page' => 1],
            $answer
        );
    }

    public function testARegisterThatIsDownDegradesToTheRoutersCause(): void
    {
        $router = $this->createStub(ExternalIntegrationRouterInterface::class);
        $router->method('call')->willThrowException(new ProviderUnavailableException('no source', 'openconnector-down'));

        $answer = $this->host($router)->call('lookup', [], new CompanyLookupRun(operation: 'search'));

        $this->assertSame(['unavailable' => true, 'cause' => 'openconnector-down', 'results' => [], 'total' => 0], $answer);
    }

    public function testAnyOtherFailureDegradesAsUpstreamDownAndIsLogged(): void
    {
        $router = $this->createStub(ExternalIntegrationRouterInterface::class);
        $router->method('call')->willThrowException(new RuntimeException('timeout'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with('get failed: timeout');

        $answer = $this->host($router, $logger)->call('lookup', [], new CompanyLookupRun(operation: 'get'));

        $this->assertTrue($answer['unavailable']);
        $this->assertSame(ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN, $answer['cause']);
    }

    public function testAListQueryRenamesTheSearchAndPagingAndCapsThePageSize(): void
    {
        $provider = $this->host($this->createStub(ExternalIntegrationRouterInterface::class));

        $this->assertSame(
            ['naam' => 'Korf', 'aantal' => '100', 'pagina' => '3'],
            $provider->call('listQuery', ['_search' => 'Korf', '_limit' => 500, '_page' => 3])
        );
        $this->assertSame(['aantal' => '100'], $provider->call('listQuery', ['_limit' => 100]));
        $this->assertSame(['aantal' => '25'], $provider->call('listQuery', ['_limit' => '25', '_search' => '']));
        $this->assertSame([], $provider->call('listQuery', ['_limit' => 0, '_page' => -1]));
    }

    public function testOnlyArrayEntriesCountAsRowsReindexed(): void
    {
        $provider = $this->host($this->createStub(ExternalIntegrationRouterInterface::class));

        $this->assertSame([['a' => 1], ['b' => 2]], $provider->call('rowsOf', [5 => ['a' => 1], 6 => null, 7 => 'x', 8 => ['b' => 2]]));
    }
}
