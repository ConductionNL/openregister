<?php

/**
 * MagicMapper's answers to degenerate input: a count over no usable
 * register/schema pair, and a location cache whose factory cannot be resolved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * Tests for degenerate inputs.
 */
#[CoversClass(MagicMapper::class)]
class MagicMapperDegenerateInputsTest extends TestCase {

	public function testACountOverPairsWithoutARegisterOrSchemaIsZeroWithoutAQuery(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$db->expects($this->never())->method('executeQuery');

		$mapper = $this->mapper(properties: ['db' => $db]);

		$count = (new ReflectionMethod(MagicMapper::class, 'countUnionBatch'))->invoke($mapper, [], [['register' => null, 'schema' => null], []]);

		$this->assertSame(0, $count);
	}//end testACountOverPairsWithoutARegisterOrSchemaIsZeroWithoutAQuery()

	public function testALocationCacheWhoseFactoryCannotBeResolvedIsNoneAndIsNotAskedForAgain(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->willThrowException(new RuntimeException('no cache'));

		$mapper = $this->mapper(properties: ['container' => $container, 'locationCache' => false]);
		$method = new ReflectionMethod(MagicMapper::class, 'locationCache');

		$this->assertNull($method->invoke($mapper));
		$this->assertNull($method->invoke($mapper));
	}//end testALocationCacheWhoseFactoryCannotBeResolvedIsNoneAndIsNotAskedForAgain()

	/**
	 * A mapper without its constructor, with the given properties set.
	 *
	 * @param array<string, mixed> $properties Property name => value.
	 *
	 * @return MagicMapper
	 */
	private function mapper(array $properties): MagicMapper {
		$mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		foreach ($properties as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}//end mapper()
}//end class
