<?php

/**
 * MagicMapper::findUnscoped() is the system read of Core's object reader port: find() with RBAC and multitenancy off.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The unscoped read asks find() for the identifier across every table, no deleted rows, RBAC and multitenancy off.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class MagicMapperFindUnscopedTest extends TestCase {

	public function testItIsOnTheObjectReaderPort(): void {
		$this->assertTrue(method_exists(ObjectReaderInterface::class, 'findUnscoped'));
		$this->assertTrue(is_subclass_of(MagicMapper::class, ObjectReaderInterface::class));
	}//end testItIsOnTheObjectReaderPort()

	public function testItIsFindWithRbacAndMultitenancyOff(): void {
		$found  = new ObjectEntity();
		$mapper = $this->getMockBuilder(MagicMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$mapper->expects($this->once())
			->method('find')
			->with('a-uuid', null, null, false, false, false)
			->willReturn($found);

		$this->assertSame($found, $mapper->findUnscoped('a-uuid'));
	}//end testItIsFindWithRbacAndMultitenancyOff()

	public function testAnIntegerIdIsPassedAsIs(): void {
		$mapper = $this->getMockBuilder(MagicMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$mapper->expects($this->once())->method('find')->with(42, null, null, false, false, false)->willReturn(new ObjectEntity());

		$mapper->findUnscoped(42);
	}//end testAnIntegerIdIsPassedAsIs()

	public function testAMissingObjectReachesTheCaller(): void {
		$mapper = $this->getMockBuilder(MagicMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$mapper->method('find')->willThrowException(new DoesNotExistException('none'));

		$this->expectException(DoesNotExistException::class);
		$mapper->findUnscoped('gone');
	}//end testAMissingObjectReachesTheCaller()
}//end class
