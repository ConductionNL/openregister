<?php

/**
 * OwnershipChildReader: the same-owner children an ownership handover carries along.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the ownership child reader.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\PartialObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\ObjectLookup;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipChildReader;
use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use OCA\OpenRegister\Service\Rbac\OwnershipSources;
use OCA\OpenRegister\Service\Rbac\PrincipalDirectory;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for OwnershipChildReader.
 */
class OwnershipChildReaderTest extends TestCase {

	/**
	 * The magic mapper.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface&MockObject $magic;

	/**
	 * The register mapper.
	 *
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface&MockObject $registers;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The unit under test.
	 *
	 * @var OwnershipChildReader
	 */
	private OwnershipChildReader $reader;

	/**
	 * Wire the reader over mocked mappers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->magic     = $this->createMock(MagicMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->reader    = new OwnershipChildReader(
			sources: new OwnershipSources(
				directory: new PrincipalDirectory(
					userManager: $this->createMock(IUserManager::class),
					groupManager: $this->createMock(IGroupManager::class)
				),
				lookup: new ObjectLookup(magicMapper: $this->magic, registerMapper: $this->registers, schemaMapper: $this->schemas)
			),
			log: new OwnershipLog(logger: $this->logger)
		);
	}

	/**
	 * An object with this uuid and owner.
	 *
	 * @param string|null $uuid  The uuid.
	 * @param string|null $owner The owner.
	 * @param string      $class The entity class.
	 *
	 * @return ObjectEntity
	 */
	private function object(?string $uuid, ?string $owner='bob', string $class=ObjectEntity::class): ObjectEntity {
		$object = new $class();
		$object->setUuid($uuid);
		$object->setOwner($owner);
		return $object;
	}

	/**
	 * A record of root, owned by bob.
	 *
	 * @param int $depth The record depth.
	 *
	 * @return OwnedRecord
	 */
	private function root(int $depth=0): OwnedRecord {
		return new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->object('root'), depth: $depth);
	}

	/**
	 * Candidates come from the relations column; a failure is logged and gives none.
	 *
	 * @return void
	 */
	public function testCandidates(): void {
		$child = $this->object('c1');
		$this->magic->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			static function (string $uuid) use ($child): array {
				if ($uuid === 'broken') {
					throw new RuntimeException('db');
				}
				return [$child];
			}
		);
		$this->assertSame([$child], $this->reader->candidates('root'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[ObjectOwnershipService] Could not read the children of a record',
			$this->callback(static fn (array $c): bool => $c['uuid'] === 'broken' && $c['error'] === 'db')
		);
		$this->assertSame([], $this->reader->candidates('broken'));
	}

	/**
	 * A whole child is itself; a partial one is reloaded, and only a whole result counts.
	 *
	 * @return void
	 */
	public function testWhole(): void {
		$whole = $this->object('c1');
		$this->assertSame($whole, $this->reader->whole($whole));
		$reloaded = $this->object('c2');
		$this->magic->method('findAcross')->willReturnOnConsecutiveCalls(
			['object' => $reloaded],
			['object' => $this->object('c2', 'bob', PartialObjectEntity::class)],
			[],
			$this->throwException(new RuntimeException('gone'))
		);
		$partial = $this->object('c2', 'bob', PartialObjectEntity::class);
		$this->assertSame($reloaded, $this->reader->whole($partial));
		$this->assertNull($this->reader->whole($partial));
		$this->assertNull($this->reader->whole($partial));
		$this->logger->expects($this->once())->method('warning');
		$this->assertNull($this->reader->whole($partial));
	}

	/**
	 * The family walks same-owner children breadth-first, once each, to the depth limit.
	 *
	 * @return void
	 */
	public function testFamilyWalksSameOwnerChildrenOnce(): void {
		$tree = [
			'root' => [$this->object('a'), $this->object('b'), $this->object('x', 'carol')],
			'a' => [$this->object('a1'), $this->object('b'), $this->object('root')],
			'b' => [$this->object('b1'), $this->object(null)],
			'a1' => [$this->object('a2')],
			'b1' => [],
			'a2' => [$this->object('a3')],
		];
		$this->magic->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			static fn (string $uuid): array => ($tree[$uuid] ?? [])
		);
		$uuids = static fn (iterable $family): array => array_map(
			static fn (ObjectEntity $o): ?string => $o->getUuid(),
			iterator_to_array($family, false)
		);
		$this->assertSame(['a', 'b', 'a1', 'b1', 'a2', 'a3'], $uuids($this->reader->family($this->root(), 10)));
		$this->assertSame(['a', 'b', 'a1', 'b1'], $uuids($this->reader->family($this->root(), 2)));
		$this->assertSame(['a', 'b'], $uuids($this->reader->family($this->root(1), 2)));
		$this->assertSame([], $uuids($this->reader->family($this->root(), 0)));
	}

	/**
	 * recordOf and schemaOf read the child's register and schema by id.
	 *
	 * @return void
	 */
	public function testRecordOfAndSchemaOf(): void {
		$child = $this->object('c1');
		$child->setRegister('4');
		$child->setSchema('9');
		$register = new Register();
		$schema   = new Schema();
		$this->registers->method('find')->with(4)->willReturn($register);
		$this->schemas->method('find')->with(9)->willReturnOnConsecutiveCalls($schema, $schema, $this->throwException(new RuntimeException('x')));
		$record = $this->reader->recordOf($child, 3);
		$this->assertSame([$register, $schema, $child, 3], [$record->register, $record->schema, $record->object, $record->depth]);
		$this->assertSame($schema, $this->reader->schemaOf($child));
		$this->assertNull($this->reader->schemaOf($child));
	}

	/**
	 * A named record resolves across sources; without a register or schema it is null.
	 *
	 * @return void
	 */
	public function testRecordNamed(): void {
		$object = $this->object('n1');
		$this->magic->method('findAcross')->with($this->callback(static fn (MagicIdentifierFind $find): bool => $find->identifier === 'n1' && $find->includeDeleted === false))->willReturnOnConsecutiveCalls(
			['register' => new Register(), 'schema' => new Schema(), 'object' => $object],
			['register' => null, 'schema' => new Schema(), 'object' => $object],
			['register' => new Register(), 'schema' => 'x', 'object' => $object]
		);
		$this->assertSame($object, $this->reader->recordNamed('n1')->object);
		$this->assertNull($this->reader->recordNamed('n1'));
		$this->assertNull($this->reader->recordNamed('n1'));
	}
}
