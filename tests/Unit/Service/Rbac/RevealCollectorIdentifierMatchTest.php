<?php

/**
 * Direct tests for RevealCollector::recordIdentifierMatch(): every identifier lookup is recorded as its own
 * reveal row, naming who asked, through which app, for which identifier kind and property, the first matched
 * row and how many matched; a repeat is a second row, not a merged one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\IdentifierMatchCaller;
use OCA\OpenRegister\Service\Rbac\IdentifierMatchReveal;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCA\OpenRegister\Service\Rbac\RevealScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\RevealCollector::class)]
#[UsesClass(IdentifierMatchCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\IdentifierMatchReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RevealScope::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RevealCollectorIdentifierMatchTest extends TestCase {

	/**
	 * A match is one row with the first matched uuid as its object and the match count.
	 *
	 * @return void
	 */
	public function testAMatchIsOneRowNamingTheLookup(): void {
		$collector = new RevealCollector();
		$collector->recordIdentifierMatch(
			new IdentifierMatchReveal(new IdentifierMatchCaller('anna', 'pipelinq'), 'bsn', 'burgerservicenummer', ['u-1', 'u-2']),
			new RevealScope(schemaId: 4, registerId: 2)
		);

		$this->assertSame(
			[
				[
					'action'   => 'property.revealed',
					'user'     => 'anna',
					'object'   => 'u-1',
					'property' => 'burgerservicenummer',
					'schema'   => 4,
					'register' => 2,
					'match'    => ['identifier' => 'bsn', 'callingApp' => 'pipelinq', 'matched' => 2],
				],
			],
			$collector->take()
		);
	}

	/**
	 * A lookup that matched nothing is still recorded, with no object and a zero count.
	 *
	 * @return void
	 */
	public function testALookupWithoutAMatchIsStillRecorded(): void {
		$collector = new RevealCollector();
		$collector->recordIdentifierMatch(new IdentifierMatchReveal(new IdentifierMatchCaller('anna', 'pipelinq'), 'kvk', 'kvkNummer'));

		$rows = $collector->take();
		$this->assertCount(1, $rows);
		$this->assertSame('', $rows[0]['object']);
		$this->assertSame(0, $rows[0]['match']['matched']);
		$this->assertNull($rows[0]['schema']);
		$this->assertNull($rows[0]['register']);
	}

	/**
	 * The same lookup twice is two rows, in order, and taking empties the collector.
	 *
	 * @return void
	 */
	public function testARepeatIsASecondRow(): void {
		$collector = new RevealCollector();
		$match     = new IdentifierMatchReveal(new IdentifierMatchCaller('anna', 'pipelinq'), 'bsn', 'burgerservicenummer', ['u-1']);
		$collector->recordIdentifierMatch($match);
		$collector->recordIdentifierMatch(new IdentifierMatchReveal(new IdentifierMatchCaller('bram', 'dossiq'), 'bsn', 'burgerservicenummer', ['u-3']));
		$collector->recordIdentifierMatch($match);

		$this->assertSame(3, $collector->count());
		$this->assertSame(['anna', 'bram', 'anna'], array_column($collector->take(), 'user'));
		$this->assertSame(0, $collector->count());
	}
}//end class
