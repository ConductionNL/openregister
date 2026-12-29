<?php

/**
 * SequenceAnchor::inRegister(): the same anchor, started in another register.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\SequenceAnchor;
use OCA\OpenRegister\Service\Task\SequenceProvenance;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Task\SequenceAnchor
 * @uses   \OCA\OpenRegister\Service\Task\SequenceProvenance
 */
final class SequenceAnchorTest extends TestCase {

	/**
	 * The register is set; the object, requester and provenance are kept.
	 *
	 * @return void
	 */
	public function testTheRegisterIsSetAndTheRestKept(): void {
		$provenance = new SequenceProvenance(runUuid: 'run-1', nodeId: 'node-2');
		$anchor     = (new SequenceAnchor(objectUuid: 'obj-1', requesterId: 'jan', provenance: $provenance))->inRegister(registerId: 7);

		$this->assertSame('obj-1', $anchor->objectUuid);
		$this->assertSame('jan', $anchor->requesterId);
		$this->assertSame(7, $anchor->registerId);
		$this->assertSame($provenance, $anchor->provenance);
	}//end testTheRegisterIsSetAndTheRestKept()

	/**
	 * A null register clears one that was set, and the original anchor is left as it was.
	 *
	 * @return void
	 */
	public function testANullRegisterClearsItOnACopyOnly(): void {
		$original = new SequenceAnchor(objectUuid: 'obj-1', requesterId: null, registerId: 3);

		$cleared = $original->inRegister(registerId: null);

		$this->assertNull($cleared->registerId);
		$this->assertNull($cleared->requesterId);
		$this->assertSame(3, $original->registerId);
		$this->assertNotSame($original, $cleared);
	}//end testANullRegisterClearsItOnACopyOnly()
}//end class
