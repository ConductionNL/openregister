<?php

/**
 * PollIdentityTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Error;
use OCA\OpenRegister\Service\PollIdentity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The Polls poll a link points to: id, title and type, fixed once made.
 */
#[CoversClass(PollIdentity::class)]
class PollIdentityTest extends TestCase {

	public function testAPollIdentityCarriesItsIdTitleAndType(): void {
		$poll = new PollIdentity(id: 42, title: 'Team lunch', type: 'datePoll');

		$this->assertSame(42, $poll->id);
		$this->assertSame('Team lunch', $poll->title);
		$this->assertSame('datePoll', $poll->type);
	}//end testAPollIdentityCarriesItsIdTitleAndType()

	public function testAnEmptyTitleAndTypeAreKeptAsGiven(): void {
		$poll = new PollIdentity(id: 0, title: '', type: '');

		$this->assertSame(0, $poll->id);
		$this->assertSame('', $poll->title);
		$this->assertSame('', $poll->type);
	}//end testAnEmptyTitleAndTypeAreKeptAsGiven()

	public function testAPollIdentityCannotBeChangedAfterItIsMade(): void {
		$poll = new PollIdentity(id: 7, title: 'Venue', type: 'textPoll');

		$this->expectException(Error::class);
		$poll->title = 'Other';
	}//end testAPollIdentityCannotBeChangedAfterItIsMade()

	public function testThePollIdentityIsFinal(): void {
		$this->assertTrue((new ReflectionClass(PollIdentity::class))->isFinal());
	}//end testThePollIdentityIsFinal()
}//end class
