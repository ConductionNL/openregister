<?php

/**
 * ResolvedDelete carries the row a delete found and makes a draft's delete permanent.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Refactoring: value object split out of ObjectService::deleteStoredRow() for unit interfacing, no behaviour change.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ResolvedDelete;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ResolvedDelete.
 */
#[CoversClass(ResolvedDelete::class)]
#[UsesClass(ObjectEntity::class)]
final class ResolvedDeleteTest extends TestCase {

	/**
	 * A published row keeps the permanence the caller asked for.
	 *
	 * @return void
	 */
	public function testAPublishedRowKeepsTheRequestedPermanence(): void {
		$row = new ObjectEntity();
		$row->setStatus('published');

		$soft = new ResolvedDelete(row: $row, permanent: false);
		$hard = new ResolvedDelete(row: $row, permanent: true);

		$this->assertSame(expected: $row, actual: $soft->row);
		$this->assertFalse(condition: $soft->permanent);
		$this->assertTrue(condition: $hard->permanent);

	}//end testAPublishedRowKeepsTheRequestedPermanence()

	/**
	 * A draft is removed for good even when the caller asked for a soft delete.
	 *
	 * @return void
	 */
	public function testADraftIsAlwaysRemovedForGood(): void {
		$row = new ObjectEntity();
		$row->setStatus(ObjectEntity::STATUS_DRAFT);

		$resolved = new ResolvedDelete(row: $row, permanent: false);

		$this->assertTrue(condition: $resolved->permanent);

	}//end testADraftIsAlwaysRemovedForGood()

	/**
	 * Without a row the delete keeps the permanence the caller asked for.
	 *
	 * @return void
	 */
	public function testNoRowKeepsTheRequestedPermanence(): void {
		$this->assertNull(actual: (new ResolvedDelete(row: null, permanent: false))->row);
		$this->assertFalse(condition: (new ResolvedDelete(row: null, permanent: false))->permanent);
		$this->assertTrue(condition: (new ResolvedDelete(row: null, permanent: true))->permanent);

	}//end testNoRowKeepsTheRequestedPermanence()
}//end class
