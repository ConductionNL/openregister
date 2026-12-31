<?php

/**
 * Unit tests for DeleteHandOver.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\DeleteHandOver;
use PHPUnit\Framework\TestCase;

/**
 * Only a scoped delete hands the row it found on to the delete handler.
 */
class DeleteHandOverTest extends TestCase {
	/**
	 * A scoped delete hands its row on and keeps the permanent flag.
	 *
	 * @return void
	 */
	public function testAScopedDeleteHandsItsRowOn(): void {
		$row = new ObjectEntity();

		$handOver = new DeleteHandOver(permanent: true, found: $row);

		$this->assertSame(expected: $row, actual: $handOver->handedRow(scoped: true));
		$this->assertTrue(condition: $handOver->permanent);
	}//end testAScopedDeleteHandsItsRowOn()

	/**
	 * An unscoped delete hands no row on, so the handler finds it in its own register.
	 *
	 * @return void
	 */
	public function testAnUnscopedDeleteHandsNoRowOn(): void {
		$handOver = new DeleteHandOver(permanent: false, found: new ObjectEntity());

		$this->assertNull(actual: $handOver->handedRow(scoped: false));
		$this->assertFalse(condition: $handOver->permanent);
	}//end testAnUnscopedDeleteHandsNoRowOn()
}//end class
