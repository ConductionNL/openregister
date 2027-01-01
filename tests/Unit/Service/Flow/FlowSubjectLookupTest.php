<?php

/**
 * Unit tests for FlowSubjectLookup, which finds a flow's subject object without access checks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Flow\FlowSubjectLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The subject is found by id in its register and schema with RBAC and multitenancy off; anything else gives null.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowSubjectLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
final class FlowSubjectLookupTest extends TestCase {

	/**
	 * The object is found in the reference's register and schema, without access checks, and the service is resolved once.
	 *
	 * @return void
	 */
	public function testTheSubjectIsFoundWithoutAccessChecks(): void {
		$subject = new ObjectEntity();
		$objects = $this->createMock(type: ObjectOperationsInterface::class);
		$objects->expects($this->exactly(count: 2))->method('find')
			->willReturnCallback(
				function (string $id, ObjectFindOptions $options, bool $_rbac, bool $_multitenancy) use ($subject): ObjectEntity {
					$this->assertSame(expected: ['obj-1', 3, 'case', false, false], actual: [$id, $options->register, $options->schema, $_rbac, $_multitenancy]);
					return $subject;
				}
			);
		$lookup = $this->lookup(objects: $objects);

		$this->assertSame(expected: $subject, actual: $lookup->find(ref: new ObjectRef(register: 3, schema: 'case', id: 'obj-1')));
		$this->assertSame(expected: $subject, actual: $lookup->find(ref: new ObjectRef(register: 3, schema: 'case', id: 'obj-1')));
	}//end testTheSubjectIsFoundWithoutAccessChecks()

	/**
	 * A lookup that fails, or that returns something other than an object, gives null.
	 *
	 * @return void
	 */
	public function testAMissingSubjectGivesNull(): void {
		$failing = $this->createMock(type: ObjectOperationsInterface::class);
		$failing->method('find')->willThrowException(new RuntimeException('gone'));
		$this->assertNull(actual: $this->lookup(objects: $failing)->find(ref: new ObjectRef(register: 3, schema: 'case', id: 'x')));

		$empty = $this->createMock(type: ObjectOperationsInterface::class);
		$empty->method('find')->willReturn(null);
		$this->assertNull(actual: $this->lookup(objects: $empty)->find(ref: new ObjectRef(register: 3, schema: 'case', id: 'x')));
	}//end testAMissingSubjectGivesNull()

	/**
	 * A lookup over a container that holds the given object service and expects to be asked for it once.
	 *
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return FlowSubjectLookup
	 */
	private function lookup(ObjectOperationsInterface $objects): FlowSubjectLookup {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);

		return new FlowSubjectLookup(container: $container);
	}//end lookup()
}//end class
