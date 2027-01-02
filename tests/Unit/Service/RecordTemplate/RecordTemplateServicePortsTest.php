<?php

/**
 * The record template service reaches Core's share rules through Kernel ports.
 *
 * A record template shares the way a saved view does. The rules for that live in Core
 * (Service/Rbac); the template service lives in Configuration and must ask through
 * lib/Kernel/Contracts/Core/ only. These tests pin that it does, that the port is bound to the
 * class that holds the rules, and that the access levels kept their values when they moved onto
 * the port.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\RecordTemplate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RecordTemplate;

use OCA\OpenRegister\Db\RecordTemplate;
use OCA\OpenRegister\Db\RecordTemplateMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewShareRulesInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Rbac\ViewShareResolver;
use OCA\OpenRegister\Service\RecordTemplate\RecordTemplateCollaborators;
use OCA\OpenRegister\Service\RecordTemplate\RecordTemplateService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Pins the ports between the record template service and Core's share rules.
 */
final class RecordTemplateServicePortsTest extends TestCase {

	/**
	 * The constructor names only Kernel ports for the reach and the share rules.
	 *
	 * @return void
	 */
	public function testConstructorTypesAgainstKernelPorts(): void {
		$types = [];
		foreach ((new ReflectionClass(RecordTemplateService::class))->getConstructor()->getParameters() as $parameter) {
			$type = $parameter->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $type);
			$types[$parameter->getName()] = $type->getName();
		}

		$this->assertSame(ViewerReachInterface::class, $types['viewers']);
		$this->assertSame(ViewShareRulesInterface::class, $types['shares']);
		foreach ($types as $name => $class) {
			$this->assertStringStartsNotWith('OCA\\OpenRegister\\Service\\Rbac\\', $class, $name.' must reach Rbac through a port');
		}
	}//end testConstructorTypesAgainstKernelPorts()

	/**
	 * The share rules port is bound to the class that holds the rules, and the levels kept their values.
	 *
	 * @return void
	 */
	public function testPortIsBoundToTheShareResolver(): void {
		$this->assertSame(ViewShareResolver::class, CoreServiceBindings::bindings()[ViewShareRulesInterface::class] ?? null);
		$this->assertInstanceOf(ViewShareRulesInterface::class, new ViewShareResolver());
		$this->assertSame('owner', ViewShareResolver::ACCESS_OWNER);
		$this->assertSame('write', ViewShareResolver::ACCESS_WRITE);
		$this->assertSame('read', ViewShareResolver::ACCESS_READ);
		$this->assertSame(['read', 'write'], ViewShareResolver::MODES);
	}//end testPortIsBoundToTheShareResolver()

	/**
	 * Reading a template asks the injected share rules for the caller's access.
	 *
	 * @return void
	 */
	public function testGetAsksTheShareRulesPort(): void {
		$template = new RecordTemplate();
		$template->setUuid('t-1');
		$template->setOwner('alice');
		$template->setSchema('5');

		$mapper = $this->createMock(RecordTemplateMapper::class);
		$mapper->method('findByUuid')->willReturn($template);

		$reach = new ViewerReach(userId: 'bob', groups: ['kcc'], isAdmin: false);

		$shares = $this->createMock(ViewShareRulesInterface::class);
		$shares->expects($this->once())
			->method('accessOf')
			->with($this->isType('array'), $reach)
			->willReturn(ViewShareRulesInterface::ACCESS_READ);

		$viewers = $this->createMock(ViewerReachInterface::class);
		$viewers->method('shareFindings')->willReturn([]);

		$service = new RecordTemplateService(
			store: new RecordTemplateCollaborators(mapper: $mapper, schemas: $this->schemas(), logger: new NullLogger()),
			permissions: $this->permissions(),
			viewers: $viewers,
			shares: $shares
		);

		$this->assertSame(ViewShareRulesInterface::ACCESS_READ, $service->get(uuid: 't-1', reach: $reach)->getAccess());
	}//end testGetAsksTheShareRulesPort()

	/**
	 * The schema lookups the collaborators need.
	 *
	 * @return mixed
	 */
	private function schemas(): mixed {
		$type = (new ReflectionClass(RecordTemplateCollaborators::class))->getConstructor()->getParameters()[1]->getType();
		return $this->createMock($type->getName());
	}//end schemas()

	/**
	 * A permission check that grants creation.
	 *
	 * @return PermissionCheckInterface
	 */
	private function permissions(): PermissionCheckInterface {
		$permissions = $this->createMock(PermissionCheckInterface::class);
		$permissions->method('hasPermission')->willReturn(true);
		return $permissions;
	}//end permissions()
}//end class
