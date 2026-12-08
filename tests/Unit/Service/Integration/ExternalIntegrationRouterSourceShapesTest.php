<?php

/**
 * The router reads a source's transport configuration from every shape a source has had: array, entity, serializable or configured object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/integration-mock-mode/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use JsonSerializable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use stdClass;

final class ExternalIntegrationRouterSourceShapesTest extends TestCase {

	private function configurationOf(mixed $source): array {
		$router = new ExternalIntegrationRouter(
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(LoggerInterface::class)
		);

		return (new ReflectionMethod($router, 'readSourceConfiguration'))->invoke($router, $source);
	}//end configurationOf()

	public static function shapes(): array {
		$mock = ['mock' => true, 'mockResponse' => ['resultaten' => []]];

		$entity = new ObjectEntity();
		$entity->setObject(['location' => 'https://api.example.test', 'configuration' => $mock]);

		$serializable = new class($mock) implements JsonSerializable {
			public function __construct(private array $configuration) {
			}

			public function jsonSerialize(): mixed {
				return ['configuration' => $this->configuration];
			}
		};

		$configured = new class($mock) {
			public function __construct(private array $configuration) {
			}

			public function getConfiguration(): mixed {
				return $this->configuration;
			}
		};

		$unconfigured = new class() {
			public function getConfiguration(): mixed {
				return 'not an array';
			}
		};

		return [
			'array' => [['configuration' => $mock], $mock],
			'array without configuration' => [['location' => 'x'], []],
			'array with a scalar configuration' => [['configuration' => 'mock'], []],
			'entity' => [$entity, $mock],
			'serializable' => [$serializable, $mock],
			'serializable to a scalar' => [new class() implements JsonSerializable {
				public function jsonSerialize(): mixed {
					return 'source';
				}
			}, []],
			'configured object' => [$configured, $mock],
			'configured object with a scalar' => [$unconfigured, []],
			'plain object' => [new stdClass(), []],
			'string' => ['kvk', []],
			'null' => [null, []],
		];
	}//end shapes()

	#[DataProvider('shapes')]
	public function testTheConfigurationIsReadFromEveryShape(mixed $source, array $expected): void {
		self::assertSame($expected, $this->configurationOf($source));
	}//end testTheConfigurationIsReadFromEveryShape()
}//end class
