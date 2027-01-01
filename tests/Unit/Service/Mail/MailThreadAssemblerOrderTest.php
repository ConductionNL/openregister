<?php

/**
 * MailThreadAssembler: messages without an id, and replies sent at the same moment.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Mail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Mail;

use OCA\OpenRegister\Service\Mail\MailThreadAssembler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Mail\MailThreadAssembler::class)]
class MailThreadAssemblerOrderTest extends TestCase {

	/**
	 * Messages without a Message-ID are kept apart, each its own thread.
	 *
	 * @return void
	 */
	public function testMessagesWithoutIdAreEachTheirOwnThread(): void {
		$threads = (new MailThreadAssembler())->assemble(
			[
				['subject' => 'one', 'sentAt' => '2026-01-01'],
				['subject' => 'two', 'sentAt' => '2026-01-01'],
			]
		);

		$this->assertCount(2, $threads);
		$this->assertSame(['one', 'two'], [$threads[0][0]['subject'], $threads[1][0]['subject']]);
	}//end testMessagesWithoutIdAreEachTheirOwnThread()

	/**
	 * Replies sent at the same moment are ordered by Message-ID; an undated gap comes first.
	 *
	 * @return void
	 */
	public function testSameMomentRepliesAreOrderedByIdAndAGapComesFirst(): void {
		$threads = (new MailThreadAssembler())->assemble(
			[
				['messageId' => '<b@x>', 'inReplyTo' => '<root@x>', 'sentAt' => '2026-01-02T10:00:00Z'],
				['messageId' => '<root@x>', 'inReplyTo' => '<lost@x>', 'sentAt' => '2026-01-01T10:00:00Z'],
				['messageId' => '<a@x>', 'inReplyTo' => '<root@x>', 'sentAt' => '2026-01-02T10:00:00Z'],
			]
		);

		$this->assertCount(1, $threads);
		$this->assertSame(['<lost@x>', '<root@x>', '<a@x>', '<b@x>'], array_column($threads[0], 'messageId'));
		$this->assertTrue($threads[0][0]['gap']);
	}//end testSameMomentRepliesAreOrderedByIdAndAGapComesFirst()

	/**
	 * In a long thread the gap still sorts before every dated message.
	 *
	 * @return void
	 */
	public function testInALongThreadTheGapSortsFirst(): void {
		$messages = [['messageId' => '<m0@x>', 'inReplyTo' => '<lost@x>', 'sentAt' => '2026-01-01']];
		foreach ([7, 3, 5, 1, 8, 2, 6, 4] as $day) {
			$messages[] = ['messageId' => '<m'.$day.'@x>', 'inReplyTo' => '<m0@x>', 'sentAt' => '2026-01-1'.$day];
		}

		$threads = (new MailThreadAssembler())->assemble($messages);

		$this->assertCount(1, $threads);
		$this->assertSame(
			['<lost@x>', '<m0@x>', '<m1@x>', '<m2@x>', '<m3@x>', '<m4@x>', '<m5@x>', '<m6@x>', '<m7@x>', '<m8@x>'],
			array_column($threads[0], 'messageId')
		);
	}//end testInALongThreadTheGapSortsFirst()
}//end class
