<?php

/**
 * Unit tests for MergeTrustRows.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Merge\MergeTrustRows;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeTrustRows
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 */
final class MergeTrustRowsTest extends TestCase {

	public function testEmptyEntityTypeReadsNothing(): void {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->expects($this->never())->method('findAll');
		$this->assertSame([], (new MergeTrustRows($service))->loadTrustRows(''));
	}//end testEmptyEntityTypeReadsNothing()

	public function testRowsAreTheObjectDataAndNonEntitiesAreDropped(): void {
		$entity = new ObjectEntity();
		$entity->setObject(['field' => 'name', 'trust' => 5]);
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->expects($this->once())->method('findAll')->willReturn([$entity, ['not' => 'an entity'], 'junk']);
		$rows = (new MergeTrustRows($service))->loadTrustRows('person');
		$this->assertCount(1, $rows);
		$this->assertSame('name', $rows[0]['field']);
		$this->assertSame(5, $rows[0]['trust']);
	}//end testRowsAreTheObjectDataAndNonEntitiesAreDropped()

	public function testFailingReadGivesNoRows(): void {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->method('findAll')->willThrowException(new RuntimeException('down'));
		$this->assertSame([], (new MergeTrustRows($service))->loadTrustRows('person'));
	}//end testFailingReadGivesNoRows()
}//end class
