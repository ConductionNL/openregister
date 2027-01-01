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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Task\SequenceAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\SequenceProvenance::class)]
final class SequenceAnchorTest extends TestCase {

	/**
	 * The register is set; the object, requester and provenance are kept.
	 *
	 * @return void
	 */
	public function testTheRegisterIsSetAndTheRestKept(): void {
		$provenance = new SequenceProvenance(runUuid: 'run-1', nodeId: 'node-2');
		$anchor     = (new SequenceAnchor(objectUuid: 'obj-1', requesterId: 'jan', provenance: $provenance))->inRegister(registerId: 7);

		$this->assertSame(expected: 'obj-1', actual: $anchor->objectUuid);
		$this->assertSame(expected: 'jan', actual: $anchor->requesterId);
		$this->assertSame(expected: 7, actual: $anchor->registerId);
		$this->assertSame(expected: $provenance, actual: $anchor->provenance);
	}//end testTheRegisterIsSetAndTheRestKept()

	/**
	 * A null register clears one that was set, and the original anchor is left as it was.
	 *
	 * @return void
	 */
	public function testANullRegisterClearsItOnACopyOnly(): void {
		$original = new SequenceAnchor(objectUuid: 'obj-1', requesterId: null, registerId: 3);

		$cleared = $original->inRegister(registerId: null);

		$this->assertNull(actual: $cleared->registerId);
		$this->assertNull(actual: $cleared->requesterId);
		$this->assertSame(expected: 3, actual: $original->registerId);
		$this->assertNotSame(expected: $original, actual: $cleared);
	}//end testANullRegisterClearsItOnACopyOnly()
}//end class
