<?php

/**
 * Unit tests for ExampleSetOwnership.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnershipReassignment;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnership;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Reading an example object's owner and handing it to another owner, without letting a failure escape.
 */
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\OwnershipReassignment::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ExampleSetOwnershipTest extends TestCase {

	private static function ref(): ObjectRef {
		return new ObjectRef(register: 'cases', schema: 'case', id: 'obj-1');
	}

	/**
	 * Ownership over the given object service and grants.
	 *
	 * @param ObjectService|null         $service The object service, or null when it cannot be built.
	 * @param ObjectGrantsInterface|null $grants  The grants.
	 *
	 * @return ExampleSetOwnership
	 */
	private function ownership(?ObjectService $service, ?ObjectGrantsInterface $grants=null): ExampleSetOwnership {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectGrantsInterface::class)->willReturn($grants ?? $this->createMock(ObjectGrantsInterface::class));

		return new ExampleSetOwnership(objectService: static fn (): ?ObjectService => $service, container: $container);
	}

	/**
	 * An object service whose runAsSystem runs the operation.
	 *
	 * @return ObjectService
	 */
	private function systemRunner(): ObjectService {
		$service = $this->createMock(ObjectService::class);
		$service->method('runAsSystem')->willReturnCallback(static fn (callable $operation): mixed => $operation());

		return $service;
	}

	public function testTheOwnerIsReadWithoutRbacOrMultitenancy(): void {
		$object = new ObjectEntity();
		$object->setOwner('alice');
		$service = $this->createMock(ObjectService::class);
		$service->expects($this->once())->method('find')->with(
			'obj-1',
			$this->callback(static fn (object $options): bool => $options->register === 'cases' && $options->schema === 'case'),
			false,
			false
		)->willReturn($object);

		$this->assertSame('alice', $this->ownership(service: $service)->ownerOf(self::ref()));
	}

	public function testAnOwnerThatCannotBeReadIsNull(): void {
		$service = $this->createMock(ObjectService::class);
		$service->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertNull($this->ownership(service: $service)->ownerOf(self::ref()));
		$this->assertNull($this->ownership(service: null)->ownerOf(self::ref()));
	}

	public function testWithoutAnObjectServiceNoOwnerIsAssigned(): void {
		$this->assertSame('OpenRegister\'s object service is not available', $this->ownership(service: null)->assignOwner('obj-1', 'bob'));
	}

	public function testTheOwnerIsReassignedAsSystemWithoutCascade(): void {
		$grants = $this->createMock(ObjectGrantsInterface::class);
		$grants->expects($this->once())->method('reassign')->with(
			['obj-1'],
			$this->callback(static fn (OwnershipReassignment $reassignment): bool => $reassignment->newOwner === 'bob' && $reassignment->cascade === false)
		)->willReturn(['failed' => []]);

		$this->assertSame('', $this->ownership(service: $this->systemRunner(), grants: $grants)->assignOwner('obj-1', 'bob'));
	}

	public function testFailedReassignmentsAreJoinedIntoOneRefusal(): void {
		$grants = $this->createMock(ObjectGrantsInterface::class);
		$grants->method('reassign')->willReturn(['failed' => [['id' => 'obj-1', 'reason' => 'locked'], ['id' => 'obj-1', 'reason' => 'no owner']]]);

		$this->assertSame('locked; no owner', $this->ownership(service: $this->systemRunner(), grants: $grants)->assignOwner('obj-1', 'bob'));
	}

	public function testAReassignmentThatThrowsGivesItsMessage(): void {
		$grants = $this->createMock(ObjectGrantsInterface::class);
		$grants->method('reassign')->willThrowException(new RuntimeException('grants unavailable'));

		$this->assertSame('grants unavailable', $this->ownership(service: $this->systemRunner(), grants: $grants)->assignOwner('obj-1', 'bob'));
	}
}//end class
