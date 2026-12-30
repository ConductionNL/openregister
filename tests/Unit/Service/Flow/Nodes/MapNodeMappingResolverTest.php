<?php

/**
 * Unit tests for MapNodeMappingResolver.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingLookupInterface;
use OCA\OpenRegister\Service\Flow\Nodes\MapNodeMappingResolver;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\MapNodeMappingResolver::class)]
final class MapNodeMappingResolverTest extends TestCase {

	/**
	 * A mapping object with a name, to tell results apart.
	 *
	 * @param string $name The name.
	 *
	 * @return stdClass The mapping.
	 */
	private static function mapping(string $name): stdClass {
		$mapping = new stdClass();
		$mapping->name = $name;

		return $mapping;
	}

	/**
	 * An all-digit reference is looked up as an integer id.
	 *
	 * @return void
	 */
	public function testDigitsResolveByIntegerId(): void {
		$mapper = $this->createMock(originalClassName: MappingLookupInterface::class);
		$mapper->expects($this->once())->method('find')->with(42)->willReturn(self::mapping(name: 'by-id'));
		$mapper->expects($this->never())->method('findByRef');

		$resolved = (new MapNodeMappingResolver(mapper: $mapper))->resolve(reference: '42');

		$this->assertSame(expected: 'by-id', actual: $resolved->name);
	}

	/**
	 * An unknown numeric id is refused with the id in the message and the cause kept.
	 *
	 * @return void
	 */
	public function testUnknownIdThrowsWithCause(): void {
		$mapper = $this->createMock(originalClassName: MappingLookupInterface::class);
		$mapper->method('find')->willThrowException(new DoesNotExistException('gone'));
		$mapper->expects($this->never())->method('findByRef');

		try {
			(new MapNodeMappingResolver(mapper: $mapper))->resolve(reference: '7');
			$this->fail(message: 'An unknown id must throw.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'No mapping with id "7".', actual: $e->getMessage());
			$this->assertInstanceOf(expected: DoesNotExistException::class, actual: $e->getPrevious());
		}
	}

	/**
	 * A uuid or slug resolves through find() before the reference column is read.
	 *
	 * @return void
	 */
	public function testSlugResolvesThroughFind(): void {
		$mapper = $this->createMock(originalClassName: MappingLookupInterface::class);
		$mapper->expects($this->once())->method('find')->with('my-mapping')->willReturn(self::mapping(name: 'by-slug'));
		$mapper->expects($this->never())->method('findByRef');

		$resolved = (new MapNodeMappingResolver(mapper: $mapper))->resolve(reference: 'my-mapping');

		$this->assertSame(expected: 'by-slug', actual: $resolved->name);
	}

	/**
	 * When find() fails, the first mapping whose reference matches is used.
	 *
	 * @return void
	 */
	public function testFallsBackToFirstReferenceMatch(): void {
		$mapper = $this->createMock(originalClassName: MappingLookupInterface::class);
		$mapper->method('find')->willThrowException(new Exception('no such uuid or slug'));
		$mapper->expects($this->once())->method('findByRef')->with('ref-1')
			->willReturn([self::mapping(name: 'first'), self::mapping(name: 'second')]);

		$resolved = (new MapNodeMappingResolver(mapper: $mapper))->resolve(reference: 'ref-1');

		$this->assertSame(expected: 'first', actual: $resolved->name);
	}

	/**
	 * Nothing matching by any identifier is refused, also when the reference lookup itself fails.
	 *
	 * @return void
	 */
	public function testNoMatchThrows(): void {
		$mapper = $this->createMock(originalClassName: MappingLookupInterface::class);
		$mapper->method('find')->willThrowException(new Exception('no such uuid or slug'));
		$mapper->method('findByRef')->willThrowException(new Exception('lookup failed'));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'No mapping matches "missing" by id, uuid, slug or reference.');

		(new MapNodeMappingResolver(mapper: $mapper))->resolve(reference: 'missing');
	}

	/**
	 * An empty reference list is refused too.
	 *
	 * @return void
	 */
	public function testEmptyReferenceMatchThrows(): void {
		$mapper = $this->createMock(originalClassName: MappingLookupInterface::class);
		$mapper->method('find')->willThrowException(new Exception('no such uuid or slug'));
		$mapper->method('findByRef')->willReturn([]);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'No mapping matches "none"');

		(new MapNodeMappingResolver(mapper: $mapper))->resolve(reference: 'none');
	}
}
