<?php

/**
 * ManualEntityRows: holds the relation-row and audit-row writers of a manual entity call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Files\Service\File\ManualEntityAuditRows;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue;
use OCA\OpenRegister\Files\Service\File\ManualEntityContext;
use OCA\OpenRegister\Files\Service\File\ManualEntityRecording;
use OCA\OpenRegister\Files\Service\File\ManualEntityRelationRows;
use OCA\OpenRegister\Files\Service\File\ManualEntityRows;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
#[CoversClass(ManualEntityRows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityAuditRows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityRecording::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityRelationRows::class)]
final class ManualEntityRowsTest extends TestCase {

	/**
	 * The holder returns exactly the two writers it was built with.
	 *
	 * @return void
	 */
	public function testHoldsTheRelationAndAuditWriters(): void {
		$relations = new ManualEntityRelationRows(entityRelationMapper: $this->createStub(EntityRelationMapperInterface::class), personCapacity: null);
		$audit     = new ManualEntityAuditRows(auditTrailMapper: $this->createStub(AuditTrailMapper::class));

		$rows = new ManualEntityRows(relations: $relations, audit: $audit);

		$this->assertSame($relations, $rows->relations);
		$this->assertSame($audit, $rows->audit);
	}//end testHoldsTheRelationAndAuditWriters()

	/**
	 * The factory builds both writers over the mappers of the call's parts.
	 *
	 * @return void
	 */
	public function testOfBuildsBothWritersFromTheCallParts(): void {
		$rows = ManualEntityRows::of(
			catalogue: new ManualEntityCatalogue(
				gdprEntityMapper: $this->createStub(GdprEntityMapperInterface::class),
				entityRelationMapper: $this->createStub(EntityRelationMapperInterface::class),
				chunkMapper: $this->createStub(ChunkSourceReaderInterface::class)
			),
			recording: new ManualEntityRecording(
				auditTrailMapper: $this->createStub(AuditTrailMapperInterface::class),
				rootFolder: $this->createStub(IRootFolder::class),
				db: $this->createStub(IDBConnection::class)
			),
			context: new ManualEntityContext(logger: $this->createStub(LoggerInterface::class))
		);

		$this->assertInstanceOf(ManualEntityRelationRows::class, $rows->relations);
		$this->assertInstanceOf(ManualEntityAuditRows::class, $rows->audit);
	}//end testOfBuildsBothWritersFromTheCallParts()
}//end class
