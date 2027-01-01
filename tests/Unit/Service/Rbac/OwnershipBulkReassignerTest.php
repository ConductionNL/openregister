<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\ObjectLookup;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipBulkReassigner;
use OCA\OpenRegister\Service\Rbac\OwnershipChildReader;
use OCA\OpenRegister\Service\Rbac\OwnershipHandover;
use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use OCA\OpenRegister\Service\Rbac\OwnershipReassignment;
use OCA\OpenRegister\Service\Rbac\OwnershipSources;
use OCA\OpenRegister\Service\Rbac\OwnershipTransferLink;
use OCA\OpenRegister\Service\Rbac\PrincipalDirectory;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Reassigning many records at once: each identifier lands in transferred, unchanged or failed.
 */
final class OwnershipBulkReassignerTest extends TestCase {
	private MagicMapperInterface&MockObject $magic;

	private LoggerInterface&MockObject $logger;

	/**
	 * The records the transfer was called with, and the handover it got.
	 *
	 * @var array<int, array{0: OwnedRecord, 1: OwnershipHandover}>
	 */
	private array $transfers = [];

	protected function setUp(): void {
		$this->magic  = $this->createMock(MagicMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function reassigner(): OwnershipBulkReassigner {
		$log     = new OwnershipLog(logger: $this->logger);
		$sources = new OwnershipSources(
			directory: new PrincipalDirectory(
				userManager: $this->createMock(IUserManager::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			lookup: new ObjectLookup(
				magicMapper: $this->magic,
				registerMapper: $this->createMock(RegisterMapperInterface::class),
				schemaMapper: $this->createMock(SchemaMapperInterface::class)
			),
		);
		$transfer = function (OwnedRecord $record, OwnershipHandover $handover): array {
			$this->transfers[] = [$record, $handover];
			$uuid = (string)$record->object->getUuid();
			if ($uuid === 'same') {
				return ['changed' => false];
			}
			if ($uuid === 'boom') {
				throw new RuntimeException('Write refused');
			}
			return ['changed' => true, 'uuid' => $uuid, 'owner' => $handover->newOwner];
		};

		return new OwnershipBulkReassigner(
			children: new OwnershipChildReader(sources: $sources, log: $log),
			link: new OwnershipTransferLink(log: $log, transfer: \Closure::fromCallable($transfer)),
		);
	}

	private function records(string ...$found): void {
		$this->magic->method('findAcross')->willReturnCallback(
			function (MagicIdentifierFind $find) use ($found): array {
				$identifier = (string)$find->identifier;
				$object = new ObjectEntity();
				$object->setUuid($identifier);
				if (in_array($identifier, $found, true) === false) {
					return ['register' => null, 'schema' => null, 'object' => $object];
				}
				return ['register' => new Register(), 'schema' => new Schema(), 'object' => $object];
			}
		);
	}

	public function testEachIdentifierLandsInItsBucket(): void {
		$this->records('moved', 'same', 'boom');

		$result = $this->reassigner()->reassignAll(
			identifiers: ['moved', 'same', 'boom', 'orphan', '', 42],
			reassignment: new OwnershipReassignment(newOwner: 'bob', cascade: true)
		);

		$this->assertSame('bob', $result['newOwner']);
		$this->assertSame([['changed' => true, 'uuid' => 'moved', 'owner' => 'bob']], $result['transferred']);
		$this->assertSame(['same'], $result['unchanged']);
		$this->assertSame(
			[
				['identifier' => 'boom', 'reason' => 'Write refused'],
				['identifier' => 'orphan', 'reason' => 'The record has no register or schema'],
				['identifier' => '', 'reason' => 'An empty identifier cannot be resolved'],
				['identifier' => '', 'reason' => 'An empty identifier cannot be resolved'],
			],
			$result['failed']
		);
	}

	public function testTheTransferGetsTheReassignmentsHandover(): void {
		$this->records('moved');

		$this->reassigner()->reassignAll(identifiers: ['moved'], reassignment: new OwnershipReassignment(newOwner: 'carol', cascade: false));

		$this->assertCount(1, $this->transfers);
		$this->assertSame('moved', $this->transfers[0][0]->object->getUuid());
		$this->assertSame('carol', $this->transfers[0][1]->newOwner);
		$this->assertFalse($this->transfers[0][1]->cascade);
	}

	public function testTheBulkRunIsLoggedWithTheCountOfEachBucket(): void {
		$this->records('moved', 'same');
		$this->logger->expects($this->once())->method('info')
			->with(
				$this->stringContains('Reassigned records in bulk'),
				$this->callback(
					fn (array $context): bool => $context['newOwner'] === 'bob'
						&& $context['transferred'] === 1 && $context['unchanged'] === 1 && $context['failed'] === 1
				)
			);

		$this->reassigner()->reassignAll(identifiers: ['moved', 'same', ''], reassignment: new OwnershipReassignment(newOwner: 'bob', cascade: true));
	}

	public function testNoIdentifiersAnswerEmptyBuckets(): void {
		$result = $this->reassigner()->reassignAll(identifiers: [], reassignment: new OwnershipReassignment(newOwner: 'bob', cascade: true));

		$this->assertSame(['newOwner' => 'bob', 'transferred' => [], 'unchanged' => [], 'failed' => []], $result);
	}
}
