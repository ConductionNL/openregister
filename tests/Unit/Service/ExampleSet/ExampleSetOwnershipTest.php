<?php

/**
 * ExampleSetOwnership: reading an object's owner without RBAC, and handing an
 * object to an account as the system, with every refusal reported as text.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnership;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipService;
use OCA\OpenRegister\Service\Rbac\OwnershipReassignment;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Example-set ownership.
 */
class ExampleSetOwnershipTest extends TestCase {

	/**
	 * A stand-in for the object service: records its calls and answers from
	 * the values the test sets.
	 *
	 * @param object|null     $found  What find() returns.
	 * @param \Throwable|null $throws What find() or runAsSystem() throws.
	 *
	 * @return object The stand-in.
	 */
	private function objectService(?object $found = null, ?\Throwable $throws = null): object {
		return new class ($found, $throws) {
			/** @var array<int, array<string, mixed>> */
			public array $finds = [];

			public int $systemRuns = 0;

			public function __construct(private ?object $found, private ?\Throwable $throws) {
			}

			public function find(string $id, ObjectFindOptions $options, bool $_rbac, bool $_multitenancy): ?object {
				$this->finds[] = ['id' => $id, 'options' => $options, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				if ($this->throws !== null) {
					throw $this->throws;
				}

				return $this->found;
			}

			public function runAsSystem(callable $work): mixed {
				$this->systemRuns++;
				if ($this->throws !== null) {
					throw $this->throws;
				}

				return $work();
			}
		};
	}//end objectService()

	/**
	 * An object with an owner.
	 *
	 * @param string|null $owner The owner.
	 *
	 * @return object The object.
	 */
	private function owned(?string $owner): object {
		return new class ($owner) {
			public function __construct(private ?string $owner) {
			}

			public function getOwner(): ?string {
				return $this->owner;
			}
		};
	}//end owned()

	public function testOwnerOfFindsTheObjectWithoutRbacOrMultitenancy(): void {
		$service = $this->objectService(found: $this->owned('alice'));
		$ownership = new ExampleSetOwnership(service: static fn () => $service, container: $this->createMock(ContainerInterface::class));

		$this->assertSame('alice', $ownership->ownerOf(new ObjectRef(register: 'demo', schema: 'case', id: 'obj-1')));
		$this->assertCount(1, $service->finds);
		$this->assertSame('obj-1', $service->finds[0]['id']);
		$this->assertFalse($service->finds[0]['rbac']);
		$this->assertFalse($service->finds[0]['multitenancy']);
		$this->assertSame('demo', $service->finds[0]['options']->register);
		$this->assertSame('case', $service->finds[0]['options']->schema);
	}//end testOwnerOfFindsTheObjectWithoutRbacOrMultitenancy()

	public function testOwnerOfIsNullWhenTheObjectIsMissingOrTheServiceIsAbsent(): void {
		$container = $this->createMock(ContainerInterface::class);
		$ref = new ObjectRef(register: 1, schema: 2, id: 'gone');
		$missing = $this->objectService(found: null);

		$this->assertNull((new ExampleSetOwnership(service: static fn () => $missing, container: $container))->ownerOf($ref));
		$this->assertNull((new ExampleSetOwnership(service: static fn () => null, container: $container))->ownerOf($ref));
	}//end testOwnerOfIsNullWhenTheObjectIsMissingOrTheServiceIsAbsent()

	public function testOwnerOfIsNullWhenTheLookupThrows(): void {
		$service = $this->objectService(throws: new RuntimeException('no such schema'));
		$ownership = new ExampleSetOwnership(service: static fn () => $service, container: $this->createMock(ContainerInterface::class));

		$this->assertNull($ownership->ownerOf(new ObjectRef(register: 'demo', schema: 'case', id: 'obj-1')));
	}//end testOwnerOfIsNullWhenTheLookupThrows()

	public function testAssignOwnerSaysWhyWhenTheServiceIsAbsent(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$ownership = new ExampleSetOwnership(service: static fn () => null, container: $container);

		$this->assertSame("OpenRegister's object service is not available", $ownership->assignOwner(id: 'obj-1', owner: 'bob'));
	}//end testAssignOwnerSaysWhyWhenTheServiceIsAbsent()

	public function testAssignOwnerReassignsAsTheSystemWithoutCascade(): void {
		$service = $this->objectService();
		$reassigner = $this->createMock(ObjectOwnershipService::class);
		$reassigner->expects($this->once())
			->method('reassign')
			->with(
				$this->identicalTo(['obj-1']),
				$this->callback(static fn (OwnershipReassignment $r): bool => $r->newOwner === 'bob' && $r->cascade === false)
			)
			->willReturn(['failed' => []]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOwnershipService::class)->willReturn($reassigner);
		$ownership = new ExampleSetOwnership(service: static fn () => $service, container: $container);

		$this->assertSame('', $ownership->assignOwner(id: 'obj-1', owner: 'bob'));
		$this->assertSame(1, $service->systemRuns);
	}//end testAssignOwnerReassignsAsTheSystemWithoutCascade()

	public function testAssignOwnerJoinsTheReasonsOfEveryFailure(): void {
		$service = $this->objectService();
		$reassigner = $this->createMock(ObjectOwnershipService::class);
		$reassigner->method('reassign')->willReturn([
			'failed' => [
				['id' => 'obj-1', 'reason' => 'locked'],
				['id' => 'obj-1', 'reason' => 'unknown account'],
			],
		]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($reassigner);
		$ownership = new ExampleSetOwnership(service: static fn () => $service, container: $container);

		$this->assertSame('locked; unknown account', $ownership->assignOwner(id: 'obj-1', owner: 'bob'));
	}//end testAssignOwnerJoinsTheReasonsOfEveryFailure()

	public function testAssignOwnerReturnsTheMessageOfAThrowable(): void {
		$service = $this->objectService(throws: new RuntimeException('database is read-only'));
		$ownership = new ExampleSetOwnership(service: static fn () => $service, container: $this->createMock(ContainerInterface::class));

		$this->assertSame('database is read-only', $ownership->assignOwner(id: 'obj-1', owner: 'bob'));
	}//end testAssignOwnerReturnsTheMessageOfAThrowable()
}//end class
