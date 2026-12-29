<?php

/**
 * Tests for the payload a harvest writes and the local object it overwrites.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use Error;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Sync\HarvestedWrite;
use OCA\OpenRegister\Service\Sync\ResolutionStep;
use PHPUnit\Framework\TestCase;

/**
 * A write carries its payload and its local object; a resolution step builds one from its own local object.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
class HarvestedWriteTest extends TestCase {

	/**
	 * A write keeps the payload and the local object it was given.
	 *
	 * @return void
	 */
	public function testAWriteKeepsItsPayloadAndLocalObject(): void {
		$local = new ObjectEntity();
		$write = new HarvestedWrite(payload: ['title' => 'Harvested'], local: $local);

		$this->assertSame(['title' => 'Harvested'], $write->payload);
		$this->assertSame($local, $write->local);
	}//end testAWriteKeepsItsPayloadAndLocalObject()

	/**
	 * A write without a local object creates a new one.
	 *
	 * @return void
	 */
	public function testAWriteWithoutALocalObjectCreatesANewOne(): void {
		$write = new HarvestedWrite(payload: ['title' => 'New'], local: null);

		$this->assertNull($write->local);
	}//end testAWriteWithoutALocalObjectCreatesANewOne()

	/**
	 * A resolution step writes the given payload over its own local object.
	 *
	 * @return void
	 */
	public function testAStepWritesThePayloadOverItsLocalObject(): void {
		$local = new ObjectEntity();
		$step  = new ResolutionStep(action: 'merge', fields: ['title' => 'harvested'], local: $local);

		$write = $step->writing(['title' => 'Merged']);

		$this->assertSame(['title' => 'Merged'], $write->payload);
		$this->assertSame($local, $write->local);
	}//end testAStepWritesThePayloadOverItsLocalObject()

	/**
	 * A resolution step with no linked object writes a new one.
	 *
	 * @return void
	 */
	public function testAStepWithoutALocalObjectWritesANewOne(): void {
		$step = new ResolutionStep(action: 'use-harvested', fields: [], local: null);

		$this->assertNull($step->writing(['title' => 'Fresh'])->local);
	}//end testAStepWithoutALocalObjectWritesANewOne()

	/**
	 * A write cannot be changed once it is built.
	 *
	 * @return void
	 */
	public function testAWriteCannotBeChangedOnceBuilt(): void {
		$write = new HarvestedWrite(payload: ['title' => 'Harvested'], local: null);

		$this->expectException(Error::class);
		$write->payload = [];
	}//end testAWriteCannotBeChangedOnceBuilt()
}//end class
