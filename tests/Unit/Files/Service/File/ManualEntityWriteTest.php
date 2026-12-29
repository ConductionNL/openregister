<?php

/**
 * Unit tests for ManualEntityWrite.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\FileChunkMatches;
use OCA\OpenRegister\Files\Service\File\ManualEntityAuditLog;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogueEntry;
use OCA\OpenRegister\Files\Service\File\ManualEntityRelationRows;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityWrite;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use OCP\IDBConnection;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ManualEntityWriteTest extends TestCase {
	private function request(): ManualEntityRequest {
		return new ManualEntityRequest(fileId: 7, value: 'Jan', type: 'PERSON', actor: $this->createMock(IUser::class));
	}

	private function write(IDBConnection $db, AuditRowInsertInterface $audit, ?LoggerInterface $logger=null): ManualEntityWrite {
		$entity = new GdprEntity();
		$entity->setId(5);
		$entities = $this->createMock(GdprEntityMapperInterface::class);
		$entities->method('findOneInOrganisation')->willReturn($entity);
		$relations = $this->createMock(EntityRelationMapperInterface::class);
		$relations->method('insertBatch')->willReturn([]);

		return new ManualEntityWrite(
			db: $db,
			logger: $logger ?? $this->createMock(LoggerInterface::class),
			entries: new ManualEntityCatalogueEntry(gdprEntityMapper: $entities),
			relations: new ManualEntityRelationRows(entityRelationMapper: $relations),
			auditLog: new ManualEntityAuditLog(auditTrailMapper: $audit)
		);
	}

	public function testASuccessfulWriteCommitsAndReturnsTheCounts(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->once())->method('commit');
		$db->expects($this->never())->method('rollBack');

		$result = $this->write(db: $db, audit: $this->createMock(AuditRowInsertInterface::class))
			->write(request: $this->request(), found: new FileChunkMatches(matches: [], organisation: null));

		$this->assertFalse($result->entityWasNew);
		$this->assertSame(5, $result->entity->getId());
		$this->assertSame(0, $result->matchCount);
	}

	public function testAFailingAuditRollsBackAndBecomesAnInternalError(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('rollBack');
		$db->expects($this->never())->method('commit');
		$audit = $this->createMock(AuditRowInsertInterface::class);
		$audit->method('insert')->willThrowException(new RuntimeException('disk full'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		try {
			$this->write(db: $db, audit: $audit, logger: $logger)
				->write(request: $this->request(), found: new FileChunkMatches(matches: [], organisation: null));
			$this->fail('Expected a ManualEntityException');
		} catch (ManualEntityException $e) {
			$this->assertSame(ManualEntityException::REASON_INTERNAL_ERROR, $e->getReason());
			$this->assertStringContainsString('disk full', $e->getMessage());
		}
	}
}
