<?php

/**
 * Direct tests for FlowFiring's with*() copies and their readers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowFiring;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowFiring::class)]
final class FlowFiringWithersTest extends TestCase {

	/**
	 * A firing that takes two arcs.
	 *
	 * @return FlowFiring
	 */
	private static function firing(): FlowFiring {
		return new FlowFiring('s-1', 't-approve', ['p-in'], ['p-yes', 'p-audit']);
	}//end firing()

	/**
	 * Every with*() returns a copy carrying the new value and leaves the original as it was.
	 *
	 * @return void
	 */
	public function testEveryWitherCopies(): void {
		$base = self::firing();

		$path = $base->withStreamPath('s-1/2', 's-1');
		$this->assertNotSame($base, $path);
		$this->assertSame('s-1/2', $path->getStreamPath());
		$this->assertSame('s-1', $path->getStreamParent());
		$this->assertNull($base->getStreamParent());

		$consumed = $base->withConsumedStreamIds(['s-0', 's-9']);
		$this->assertSame(['s-0', 's-9'], $consumed->getConsumedStreamIds());
		$this->assertSame([], $base->getConsumedStreamIds());

		$claimed = $base->withClaimedPlaces(['p-in' => 2]);
		$this->assertSame(['p-in' => 2], $claimed->getClaimedPlaces());
		$this->assertSame([], $base->getClaimedPlaces());

		$state = $base->withStreamState('failed', 'boom');
		$this->assertSame('failed', $state->getStreamStatus());
		$this->assertSame('boom', $state->getStreamError());
		$this->assertNull($base->getStreamError());

		$logged = $base->withLogEntry(['node' => 't-approve'], true);
		$this->assertSame(['node' => 't-approve'], $logged->getLogEntry());
		$this->assertTrue($logged->isEnabledAfter());
		$this->assertSame([], $base->getLogEntry());
	}//end testEveryWitherCopies()

	/**
	 * Copies chain: a later with*() keeps what an earlier one set, and a root stream has no parent.
	 *
	 * @return void
	 */
	public function testWithersChain(): void {
		$firing = self::firing()
			->withStreamPath('s-1', null)
			->withConsumedStreamIds(['s-0'])
			->withStreamState('completed', null);

		$this->assertSame('s-1', $firing->getStreamPath());
		$this->assertNull($firing->getStreamParent());
		$this->assertSame(['s-0'], $firing->getConsumedStreamIds());
		$this->assertSame('completed', $firing->getStreamStatus());
		$this->assertNull($firing->getStreamError());
		$this->assertSame('t-approve', $firing->transition);
		$this->assertSame(['p-yes', 'p-audit'], $firing->taken);
	}//end testWithersChain()

	/**
	 * Items by place lists every taken place in order, empty where no items were placed, and nothing else.
	 *
	 * @return void
	 */
	public function testItemsByPlaceFollowsTheTakenPlaces(): void {
		$firing = self::firing()->withPlaceItems(['p-audit' => [['id' => 1]], 'p-other' => [['id' => 2]]]);

		$this->assertSame(['p-yes' => [], 'p-audit' => [['id' => 1]]], $firing->getItemsByPlace());
		$this->assertSame(['p-audit' => [['id' => 1]], 'p-other' => [['id' => 2]]], $firing->getPlaceItems());
	}//end testItemsByPlaceFollowsTheTakenPlaces()
}//end class
