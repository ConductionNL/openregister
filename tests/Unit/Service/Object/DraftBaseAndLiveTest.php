<?php

/**
 * A draft's base and live data tell which fields changed since the base.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\DraftBaseAndLive;
use PHPUnit\Framework\TestCase;

final class DraftBaseAndLiveTest extends TestCase {

	public function testLiveHoldsOnlyTheSameValueStrictly(): void {
		$states = new DraftBaseAndLive(base: null, live: ['n' => 1, 'empty' => null]);

		$this->assertTrue($states->liveHolds(field: 'n', value: 1));
		$this->assertFalse($states->liveHolds(field: 'n', value: '1'));
		$this->assertTrue($states->liveHolds(field: 'empty', value: null));
		$this->assertFalse($states->liveHolds(field: 'missing', value: null));
	}

	public function testUnchangedSinceBaseComparesPresenceAndValue(): void {
		$states = new DraftBaseAndLive(base: ['a' => 1, 'b' => 2], live: ['a' => 1, 'b' => 3, 'c' => 4]);

		$this->assertTrue($states->unchangedSinceBase(field: 'a'));
		$this->assertFalse($states->unchangedSinceBase(field: 'b'));
		$this->assertFalse($states->unchangedSinceBase(field: 'c'));
		$this->assertTrue($states->unchangedSinceBase(field: 'absent'));
	}

	public function testAnUnknownBaseIsNeverUnchanged(): void {
		$states = new DraftBaseAndLive(base: null, live: ['a' => 1]);

		$this->assertFalse($states->unchangedSinceBase(field: 'a'));
	}
}
