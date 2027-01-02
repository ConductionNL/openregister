<?php

/**
 * Unit tests for MergeSnapshotRestorer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Merge\MergeObjectWrites;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCA\OpenRegister\Service\Merge\MergeSchemaConfig;
use OCA\OpenRegister\Service\Merge\MergeSnapshotRestorer;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeSnapshotRestorer
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Service\Merge\MergeObjectWrites
 * @uses   \OCA\OpenRegister\Service\Merge\MergeReportingServices
 * @uses   \OCA\OpenRegister\Service\Merge\MergeSchemaConfig
 * @uses   \OCA\OpenRegister\Service\Merge\RoundTripDates
 * @uses   \OCA\OpenRegister\Service\WriteCause
 */
final class MergeSnapshotRestorerTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private LoggerInterface&MockObject $logger;

	private MergeSnapshotRestorer $restorer;

	/** @var array<string, ObjectEntity> */
	private array $stored = [];

	/** @var array<int, array<string, mixed>> */
	private array $saved = [];

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->objects->method('find')->willReturnCallback(fn (string $id) => ($this->stored[$id] ?? null));
		$this->objects->method('saveObject')->willReturnCallback(function (ObjectEntity $object): ObjectEntity {
			$this->saved[] = $object->getObject();
			return $object;
		});
		$reporting      = new MergeReportingServices($this->createMock(IEventDispatcher::class), $this->createMock(AuditTrailMapperInterface::class), $this->logger);
		$mapper         = $this->createMock(SchemaMapperInterface::class);
		$this->restorer = new MergeSnapshotRestorer(new MergeObjectWrites($this->objects, $reporting), new MergeSchemaConfig($mapper));
	}//end setUp()

	private function stored(string $uuid, array $data): void {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);
		$this->stored[$uuid] = $entity;
	}//end stored()

	public function testObjectsAreRestoredToTheirSnapshotState(): void {
		$this->stored('a', ['name' => 'changed']);
		$kept = $this->restorer->restoreSnapshot(['objects' => ['a' => ['name' => 'original'], 'gone' => ['name' => 'x']]]);
		$this->assertSame([], $kept);
		$this->assertCount(1, $this->saved);
		$this->assertSame('original', $this->saved[0]['name']);
	}//end testObjectsAreRestoredToTheirSnapshotState()

	public function testAReferenceEditedSinceTheMergeIsKept(): void {
		$this->stored('x', ['ref' => 'edited-by-user']);
		$kept = $this->restorer->restoreSnapshot([
			'objects' => [],
			'referenceMoves' => [['object' => 'x', 'path' => 'ref', 'before' => 'from-1', 'after' => 'into-1']],
		]);
		$this->assertSame([['object' => 'x', 'path' => 'ref']], $kept);
		$this->assertSame([], $this->saved);
	}//end testAReferenceEditedSinceTheMergeIsKept()

	public function testAnUntouchedReferenceIsPutBack(): void {
		$this->stored('x', ['ref' => 'into-1']);
		$kept = $this->restorer->restoreSnapshot([
			'objects' => [],
			'referenceMoves' => [['object' => 'x', 'path' => 'ref', 'before' => 'from-1', 'after' => 'into-1']],
		]);
		$this->assertSame([], $kept);
		$this->assertSame('from-1', $this->saved[0]['ref']);
	}//end testAnUntouchedReferenceIsPutBack()

	public function testAMissingReferenceHolderIsReportedAsKept(): void {
		$kept = $this->restorer->restoreSnapshot([
			'objects' => [],
			'referenceMoves' => [['object' => 'nope', 'path' => 'ref', 'before' => 'a', 'after' => 'b'], 'junk', ['object' => '', 'path' => '']],
		]);
		$this->assertSame([['object' => 'nope', 'path' => 'ref']], $kept);
	}//end testAMissingReferenceHolderIsReportedAsKept()

	public function testReverseFkMovesPointTheSourceBackAtItsPriorOwner(): void {
		$this->stored('s1', ['master' => 'into-1']);
		$this->restorer->restoreSnapshot([
			'objects' => [],
			'reverseFkMoves' => [['sourceUuid' => 's1', 'referenceField' => 'master', 'prior' => 'from-1'], ['sourceUuid' => '', 'referenceField' => 'master'], 'junk'],
		]);
		$this->assertCount(1, $this->saved);
		$this->assertSame('from-1', $this->saved[0]['master']);
	}//end testReverseFkMovesPointTheSourceBackAtItsPriorOwner()

	public function testSourceLinksAreLoggedOnlyAndLookupFailuresAreWarnings(): void {
		$this->stored('s1', []);
		$this->logger->expects($this->once())->method('debug')->with($this->stringContains('source "s1" prior owner "from-1"'));
		$this->restorer->restoreSnapshot(['objects' => [], 'sourceLinks' => ['s1' => 'from-1', 'absent' => 'from-1']]);
		$this->assertSame([], $this->saved);
	}//end testSourceLinksAreLoggedOnlyAndLookupFailuresAreWarnings()
}//end class
