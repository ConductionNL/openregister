<?php

/**
 * Unit tests for ExternalSourceConfig.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\AppInfo\ClassAliasMap;
use OCA\OpenRegister\Service\Integration\ConnectorResponseReader;
use OCA\OpenRegister\Service\Integration\ExternalSourceConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Reading a source's configuration in every shape it comes in, and the mock body and meta built from it.
 */
#[CoversClass(ExternalSourceConfig::class)]
#[UsesClass(ConnectorResponseReader::class)]
#[UsesClass(ClassAliasMap::class)]
final class ExternalSourceConfigTest extends TestCase {

	/**
	 * The logger, to see the warning on a malformed mock body.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The class under test.
	 *
	 * @var ExternalSourceConfig
	 */
	private ExternalSourceConfig $config;

	/**
	 * Build the reader with a real response reader and a mocked logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->config = new ExternalSourceConfig(responses: new ConnectorResponseReader(), logger: $this->logger);
	}//end setUp()

	/**
	 * An array source answers its configuration key, and nothing when that is missing or not an array.
	 *
	 * @return void
	 */
	public function testAnArraySourceAnswersItsConfiguration(): void {
		$this->assertSame(['mock' => true], $this->config->readSourceConfiguration(['configuration' => ['mock' => true]]));
		$this->assertSame([], $this->config->readSourceConfiguration(['title' => 'no configuration']));
		$this->assertSame([], $this->config->readSourceConfiguration(['configuration' => 'not an array']));
	}//end testAnArraySourceAnswersItsConfiguration()

	/**
	 * A scalar or null source has no configuration.
	 *
	 * @return void
	 */
	public function testAScalarSourceHasNone(): void {
		$this->assertSame([], $this->config->readSourceConfiguration(null));
		$this->assertSame([], $this->config->readSourceConfiguration('source-1'));
		$this->assertSame([], $this->config->readSourceConfiguration(42));
	}//end testAScalarSourceHasNone()

	/**
	 * An object source is read through getObject() first, then jsonSerialize(), then getConfiguration().
	 *
	 * @return void
	 */
	public function testAnObjectSourceIsReadInOrder(): void {
		$entity = new class {
			public function getObject(): array {
				return ['configuration' => ['from' => 'getObject']];
			}

			public function jsonSerialize(): array {
				return ['configuration' => ['from' => 'jsonSerialize']];
			}
		};
		$this->assertSame(['from' => 'getObject'], $this->config->readSourceConfiguration($entity));

		$serializable = new class {
			public function jsonSerialize(): array {
				return ['configuration' => ['from' => 'jsonSerialize']];
			}

			public function getConfiguration(): array {
				return ['from' => 'getConfiguration'];
			}
		};
		$this->assertSame(['from' => 'jsonSerialize'], $this->config->readSourceConfiguration($serializable));

		$configured = new class {
			public function getConfiguration(): mixed {
				return ['from' => 'getConfiguration'];
			}
		};
		$this->assertSame(['from' => 'getConfiguration'], $this->config->readSourceConfiguration($configured));
	}//end testAnObjectSourceIsReadInOrder()

	/**
	 * An object without any of the readers, or whose reader answers no array, has no configuration.
	 *
	 * @return void
	 */
	public function testAnUnreadableObjectHasNone(): void {
		$this->assertSame([], $this->config->readSourceConfiguration(new \stdClass()));

		$scalarObject = new class {
			public function getObject(): string {
				return 'not an array';
			}
		};
		$this->assertSame([], $this->config->readSourceConfiguration($scalarObject));

		$scalarConfiguration = new class {
			public function getConfiguration(): string {
				return 'not an array';
			}
		};
		$this->assertSame([], $this->config->readSourceConfiguration($scalarConfiguration));
	}//end testAnUnreadableObjectHasNone()

	/**
	 * The mock body is the configured array, and empty without one.
	 *
	 * @return void
	 */
	public function testTheMockBodyIsTheConfiguredArray(): void {
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame(['items' => [1, 2]], $this->config->resolveMockBody(['mockResponse' => ['items' => [1, 2]]], 'src-1'));
		$this->assertSame([], $this->config->resolveMockBody([], 'src-1'));
	}//end testTheMockBodyIsTheConfiguredArray()

	/**
	 * A mock body that is not an array is logged with the source id and answers empty.
	 *
	 * @return void
	 */
	public function testAMalformedMockBodyIsLoggedAndEmpty(): void {
		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('mock source "src-9" has a non-array mockResponse'));

		$this->assertSame([], $this->config->resolveMockBody(['mockResponse' => 'oops'], 'src-9'));
	}//end testAMalformedMockBodyIsLoggedAndEmpty()

	/**
	 * Without overrides the mock meta is a 200 in 12 ms with a generated correlation id, also as a header.
	 *
	 * @return void
	 */
	public function testTheDefaultMockMeta(): void {
		$meta = $this->config->mockMeta([]);

		$this->assertSame(200, $meta['status']);
		$this->assertSame(12, $meta['durationMs']);
		$this->assertMatchesRegularExpression('/^MOCK-CID-[0-9a-f]{12}$/', (string) $meta['correlationId']);
		$this->assertSame(['X-Correlation-ID' => $meta['correlationId']], $meta['headers']);
	}//end testTheDefaultMockMeta()

	/**
	 * Overrides set the status, duration and id; a header the override sets itself is kept, and headers are flattened.
	 *
	 * @return void
	 */
	public function testOverridesShapeTheMockMeta(): void {
		$meta = $this->config->mockMeta(
			[
				'mockMeta' => [
					'status'        => '503',
					'durationMs'    => 250,
					'correlationId' => 7,
					'headers'       => ['X-Correlation-ID' => 'kept', 'Retry-After' => ['30', '60']],
				],
			]
		);

		$this->assertSame(503, $meta['status']);
		$this->assertSame(250, $meta['durationMs']);
		$this->assertSame('7', $meta['correlationId']);
		$this->assertSame(['X-Correlation-ID' => 'kept', 'Retry-After' => '30'], $meta['headers']);
	}//end testOverridesShapeTheMockMeta()

	/**
	 * An explicit null correlation id counts as none, so one is generated; non-array headers or a non-array override are ignored.
	 *
	 * @return void
	 */
	public function testANullCorrelationIdIsGenerated(): void {
		$meta = $this->config->mockMeta(['mockMeta' => ['correlationId' => null]]);
		$this->assertMatchesRegularExpression('/^MOCK-CID-[0-9a-f]{12}$/', (string) $meta['correlationId']);
		$this->assertSame(['X-Correlation-ID' => $meta['correlationId']], $meta['headers']);

		$badHeaders = $this->config->mockMeta(['mockMeta' => ['correlationId' => null, 'headers' => 'not a list']]);
		$this->assertSame(['X-Correlation-ID' => $badHeaders['correlationId']], $badHeaders['headers']);

		$ignored = $this->config->mockMeta(['mockMeta' => 'not an array']);
		$this->assertSame(200, $ignored['status']);
		$this->assertStringStartsWith('MOCK-CID-', (string) $ignored['correlationId']);
	}//end testANullCorrelationIdIsGenerated()
}//end class
