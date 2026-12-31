<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Relation\AffectedSetQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The affected-set query: which relation types it follows and prunes, which
 * schemas count as parties, and that an empty type list is refused.
 */
#[CoversClass(\OCA\OpenRegister\Service\Relation\AffectedSetQuery::class)]
class AffectedSetQueryTest extends TestCase {

	public function testWithoutATypeListEveryTypeIsFollowed(): void {
		$query = new AffectedSetQuery();

		$this->assertTrue($query->follows('owns'));
		$this->assertTrue($query->follows('anything'));
	}

	public function testATypeListFollowsOnlyItsTypesExactly(): void {
		$query = new AffectedSetQuery(types: ['owns', 'cites']);

		$this->assertTrue($query->follows('owns'));
		$this->assertTrue($query->follows('cites'));
		$this->assertFalse($query->follows('Owns'));
		$this->assertFalse($query->follows('mentions'));
	}

	public function testAnEmptyTypeListIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('An empty relation-type list is refused');

		new AffectedSetQuery(types: []);
	}

	public function testOnlyTheListedTypesArePruned(): void {
		$query = new AffectedSetQuery(prune: ['cites']);

		$this->assertTrue($query->prunes('cites'));
		$this->assertFalse($query->prunes('owns'));
		$this->assertFalse((new AffectedSetQuery())->prunes('cites'));
	}

	public function testNoSchemaIsAPartyUntilTheyAreGiven(): void {
		$this->assertFalse((new AffectedSetQuery())->isParty('7'));
	}

	public function testPartySchemasAreComparedAsStringsAndTheOriginalIsLeftAlone(): void {
		$query = new AffectedSetQuery(types: ['owns']);

		$withParties = $query->withPartySchemas(['a' => 7, 'b' => 'person']);

		$this->assertNotSame($query, $withParties);
		$this->assertTrue($withParties->isParty('7'));
		$this->assertTrue($withParties->isParty('person'));
		$this->assertFalse($withParties->isParty('8'));
		$this->assertFalse($query->isParty('7'));
		$this->assertSame(['owns'], $withParties->types);
	}
}
