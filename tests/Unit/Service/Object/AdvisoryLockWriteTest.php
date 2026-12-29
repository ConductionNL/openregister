<?php

/**
 * AdvisoryLockWrite carries the key, the value read before and the value to store.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\AdvisoryLockWrite;
use PHPUnit\Framework\TestCase;

/**
 * The three values of one lock row write.
 */
class AdvisoryLockWriteTest extends TestCase {

	/**
	 * A write keeps the key, the value read before and the value to store as given.
	 *
	 * @return void
	 */
	public function testAWriteKeepsWhatItWasGiven(): void {
		$write = new AdvisoryLockWrite(key: 'lock_x', previous: '{"user":"a"}', next: '{"user":"b"}');

		$this->assertSame('lock_x', $write->key);
		$this->assertSame('{"user":"a"}', $write->previous);
		$this->assertSame('{"user":"b"}', $write->next);
	}//end testAWriteKeepsWhatItWasGiven()

	/**
	 * A write for a lock that had no row has no previous value.
	 *
	 * @return void
	 */
	public function testAFirstWriteHasNoPreviousValue(): void {
		$write = new AdvisoryLockWrite(key: 'lock_x', previous: null, next: '{}');

		$this->assertNull($write->previous);
	}//end testAFirstWriteHasNoPreviousValue()
}//end class
