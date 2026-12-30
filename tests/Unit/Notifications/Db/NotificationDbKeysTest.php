<?php

/**
 * Tests of the two key carriers in lib/Notifications/Db: DispatchIdempotencyKey and HistorySubject.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Notifications\Db\DispatchIdempotencyKey;
use OCA\OpenRegister\Notifications\Db\HistorySubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notifications\Db\DispatchIdempotencyKey::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Db\HistorySubject::class)]
final class NotificationDbKeysTest extends TestCase {

	/**
	 * A dispatch idempotency key keeps the notification slug and the key, read-only.
	 *
	 * @return void
	 */
	public function testADispatchIdempotencyKeyKeepsSlugAndKey(): void {
		$key = new DispatchIdempotencyKey('case-assigned', 'k-123');

		$this->assertSame('case-assigned', $key->notificationSlug);
		$this->assertSame('k-123', $key->idempotencyKey);

		$this->expectException(Error::class);
		$key->idempotencyKey = 'k-124';
	}

	/**
	 * A history subject keeps its type and id, read-only.
	 *
	 * @return void
	 */
	public function testAHistorySubjectKeepsTypeAndId(): void {
		$subject = new HistorySubject('object', 'o-1');

		$this->assertSame(['object', 'o-1'], [$subject->type, $subject->id]);

		$this->expectException(Error::class);
		$subject->id = 'o-2';
	}
}//end class
