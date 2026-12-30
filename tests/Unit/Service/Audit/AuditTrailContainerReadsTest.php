<?php

/**
 * The container reads the audit-trail mapper delegates to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ElevationAttributionInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TransitionInFlightInterface;
use OCA\OpenRegister\Kernel\Contracts\LifecycleOffEdgeMarksInterface;
use OCA\OpenRegister\Service\Audit\AuditTrailContainerReads;
use OCA\OpenRegister\Service\AuditRetentionResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
final class AuditTrailContainerReadsTest extends TestCase {

	/**
	 * A container that serves the given services by id.
	 *
	 * @param array<string,object> $services The services.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($services[$id] ?? throw new \RuntimeException('no service ' . $id))
		);

		return $container;
	}//end container()

	/**
	 * The elevation attribution is whatever the container's service says for the row.
	 *
	 * @return void
	 */
	public function testTheElevationAttributionComesFromTheContainersService(): void {
		$row         = new AuditTrail();
		$attribution = ['elevatedBy' => 'a', 'triggeredBy' => null, 'runAs' => 'b'];
		$service     = $this->createMock(ElevationAttributionInterface::class);
		$service->method('attributionFor')->with(row: $row)->willReturn($attribution);

		$result = (new AuditTrailContainerReads())->elevationAttribution(
			container: $this->container([ElevationAttributionInterface::class => $service]),
			row: $row
		);

		$this->assertSame($attribution, $result);
	}//end testTheElevationAttributionComesFromTheContainersService()

	/**
	 * A container that cannot serve the service leaves the row unattributed instead of failing the write.
	 *
	 * @return void
	 */
	public function testAMissingElevationServiceMeansNoAttribution(): void {
		$result = (new AuditTrailContainerReads())->elevationAttribution(container: $this->container([]), row: new AuditTrail());

		$this->assertNull($result);
	}//end testAMissingElevationServiceMeansNoAttribution()

	/**
	 * The retention resolver, lifecycle context and off-edge marks are the container's shared instances.
	 *
	 * @return void
	 */
	public function testTheSharedInstancesAreTheContainersOwn(): void {
		$resolver = $this->createMock(AuditRetentionResolver::class);
		$context  = $this->createMock(TransitionInFlightInterface::class);
		$marks    = $this->createMock(LifecycleOffEdgeMarksInterface::class);
		$reads    = new AuditTrailContainerReads();
		$from     = $this->container([
			AuditRetentionResolver::class => $resolver,
			TransitionInFlightInterface::class => $context,
			LifecycleOffEdgeMarksInterface::class => $marks,
		]);

		$this->assertSame($resolver, $reads->retentionResolverFrom(container: $from));
		$this->assertSame($context, $reads->lifecycleActionContextFrom(container: $from));
		$this->assertSame($marks, $reads->offEdgeMarksFrom(container: $from));
	}//end testTheSharedInstancesAreTheContainersOwn()
}//end class
