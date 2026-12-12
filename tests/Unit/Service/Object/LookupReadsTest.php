<?php

/**
 * LookupReads: the Kernel port marks a read as a lookup and keeps a non-person cause.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\Object\LookupReads;
use OCA\OpenRegister\Service\WriteCause;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Object\LookupReads
 * @uses   \OCA\OpenRegister\Service\CauseFrame
 * @uses   \OCA\OpenRegister\Service\WriteCause
 */
class LookupReadsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		WriteCause::reset();
	}//end setUp()

	protected function tearDown(): void {
		WriteCause::reset();
		parent::tearDown();
	}//end tearDown()

	public function testAPersonsReadRunsAsALookupAndReturnsItsResult(): void {
		$seen   = null;
		$result = (new LookupReads())->asLookup(
			function () use (&$seen): string {
				$seen = WriteCause::current()['cause'];
				return 'object';
			}
		);

		$this->assertSame('object', $result);
		$this->assertSame(WriteCause::LOOKUP, $seen);
		$this->assertSame(WriteCause::PERSON, WriteCause::current()['cause'], 'the frame closes after the read');
	}//end testAPersonsReadRunsAsALookupAndReturnsItsResult()

	public function testAScheduledReadKeepsItsCause(): void {
		$seen = null;
		WriteCause::runAs(
			frame: new CauseFrame(cause: WriteCause::SCHEDULED, run: 'sweep-1'),
			operation: static function () use (&$seen): void {
				(new LookupReads())->asLookup(
					function () use (&$seen): void {
						$seen = WriteCause::current()['cause'];
					}
				);
			}
		);

		$this->assertSame(WriteCause::SCHEDULED, $seen);
	}//end testAScheduledReadKeepsItsCause()
}//end class
