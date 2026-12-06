<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\FileReadCheck;
use PHPUnit\Framework\TestCase;

/**
 * One read check per caller: the memo key keeps callers apart, and only a non-empty user id is a named caller.
 */
class FileReadCheckTest extends TestCase {
	/**
	 * The memo key is the user and the file id.
	 *
	 * @return void
	 */
	public function testTheMemoKeyIsUserAndFile(): void {
		$this->assertSame(expected: 'sanne:42', actual: (new FileReadCheck(userId: 'sanne'))->memoKey(fileId: 42));
		$sanne = (new FileReadCheck(userId: 'sanne'))->memoKey(fileId: 42);
		$lars  = (new FileReadCheck(userId: 'lars'))->memoKey(fileId: 42);
		$this->assertNotSame(expected: $sanne, actual: $lars);
	}//end testTheMemoKeyIsUserAndFile()

	/**
	 * Without a user the key starts empty, the same as an empty user id.
	 *
	 * @return void
	 */
	public function testAnAnonymousKeyHasAnEmptyUser(): void {
		$this->assertSame(expected: ':7', actual: (new FileReadCheck(userId: null))->memoKey(fileId: 7));
	}//end testAnAnonymousKeyHasAnEmptyUser()

	/**
	 * Only a non-empty user id is a named caller.
	 *
	 * @return void
	 */
	public function testOnlyANonEmptyUserIsNamed(): void {
		$this->assertTrue(condition: (new FileReadCheck(userId: 'sanne'))->callerIsNamed());
		$this->assertFalse(condition: (new FileReadCheck(userId: ''))->callerIsNamed());
		$this->assertFalse(condition: (new FileReadCheck(userId: null))->callerIsNamed());
	}//end testOnlyANonEmptyUserIsNamed()

	/**
	 * A fresh check holds no memo, no groups and no administrator verdict yet.
	 *
	 * @return void
	 */
	public function testAFreshCheckHoldsNothing(): void {
		$check = new FileReadCheck(userId: 'sanne');

		$this->assertSame(expected: [], actual: $check->verdicts);
		$this->assertSame(expected: [], actual: $check->unknown);
		$this->assertSame(expected: [], actual: $check->restrictions);
		$this->assertNull(actual: $check->groups);
		$this->assertNull(actual: $check->administrator);
	}//end testAFreshCheckHoldsNothing()
}//end class
