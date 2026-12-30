<?php

/**
 * Tests for SeenMoments: when a reader last saw an object and each of its sub-resources.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Interaction;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Service\Interaction\SeenMoments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SeenMoments::class)]
final class SeenMomentsTest extends TestCase {

	/**
	 * A stored sub-resource moment comes before the object's own.
	 *
	 * @return void
	 */
	public function testAStoredSubResourceMomentComesFirst(): void {
		$seen = new SeenMoments(object: new DateTime('2026-01-01T00:00:00+00:00'), sub: ['messages' => '2026-03-01T10:00:00+00:00']);

		$this->assertSame('2026-03-01T10:00:00+00:00', $seen->of('messages')?->format(DATE_ATOM));
	}//end testAStoredSubResourceMomentComesFirst()

	/**
	 * Without a stored moment, or with a blank or non-string one, the object's own moment applies.
	 *
	 * @return void
	 */
	public function testWithoutAStoredMomentTheObjectsOwnApplies(): void {
		$object = new DateTime('2026-01-01T00:00:00+00:00');
		$seen   = new SeenMoments(object: $object, sub: ['notes' => '', 'files' => 42]);

		$this->assertSame($object, $seen->of('messages'));
		$this->assertSame($object, $seen->of('notes'));
		$this->assertSame($object, $seen->of('files'));
		$this->assertNull((new SeenMoments(object: null))->of('messages'));
	}//end testWithoutAStoredMomentTheObjectsOwnApplies()

	/**
	 * A stamp that does not parse counts as never seen, not as the object's moment.
	 *
	 * @return void
	 */
	public function testAnUnreadableStampIsNeverSeen(): void {
		$seen = new SeenMoments(object: new DateTime('2026-01-01T00:00:00+00:00'), sub: ['messages' => 'not a moment']);

		$this->assertNull($seen->of('messages'));
	}//end testAnUnreadableStampIsNeverSeen()
}//end class
