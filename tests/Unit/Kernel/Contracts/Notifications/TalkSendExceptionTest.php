<?php

/**
 * Tests of TalkSendException: a failed Talk post carries its reason and is still caught under its former names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Notifications;

use OCA\OpenRegister\Kernel\Contracts\Notifications\TalkSendException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A failed Talk post keeps its reason and is still caught under its former names.
 */
#[CoversClass(TalkSendException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class TalkSendExceptionTest extends TestCase {

	/**
	 * The exception is a runtime exception that keeps the reason a person can act on.
	 *
	 * @return void
	 */
	public function testItCarriesItsReason(): void {
		$error = new TalkSendException(message: 'Talk (spreed) is not installed, so no Talk message can be sent.');

		$this->assertInstanceOf(expected: RuntimeException::class, actual: $error);
		$this->assertSame(expected: 'Talk (spreed) is not installed, so no Talk message can be sent.', actual: $error->getMessage());
	}//end testItCarriesItsReason()

	/**
	 * A catch written against either former name still catches the moved class.
	 *
	 * @return void
	 */
	public function testTheFormerNamesStillCatchIt(): void {
		$caught = [];
		$formerNames = [
			'OCA\\OpenRegister\\Notifications\\Service\\Notification\\TalkSendException',
			'OCA\\OpenRegister\\Service\\Notification\\TalkSendException',
		];
		foreach ($formerNames as $former) {
			try {
				throw new TalkSendException(message: 'not a participant');
			} catch (\Throwable $error) {
				$caught[] = $error instanceof $former;
			}
		}

		$this->assertSame(expected: [true, true], actual: $caught);
	}//end testTheFormerNamesStillCatchIt()
}//end class
