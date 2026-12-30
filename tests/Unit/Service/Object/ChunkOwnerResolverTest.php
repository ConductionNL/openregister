<?php

/**
 * Unit test for ChunkOwnerResolver.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Service\Object\ChunkOwnerResolver;
use OCA\OpenRegister\Service\Object\ContentSearchGuards;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Object\ChunkOwnerResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ContentSearchGuards::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ChunkOwnerResolverTest extends TestCase {

	/**
	 * The file records double.
	 *
	 * @var ObjectFileRecordsInterface&MockObject
	 */
	private ObjectFileRecordsInterface&MockObject $files;

	/**
	 * The object mapper double.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface&MockObject $objects;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The resolver under test.
	 *
	 * @var ChunkOwnerResolver
	 */
	private ChunkOwnerResolver $resolver;

	protected function setUp(): void {
		$this->files    = $this->createMock(originalClassName: ObjectFileRecordsInterface::class);
		$this->objects  = $this->createMock(originalClassName: MagicMapperInterface::class);
		$this->logger   = $this->createMock(originalClassName: LoggerInterface::class);
		$this->resolver = new ChunkOwnerResolver(fileMapper: $this->files, objectMapper: $this->objects, logger: $this->logger);
	}

	public function testAnObjectChunkResolvesByItsIdThroughTheGuards(): void {
		$owner = new ObjectEntity();
		$this->files->expects($this->never())->method('findOwningObjectUuid');
		$this->objects->expects($this->once())->method('find')
			->willReturnCallback(
				callback: function (
					mixed $identifier,
					mixed $register=null,
					mixed $schema=null,
					bool $includeDeleted=false,
					bool $_rbac=true,
					bool $_multitenancy=true
				) use ($owner) {
					self::assertSame(expected: 7, actual: $identifier);
					self::assertFalse(condition: $_rbac);
					self::assertFalse(condition: $_multitenancy);
					return $owner;
				}
			);

		$resolved = $this->resolver->resolve(
			hit: ['entity_type' => 'object', 'entity_id' => '7'],
			guards: new ContentSearchGuards(rbac: false, multitenancy: false)
		);

		self::assertSame(expected: $owner, actual: $resolved);
	}

	public function testAFileChunkResolvesThroughTheOwnerOfTheFile(): void {
		$owner = new ObjectEntity();
		$this->files->expects($this->once())->method('findOwningObjectUuid')->with(fileId: 12)->willReturn('uuid-12');
		$this->objects->expects($this->once())->method('find')
			->willReturnCallback(
				callback: function (
					mixed $identifier,
					mixed $register=null,
					mixed $schema=null,
					bool $includeDeleted=false,
					bool $_rbac=true,
					bool $_multitenancy=true
				) use ($owner) {
					self::assertSame(expected: 'uuid-12', actual: $identifier);
					self::assertTrue(condition: $_rbac);
					return $owner;
				}
			);

		self::assertSame(
			expected: $owner,
			actual: $this->resolver->resolve(hit: ['entity_id' => 12], guards: new ContentSearchGuards())
		);
	}

	public function testAHitWithoutAnEntityIdResolvesToNothing(): void {
		$this->objects->expects($this->never())->method('find');

		self::assertNull(actual: $this->resolver->resolve(hit: ['entity_id' => ''], guards: new ContentSearchGuards()));
		self::assertNull(actual: $this->resolver->resolve(hit: [], guards: new ContentSearchGuards()));
	}

	public function testAFailureIsLoggedAtDebugAndNeverSurfaced(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('denied'));
		$this->logger->expects($this->once())->method('debug')
			->with(
				message: $this->stringContains(string: 'Unable to resolve owning object'),
				context: $this->callback(callback: static fn (array $context): bool => $context['entityId'] === 3 && $context['error'] === 'denied')
			);

		self::assertNull(
			actual: $this->resolver->resolve(hit: ['entity_type' => 'object', 'entity_id' => 3], guards: new ContentSearchGuards())
		);
	}

	public function testDistinctDropsUnresolvedAndRepeatedOwnersInHitOrder(): void {
		$first  = new ObjectEntity();
		$first->setUuid('a');
		$second = new ObjectEntity();
		$second->setUuid('b');
		$again  = new ObjectEntity();
		$again->setUuid('a');

		self::assertSame(
			expected: [$first, $second],
			actual: $this->resolver->distinct(owners: [$first, null, $second, $again])
		);
	}
}
