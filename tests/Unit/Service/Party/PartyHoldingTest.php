<?php

/**
 * A party holding matches the links of one party, in one role or in every role.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Service\Party\PartyHolding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/party-model/spec.md
 */
#[CoversClass(PartyHolding::class)]
#[UsesClass(ContactLink::class)]
class PartyHoldingTest extends TestCase {

	private function link(string $partyUuid, string $role): ContactLink {
		$link = new ContactLink();
		$link->setPartyUuid($partyUuid);
		$link->setRole($role);

		return $link;
	}

	public function testAHoldingWithoutARoleMatchesEveryRoleOfThatParty(): void {
		$holding = new PartyHolding(partyUuid: 'party-1');

		$this->assertNull($holding->role);
		$this->assertTrue($holding->matches($this->link('party-1', 'owner')));
		$this->assertTrue($holding->matches($this->link('party-1', 'tenant')));
	}

	public function testAHoldingWithARoleMatchesOnlyThatRole(): void {
		$holding = new PartyHolding(partyUuid: 'party-1', role: 'owner');

		$this->assertTrue($holding->matches($this->link('party-1', 'owner')));
		$this->assertFalse($holding->matches($this->link('party-1', 'tenant')));
	}

	public function testAnotherPartyNeverMatchesWhateverTheRole(): void {
		$all  = new PartyHolding(partyUuid: 'party-1');
		$role = new PartyHolding(partyUuid: 'party-1', role: 'owner');

		$this->assertFalse($all->matches($this->link('party-2', 'owner')));
		$this->assertFalse($role->matches($this->link('party-2', 'owner')));
	}
}
