<?php

/**
 * PdokGeocoder requests routed through a loadable OpenConnector CallService.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Geo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Geo;

use OCA\OpenRegister\Service\Geo\PdokConnection;
use OCA\OpenRegister\Service\Geo\PdokGeocoder;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * With a CallService class loadable, the request is handed to it and its answer decoded.
 *
 * Runs in separate processes because the CallService stand-in is a real class
 * that must not leak into tests pinning the "not loadable" branch.
 */
#[CoversClass(\OCA\OpenRegister\Service\Geo\PdokGeocoder::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppId::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppProbe::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppCatalogue::class)]
#[RunTestsInSeparateProcesses]
#[UsesClass(\OCA\OpenRegister\Service\Geo\PdokConnection::class)]
class PdokGeocoderCallServiceTest extends TestCase {

	/**
	 * Make OCA\Integriq\Service\CallService loadable.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		if (class_exists('OCA\\Integriq\\Service\\CallService') === false) {
			eval('namespace OCA\\Integriq\\Service; class CallService {}');
		}
	}//end setUp()

	/**
	 * Call the private OpenConnector request path.
	 *
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return array|null The decoded payload.
	 */
	private function request(ContainerInterface $container, LoggerInterface $logger): ?array {
		$geocoder = new PdokGeocoder(
			connection: new PdokConnection(appManager: $this->createMock(IAppManager::class), container: $container),
			logger: $logger
		);
		$method = new ReflectionMethod(PdokGeocoder::class, 'requestViaOpenConnector');
		return $method->invoke($geocoder, 'https://pdok.example/free', ['q' => 'Markt 1']);
	}//end request()

	/**
	 * The resolved service is fetched from the container, called with GET and the query, and decoded.
	 *
	 * @return void
	 */
	public function testTheCallServiceIsCalledAndItsResponseDecoded(): void {
		$calls = [];
		$service = new class ($calls) {
			/** @var array<int, array> */
			private array $calls;

			/**
			 * @param array $calls Recorder.
			 */
			public function __construct(array &$calls) {
				$this->calls = &$calls;
			}

			/**
			 * Record the call and answer JSON.
			 *
			 * @param mixed  $source  The source.
			 * @param string $url     The URL.
			 * @param string $method  The method.
			 * @param array  $options The options.
			 *
			 * @return string The body.
			 */
			public function call($source, string $url, string $method, array $options): string {
				$this->calls[] = [$source, $url, $method, $options];
				return '{"response":{"numFound":1}}';
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')
			->with('OCA\\Integriq\\Service\\CallService')->willReturn($service);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$logger->expects($this->never())->method('info');

		$this->assertSame(['response' => ['numFound' => 1]], $this->request($container, $logger));
		$this->assertSame([[null, 'https://pdok.example/free', 'GET', ['query' => ['q' => 'Markt 1']]]], $calls);
	}//end testTheCallServiceIsCalledAndItsResponseDecoded()

	/**
	 * A throwing container degrades to null with a warning naming the failure.
	 *
	 * @return void
	 */
	public function testAFailingCallServiceLogsAWarningAndAnswersNull(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('boom'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('PDOK geocoding via OpenConnector failed: boom');

		$this->assertNull($this->request($container, $logger));
	}//end testAFailingCallServiceLogsAWarningAndAnswersNull()
}//end class
