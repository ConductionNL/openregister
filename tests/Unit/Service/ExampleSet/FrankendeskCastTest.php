<?php

/**
 * The frankendesk example set this repository ships: its cast gathers, is
 * fictional, and shares an instance with the other shipped sets.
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
class FrankendeskCastTest extends ExampleSetTestCase {

	/**
	 * The gathered frankendesk set.
	 *
	 * @return array<string, mixed>
	 */
	private function plan(): array {
		$this->apps['openregister'] = dirname(__DIR__, 4);

		return $this->catalogue->gather(set: 'frankendesk');
	}//end plan()

	/**
	 * The cast holds the office's staff, Stadt Freiburg and its four contacts without an account.
	 *
	 * @return void
	 */
	public function testTheCastGathers(): void {
		$plan   = $this->plan();
		$people = $plan['cast']['people'];
		$org    = $plan['cast']['organisations']['stadtfreiburg'];

		$this->assertSame(expected: 'La Frankendesk (demo)', actual: $plan['title']);
		$this->assertSame(expected: 'ORG-2026-0087', actual: $org['identifier']);
		$this->assertSame(expected: ['brp' => ['mock' => true]], actual: $plan['requires']);
		$this->assertSame(expected: ['ines', 'jonas', 'sofia', 'piotr', 'nadia', 'anneli', 'lukas', 'matteo', 'noor'], actual: array_keys(array_filter($people, static fn (array $p): bool => isset($p['uid']) === true)));
		$contacts = array_keys(array_filter($people, static fn (array $p): bool => ($p['organisation'] ?? '') === 'stadtfreiburg'));
		$this->assertSame(expected: ['mathilde', 'klaus', 'anja', 'rolf'], actual: $contacts);
		$this->assertSame(expected: 'mathilde', actual: $org['contact']);
		$this->assertSame(expected: 'ines', actual: $org['owner']);
	}//end testTheCastGathers()

	/**
	 * Nothing is real: no KVK number, every address on .example, and the one BSN is the example resident's test number.
	 *
	 * @return void
	 */
	public function testEverythingIsFictional(): void {
		$plan = $this->plan();
		foreach ($plan['cast']['people'] as $key => $person) {
			if (isset($person['email']) === true) {
				$this->assertStringEndsWith(suffix: '.example', string: $person['email'], message: $key);
			}

			if ($key === 'noor') {
				$this->assertStringStartsWith(prefix: '9999', string: $person['bsn']);
				continue;
			}

			$this->assertArrayNotHasKey(key: 'bsn', array: $person, message: $key);
		}

		foreach ($plan['cast']['organisations'] as $key => $organisation) {
			$this->assertStringEndsWith(suffix: '.example', string: $organisation['email'], message: $key);
			$this->assertArrayNotHasKey(key: 'kvk', array: $organisation, message: $key);
		}
	}//end testEverythingIsFictional()

	/**
	 * Mijn Lindenmark's example resident acts for her daughter, and the ministry behind the portal is an organisation.
	 *
	 * @return void
	 */
	public function testThePortalResidentAndHerMinistry(): void {
		$plan   = $this->plan();
		$people = $plan['cast']['people'];
		$slugs  = array_column($plan['organisations'], 'slug');

		$this->assertSame(expected: 'noor.lindqvist', actual: $people['noor']['uid']);
		$this->assertSame(expected: ['ava'], actual: $people['noor']['represents']);
		$this->assertArrayNotHasKey(key: 'uid', array: $people['ava']);
		$this->assertContains(needle: 'ministerie-van-burgerzaken-en-binnenland', haystack: $slugs);
	}//end testThePortalResidentAndHerMinistry()

	/**
	 * No account id is one the kvk or zuiddrecht cast also uses, so the sets can share an instance.
	 *
	 * @return void
	 */
	public function testNoAccountIdClashesWithTheOtherSets(): void {
		$ids = array_filter(array_column($this->plan()['cast']['people'], 'uid'));
		foreach (['kvk', 'zuiddrecht'] as $other) {
			$cast = json_decode((string) file_get_contents(dirname(__DIR__, 4).'/lib/Settings/example-sets/'.$other.'.json'), true);
			$this->assertSame(expected: [], actual: array_values(array_intersect($ids, array_filter(array_column($cast['cast']['people'], 'uid')))), message: $other);
		}
	}//end testNoAccountIdClashesWithTheOtherSets()

	/**
	 * The relation's start day is an offset that resolves against the install day.
	 *
	 * @return void
	 */
	public function testTheRelationStartResolves(): void {
		$plan    = $this->plan();
		$gaps    = [];
		$context = ['cast' => $plan['cast']['entries'], 'objects' => [], 'today' => $this->today()];
		$value   = (new ExampleSetValues())->fill(
			value: ['since' => '{{cast:stadtfreiburg.relationSince}}'],
			scope: new ExampleSetFillScope(context: $context, gaps: $gaps)
		);

		$this->assertSame(expected: [], actual: $gaps);
		$this->assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}$/', string: $value['since']);
	}//end testTheRelationStartResolves()

	/**
	 * Noor Lindqvist and her daughter Ava have rows in the mock brp register, so Mijn gegevens (board PtMyData) reads her name, birth date, address and daughter.
	 *
	 * @return void
	 */
	public function testNoorAndAvaHaveMockBrpRows(): void {
		$plan    = $this->plan();
		$objects = array_column($plan['fragments'][0]['objects'], null, 'key');
		$this->assertSame(expected: ['brp-noor', 'brp-ava'], actual: array_keys($objects));
		$gaps    = [];
		$context = ['cast' => $plan['cast']['entries'], 'objects' => [], 'today' => $this->today()];
		$noor    = (new ExampleSetValues())->fill(value: $objects['brp-noor']['data'], scope: new ExampleSetFillScope(context: $context, gaps: $gaps));
		$ava     = (new ExampleSetValues())->fill(value: $objects['brp-ava']['data'], scope: new ExampleSetFillScope(context: $context, gaps: $gaps));

		$this->assertSame(expected: [], actual: $gaps);
		$this->assertSame(expected: '999903731', actual: (string) $noor['burgerservicenummer']);
		$this->assertSame(expected: '1988-05-03', actual: $noor['geboortedatum']);
		$this->assertSame(expected: ['Kastanjehof', '4', '1017KH', 'Lindenstad'], actual: array_map('strval', [$noor['verblijfplaats']['straat'], $noor['verblijfplaats']['huisnummer'], $noor['verblijfplaats']['postcode'], $noor['verblijfplaats']['woonplaats']]));
		$this->assertSame(expected: [['burgerservicenummer' => '999903743', 'naam' => 'Ava Lindqvist']], actual: $noor['kinderen']);
		$this->assertSame(expected: '999903743', actual: (string) $ava['burgerservicenummer']);
		$this->assertSame(expected: (string) $noor['burgerservicenummer'], actual: (string) $ava['ouders'][0]['burgerservicenummer']);
		foreach ([$noor, $ava] as $person) {
			$this->assertTrue(self::elevenProof(bsn: (string) $person['burgerservicenummer']), 'a test BSN that passes the eleven test');
		}
	}//end testNoorAndAvaHaveMockBrpRows()

	/**
	 * Whether a nine-digit number passes the BSN eleven test.
	 *
	 * @param string $bsn The number.
	 *
	 * @return bool
	 */
	private static function elevenProof(string $bsn): bool {
		if (preg_match('/^\d{9}$/', $bsn) !== 1) {
			return false;
		}

		$sum = 0;
		for ($i = 0; $i < 8; $i++) {
			$sum += ((int) $bsn[$i] * (9 - $i));
		}

		return (($sum - (int) $bsn[8]) % 11) === 0;
	}//end elevenProof()
}//end class
