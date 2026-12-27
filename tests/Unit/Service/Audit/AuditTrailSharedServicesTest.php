<?php

/**
 * AuditTrailSharedServices: the shared services the audit-trail mapper reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Kernel\Contracts\Compliance\TransitionInFlightInterface;
use OCA\OpenRegister\Kernel\Contracts\LifecycleOffEdgeMarksInterface;
use OCA\OpenRegister\Service\Audit\AuditAggregationService;
use OCA\OpenRegister\Service\Audit\AuditTrailSharedServices;
use OCA\OpenRegister\Service\AuditRetentionResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Audit\AuditTrailSharedServices
 * @uses   \OCA\OpenRegister\Service\Audit\AuditAggregationService
 */
final class AuditTrailSharedServicesTest extends TestCase {

	/**
	 * A container that answers the three shared ids with the given instances and refuses the rest.
	 *
	 * @param array<string, object> $services The instances by container id.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === true) {
					return $services[$id];
				}

				throw new RuntimeException('not wired: '.$id);
			}
		);

		return $container;
	}//end container()

	/**
	 * Every call builds a fresh aggregation service over the app config it is given.
	 *
	 * @return void
	 */
	public function testAggregationIsAFreshServiceEachCall(): void {
		$appConfig = $this->createMock(IAppConfig::class);

		$first  = AuditTrailSharedServices::aggregation(appConfig: $appConfig);
		$second = AuditTrailSharedServices::aggregation(appConfig: $appConfig);

		$this->assertInstanceOf(AuditAggregationService::class, $first);
		$this->assertNotSame($first, $second);
	}//end testAggregationIsAFreshServiceEachCall()

	/**
	 * Each lookup hands back exactly the instance the container holds under its own id.
	 *
	 * @return void
	 */
	public function testLookupsReturnTheContainersOwnInstances(): void {
		$resolver  = new \stdClass();
		$inFlight  = $this->createMock(TransitionInFlightInterface::class);
		$marks     = $this->createMock(LifecycleOffEdgeMarksInterface::class);
		$container = $this->container(
			services: [
				AuditRetentionResolver::class         => $resolver,
				TransitionInFlightInterface::class    => $inFlight,
				LifecycleOffEdgeMarksInterface::class => $marks,
			]
		);

		$this->assertSame($resolver, AuditTrailSharedServices::retentionResolverFrom(container: $container));
		$this->assertSame($inFlight, AuditTrailSharedServices::lifecycleActionContextFrom(container: $container));
		$this->assertSame($marks, AuditTrailSharedServices::offEdgeMarksFrom(container: $container));
	}//end testLookupsReturnTheContainersOwnInstances()

	/**
	 * A lookup the container cannot answer is passed on, so the mapper's own failure handling decides.
	 *
	 * @return void
	 */
	public function testAnUnwiredLookupIsPassedOn(): void {
		$container = $this->container(services: []);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not wired: '.LifecycleOffEdgeMarksInterface::class);

		AuditTrailSharedServices::offEdgeMarksFrom(container: $container);
	}//end testAnUnwiredLookupIsPassedOn()

	/**
	 * The retention lookup asks for the resolver's class id, not for its interface.
	 *
	 * @return void
	 */
	public function testRetentionIsAskedUnderTheResolverClassId(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())
			->method('get')
			->with(AuditRetentionResolver::class)
			->willReturn(new \stdClass());

		AuditTrailSharedServices::retentionResolverFrom(container: $container);
	}//end testRetentionIsAskedUnderTheResolverClassId()
}//end class
