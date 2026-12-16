<?php

/**
 * HeldChange unit test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\Support\GatedWrite;
use OCA\OpenRegister\Listener\Support\HeldChange;
use PHPUnit\Framework\TestCase;

/**
 * A held change carries the write, the judging chain and the changed fields unchanged.
 */
class HeldChangeTest extends TestCase {
	/**
	 * The three parts read back as given.
	 *
	 * @return void
	 */
	public function testCarriesTheWriteTheChainAndTheChanges(): void {
		$written = new ObjectEntity();
		$stored  = new ObjectEntity();
		$write   = new GatedWrite(
			event: new ObjectUpdatingEvent(newObject: $written, oldObject: $stored),
			operation: 'update',
			written: $written,
			stored: $stored
		);

		$change = new HeldChange(write: $write, chainKey: 'budget', changes: ['amount' => 900]);

		$this->assertSame($write, $change->write);
		$this->assertSame('budget', $change->chainKey);
		$this->assertSame(['amount' => 900], $change->changes);
		$this->assertSame('update', $change->write->operation);
	}//end testCarriesTheWriteTheChainAndTheChanges()
}//end class
