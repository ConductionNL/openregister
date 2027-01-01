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
use OCA\OpenRegister\Files\Service\File\ManualEntityRelationRows;
use OCA\OpenRegister\Files\Service\File\ManualEntityRows;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
#[CoversClass(ManualEntityRows::class)]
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
}//end class
