<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How an external source's configuration and its mock answer are read: the
 * configuration from an array, an entity or a configured object, a mock body
 * only when it is a list, and the mock's status, timing, correlation id and
 * flattened headers with their defaults.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use JsonSerializable;
use OCA\OpenRegister\Service\Integration\ConnectorResponseReader;
use OCA\OpenRegister\Service\Integration\ExternalSourceConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;

class ExternalSourceConfigTest extends TestCase
{
    /** @var LoggerInterface&MockObject */
    private LoggerInterface $logger;

    /** @var ExternalSourceConfig The reader under test. */
    private ExternalSourceConfig $config;

    protected function setUp(): void
    {
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->config = new ExternalSourceConfig(new ConnectorResponseReader(), $this->logger);
    }

    public function testTheConfigurationIsReadFromEachShapeOfSource(): void
    {
        $entity = new class {
            public function getObject(): array
            {
                return ['configuration' => ['from' => 'object']];
            }

            public function getConfiguration(): array
            {
                return ['from' => 'ignored'];
            }
        };
        $serialisable = new class implements JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['configuration' => ['from' => 'json']];
            }
        };
        $configured = new class {
            public function getConfiguration(): array
            {
                return ['from' => 'configuration'];
            }
        };

        self::assertSame(['from' => 'array'], $this->config->readSourceConfiguration(['configuration' => ['from' => 'array']]));
        self::assertSame(['from' => 'object'], $this->config->readSourceConfiguration($entity), 'getObject() wins over getConfiguration()');
        self::assertSame(['from' => 'json'], $this->config->readSourceConfiguration($serialisable));
        self::assertSame(['from' => 'configuration'], $this->config->readSourceConfiguration($configured));
    }

    public function testAnythingElseHasNoConfiguration(): void
    {
        $badConfiguration = new class {
            public function getConfiguration(): string
            {
                return 'not a list';
            }
        };
        $badObject = new class {
            public function getObject(): string
            {
                return 'not a list';
            }
        };

        self::assertSame([], $this->config->readSourceConfiguration('source-1'));
        self::assertSame([], $this->config->readSourceConfiguration(null));
        self::assertSame([], $this->config->readSourceConfiguration(new stdClass()));
        self::assertSame([], $this->config->readSourceConfiguration(['configuration' => 'not a list']));
        self::assertSame([], $this->config->readSourceConfiguration(['name' => 'no configuration']));
        self::assertSame([], $this->config->readSourceConfiguration($badConfiguration));
        self::assertSame([], $this->config->readSourceConfiguration($badObject));
    }

    public function testAMockBodyIsUsedOnlyWhenItIsAList(): void
    {
        self::assertSame(['ok' => true], $this->config->resolveMockBody(['mockResponse' => ['ok' => true]], 's-1'));
        self::assertSame([], $this->config->resolveMockBody([], 's-1'));

        $this->logger->expects(self::once())->method('warning')->with(self::stringContains('mock source "s-2" has a non-array mockResponse'));
        self::assertSame([], $this->config->resolveMockBody(['mockResponse' => 'OK'], 's-2'));
    }

    public function testMockMetaDefaultsToA200InTwelveMillisecondsWithAGeneratedCorrelationId(): void
    {
        $meta = $this->config->mockMeta([]);

        self::assertSame(200, $meta['status']);
        self::assertSame(12, $meta['durationMs']);
        self::assertMatchesRegularExpression('/^MOCK-CID-[0-9a-f]{12}$/', $meta['correlationId']);
        self::assertSame(['X-Correlation-ID' => $meta['correlationId']], $meta['headers']);
    }

    public function testMockMetaOverridesAreReadAndHeadersFlattened(): void
    {
        $meta = $this->config->mockMeta([
            'mockMeta' => [
                'status'        => '404',
                'durationMs'    => 250,
                'correlationId' => 77,
                'headers'       => ['Content-Type' => ['application/json', 'text/plain'], 'X-Correlation-ID' => 'given'],
            ],
        ]);

        self::assertSame(404, $meta['status']);
        self::assertSame(250, $meta['durationMs']);
        self::assertSame('77', $meta['correlationId']);
        self::assertSame(
            ['Content-Type' => 'application/json', 'X-Correlation-ID' => 'given'],
            $meta['headers'],
            'a given correlation header is kept'
        );
    }

    public function testANullCorrelationOverrideFallsBackToAGeneratedOne(): void
    {
        $meta = $this->config->mockMeta(['mockMeta' => ['correlationId' => null, 'headers' => 'not a list']]);

        self::assertMatchesRegularExpression('/^MOCK-CID-/', $meta['correlationId'], 'a null override falls back to a generated id');
        self::assertArrayHasKey('X-Correlation-ID', $meta['headers']);
    }
}
