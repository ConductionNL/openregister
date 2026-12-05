<?php

/**
 * The zuidwaard example set this repository ships: the cast of the business
 * setup gathers, is fictional, and shares an instance with the other shipped sets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetValues
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope
 */
class ZuidwaardCastTest extends ExampleSetTestCase {

	/**
	 * The gathered zuidwaard set.
	 *
	 * @return array<string, mixed>
	 */
	private function plan(): array {
		$this->apps['openregister'] = dirname(__DIR__, 4);

		return $this->catalogue->gather(set: 'zuidwaard');
	}//end plan()

	/**
	 * The cast holds the company's ten staff, its customers and suppliers, each organisation with its contact;
	 * the staff and the portal client Wilma Brands have an account.
	 *
	 * @return void
	 */
	public function testTheCastGathers(): void {
		$plan   = $this->plan();
		$people = $plan['cast']['people'];
		$orgs   = $plan['cast']['organisations'];

		$this->assertSame(expected: 'Zuidwaard Installatietechniek (demo)', actual: $plan['title']);
		$this->assertSame(expected: [], actual: $plan['requires']);
		$this->assertSame(
			expected: ['marloes', 'joost', 'lotte', 'ilse', 'kees', 'bram', 'youssef', 'niek', 'femke', 'ellen', 'wilma', 'ahmed'],
			actual: array_keys(array_filter($people, static fn (array $p): bool => isset($p['uid']) === true))
		);
		$this->assertSame(expected: 'customer', actual: $people['wilma']['role']);
		$this->assertArrayNotHasKey(key: 'groups', array: $people['wilma'], message: 'the portal client is in no staff group');
		// Ahmed Benali signs in to Mijn Zuidwaard to accept his quote (board zuidwaard/PtQuoteAccept).
		$this->assertSame(expected: 'customer', actual: $people['ahmed']['role']);
		$this->assertArrayNotHasKey(key: 'groups', array: $people['ahmed'], message: 'the portal client is in no staff group');
		$this->assertSame(
			expected: ['zuidwaard', 'dewaard', 'parkzicht', 'garagevanrijn', 'warmtebron', 'zonnehandel'],
			actual: array_keys($orgs)
		);
		foreach ($orgs as $key => $organisation) {
			$this->assertArrayHasKey(key: $organisation['contact'], array: $people, message: $key);
		}

		$contacts = [
			'saskia' => 'dewaard',
			'rob'    => 'parkzicht',
			'dennis' => 'garagevanrijn',
			'eva'    => 'warmtebron',
			'frank'  => 'zonnehandel',
		];
		foreach ($contacts as $person => $organisation) {
			$this->assertSame(expected: $organisation, actual: $people[$person]['organisation'], message: $person);
		}
	}//end testTheCastGathers()

	/**
	 * Every staff member (an account that is no customer) is in the staff group and in at least one team group the cast declares.
	 *
	 * @return void
	 */
	public function testEveryStaffMemberHasATeam(): void {
		$plan   = $this->plan();
		$groups = array_keys($plan['cast']['groups']);
		foreach ($plan['cast']['people'] as $key => $person) {
			if (isset($person['uid']) === false || $person['role'] === 'customer') {
				continue;
			}

			$this->assertContains(needle: 'medewerkers', haystack: $person['groups'], message: $key);
			$this->assertGreaterThan(expected: 1, actual: count($person['groups']), message: $key);
			$this->assertSame(expected: [], actual: array_values(array_diff($person['groups'], $groups)), message: $key);
		}
	}//end testEveryStaffMemberHasATeam()

	/**
	 * Nothing is real: no BSN, no KVK number, every address on .example.
	 *
	 * @return void
	 */
	public function testEverythingIsFictional(): void {
		$plan = $this->plan();
		foreach ($plan['cast']['people'] as $key => $person) {
			$this->assertStringEndsWith(suffix: '.example', string: $person['email'], message: $key);
			$this->assertArrayNotHasKey(key: 'bsn', array: $person, message: $key);
		}

		foreach ($plan['cast']['organisations'] as $key => $organisation) {
			$this->assertStringEndsWith(suffix: '.example', string: $organisation['email'], message: $key);
			$this->assertArrayNotHasKey(key: 'kvk', array: $organisation, message: $key);
		}
	}//end testEverythingIsFictional()

	/**
	 * No account id or group id is one another shipped set also uses, so the sets can share an instance.
	 *
	 * @return void
	 */
	public function testNoAccountOrGroupClashesWithTheOtherSets(): void {
		$plan = $this->plan();
		$ids  = array_filter(array_column($plan['cast']['people'], 'uid'));
		$gids = array_column($plan['cast']['groups'], 'gid');
		foreach (['frankendesk', 'kvk', 'zuiddrecht'] as $other) {
			$cast = json_decode((string) file_get_contents(dirname(__DIR__, 4).'/lib/Settings/example-sets/'.$other.'.json'), true);
			$theirs = array_filter(array_column($cast['cast']['people'], 'uid'));
			$this->assertSame(expected: [], actual: array_values(array_intersect($ids, $theirs)), message: $other);
			$this->assertSame(expected: [], actual: array_values(array_intersect($gids, array_column($cast['cast']['groups'], 'gid'))), message: $other);
		}
	}//end testNoAccountOrGroupClashesWithTheOtherSets()

	/**
	 * A relation's start day is an offset that resolves against the install day.
	 *
	 * @return void
	 */
	public function testTheRelationStartResolves(): void {
		$plan    = $this->plan();
		$gaps    = [];
		$context = ['cast' => $plan['cast']['entries'], 'objects' => [], 'today' => $this->today()];
		$value   = (new ExampleSetValues())->fill(
			value: ['since' => '{{cast:dewaard.relationSince}}'],
			scope: new ExampleSetFillScope(context: $context, gaps: $gaps)
		);

		$this->assertSame(expected: [], actual: $gaps);
		$this->assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}$/', string: $value['since']);
	}//end testTheRelationStartResolves()
}//end class
