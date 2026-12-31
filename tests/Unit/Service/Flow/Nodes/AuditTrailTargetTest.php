<?php

/**
 * AuditTrailTarget: the trail read's filters.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailTarget::class)]
final class AuditTrailTargetTest extends TestCase {

	/**
	 * Without an entry the whole trail is read.
	 *
	 * @return void
	 */
	public function testNoEntryReadsTheWholeTrail(): void {
		$target = new AuditTrailTarget(object: 'obj-1');

		$this->assertNull($target->entry);
		$this->assertSame([], $target->filters());
	}//end testNoEntryReadsTheWholeTrail()

	/**
	 * An entry narrows the read to that entry's uuid.
	 *
	 * @return void
	 */
	public function testAnEntryNarrowsTheReadByUuid(): void {
		$this->assertSame(['uuid' => 'log-9'], (new AuditTrailTarget(object: 'obj-1', entry: 'log-9'))->filters());
	}//end testAnEntryNarrowsTheReadByUuid()
}//end class
