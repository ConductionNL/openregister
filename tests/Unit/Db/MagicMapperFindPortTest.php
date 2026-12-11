<?php

/**
 * The two find methods MagicMapper adds for ObjectReaderInterface are its own timed find().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class MagicMapperFindPortTest extends TestCase {

	public function testTheMapperIsTheReaderPort(): void {
		$this->assertContains(ObjectReaderInterface::class, class_implements(MagicMapper::class));
	}

	public function testFindOneIsFindWithTheChecksOn(): void {
		$found  = new ObjectEntity();
		$mapper = $this->mapperExpecting(args: ['u-1', null, null, false, true, true], found: $found);

		$this->assertSame($found, $mapper->findOne(identifier: 'u-1'));
	}

	public function testFindOneSearchesTheGivenTable(): void {
		$table  = new RegisterSchema(register: new Register(), schema: new Schema());
		$found  = new ObjectEntity();
		$mapper = $this->mapperExpecting(args: [7, $table->register, $table->schema, false, true, true], found: $found);

		$this->assertSame($found, $mapper->findOne(identifier: 7, table: $table));
	}

	public function testFindUnscopedIsFindWithoutRbacOrMultitenancy(): void {
		$table  = new RegisterSchema(register: new Register(), schema: new Schema());
		$found  = new ObjectEntity();
		$mapper = $this->mapperExpecting(args: ['u-2', $table->register, $table->schema, false, false, false], found: $found);

		$this->assertSame($found, $mapper->findUnscoped(identifier: 'u-2', table: $table));
	}

	public function testFindUnscopedWithoutATableScansEveryTable(): void {
		$found  = new ObjectEntity();
		$mapper = $this->mapperExpecting(args: ['u-3', null, null, false, false, false], found: $found);

		$this->assertSame($found, $mapper->findUnscoped(identifier: 'u-3'));
	}

	public function testANotFoundReachesTheCallerUnchanged(): void {
		$mapper = $this->getMockBuilder(MagicMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$mapper->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(DoesNotExistException::class);
		$mapper->findUnscoped(identifier: 'missing');
	}

	/**
	 * A mapper whose find() expects exactly these arguments once.
	 *
	 * @param array<int, mixed> $args  find()'s identifier, register, schema, includeDeleted, _rbac, _multitenancy.
	 * @param ObjectEntity      $found What find() returns.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapperExpecting(array $args, ObjectEntity $found): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$mapper->expects($this->once())->method('find')->with(...$args)->willReturn($found);

		return $mapper;
	}
}
