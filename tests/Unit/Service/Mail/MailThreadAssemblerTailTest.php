<?php

/**
 * MailThreadAssembler: an undated message sorts before the dated ones, in either input order.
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

/**
 * The undated side of MailThreadAssembler's date order.
 */
#[CoversClass(MailThreadAssembler::class)]
class MailThreadAssemblerTailTest extends TestCase {

	/**
	 * An undated root comes before its dated reply whether it is read first or last.
	 *
	 * @return void
	 */
	public function testAnUndatedMessageSortsFirstInEitherInputOrder(): void {
		$root  = ['messageId' => '<root@x>', 'subject' => 'root'];
		$reply = ['messageId' => '<reply@x>', 'inReplyTo' => '<root@x>', 'sentAt' => '2026-01-02T10:00:00Z'];

		foreach ([[$root, $reply], [$reply, $root]] as $messages) {
			$threads = (new MailThreadAssembler())->assemble($messages);

			$this->assertCount(1, $threads);
			$this->assertSame(['<root@x>', '<reply@x>'], array_column($threads[0], 'messageId'));
		}
	}//end testAnUndatedMessageSortsFirstInEitherInputOrder()
}//end class
