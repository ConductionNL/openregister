<?php

/**
 * Search reaches the audit trail and the GraphQL access checks through Core's ports, which Core's own maps bind.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\EventRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Search\Service\DashboardAuditReads;
use OCA\OpenRegister\Search\Service\DashboardMappers;
use OCA\OpenRegister\Search\Service\DashboardScope;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLAccessServices;
use OCA\OpenRegister\Search\Service\Quality\DedupOverrideAudit;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionNamedType;

/**
 * The ports are bound to the shared mapper, and the Search callers type against the ports.
 */
class SearchAuditPortsTest extends TestCase {

	public function testCoresMapBindsTheReadAndEventPortsToTheSharedMapper(): void {
		foreach ([AuditReaderInterface::class, EventRecorderInterface::class] as $port) {
			$this->assertSame(AuditTrailMapperInterface::class, DbRegistrar::bindings()[$port] ?? null, $port);
			$this->assertTrue(is_subclass_of(AuditTrailMapperInterface::class, $port), $port);
		}
	}//end testCoresMapBindsTheReadAndEventPortsToTheSharedMapper()

	public function testTheSearchCallersTypeAgainstThePorts(): void {
		$expected = [
			DashboardAuditReads::class   => AuditReaderInterface::class,
			DashboardMappers::class      => AuditReaderInterface::class,
			GraphQLAccessServices::class => AuditReaderInterface::class,
			DedupOverrideAudit::class    => EventRecorderInterface::class,
		];
		foreach ($expected as $class => $port) {
			$type = null;
			foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
				if ($parameter->getName() === 'auditTrailMapper') {
					$type = $parameter->getType();
				}
			}

			$this->assertInstanceOf(ReflectionNamedType::class, $type, $class);
			$this->assertSame($port, $type->getName(), $class);
		}
	}//end testTheSearchCallersTypeAgainstThePorts()

	public function testDashboardReadsGoThroughTheReadPort(): void {
		$reader = $this->createMock(AuditReaderInterface::class);
		$reader->expects($this->once())->method('actionDistribution')->willReturn(['actions' => ['create' => 2]]);
		$reader->expects($this->once())->method('detailedStatistics')->willReturn(['total' => 2]);

		$reads = new DashboardAuditReads(auditTrailMapper: $reader, logger: new NullLogger());

		$this->assertSame(['actions' => ['create' => 2]], $reads->getAuditTrailActionDistribution(scope: new DashboardScope(registerId: 3), hours: 24));
		$this->assertSame(['total' => 2], $reads->getAuditTrailStatistics(scope: new DashboardScope(schemaId: 4), hours: 24));
	}//end testDashboardReadsGoThroughTheReadPort()

	public function testTheOverrideAuditTakesTheEventPortAlone(): void {
		$recorder = $this->createMock(EventRecorderInterface::class);
		$recorder->expects($this->once())->method('recordObjectEvent')->with($this->isInstanceOf(ObjectAuditEvent::class))->willReturn(new AuditTrail());

		$audit = new DedupOverrideAudit(auditTrailMapper: $recorder, logger: new NullLogger());
		$audit->auditTrailMapper->recordObjectEvent(event: new ObjectAuditEvent(object: new ObjectEntity(), action: 'dedup.override'));
	}//end testTheOverrideAuditTakesTheEventPortAlone()
	public function testTheGraphQLAccessServicesHoldCoresAccessPorts(): void {
		$this->assertSame(PermissionHandler::class, CoreServiceBindings::bindings()[ObjectAccessInterface::class] ?? null);
		$this->assertSame(PropertyRbacHandler::class, CoreServiceBindings::bindings()[PropertyAccessInterface::class] ?? null);

		$types = [];
		foreach ((new ReflectionClass(GraphQLAccessServices::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
			$type = $parameter->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $type);
			$types[$parameter->getName()] = $type->getName();
		}

		$this->assertSame(
			[
				'permissionHandler' => ObjectAccessInterface::class,
				'propertyRbac'      => PropertyAccessInterface::class,
				'auditTrailMapper'  => AuditReaderInterface::class,
			],
			$types
		);
	}//end testTheGraphQLAccessServicesHoldCoresAccessPorts()
}//end class
