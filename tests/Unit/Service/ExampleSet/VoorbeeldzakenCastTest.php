<?php

/**
 * The voorbeeldzaken example set this repository ships: the cast of the
 * Ministerie van Voorbeeldzaken gathers, is fictional, and shares an instance
 * with the other shipped sets; the example resident has a row in the mock
 * brp register.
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
class VoorbeeldzakenCastTest extends ExampleSetTestCase {

	/**
	 * The gathered voorbeeldzaken set.
	 *
	 * @return array<string, mixed>
	 */
	private function plan(): array {
		$this->apps['openregister'] = dirname(__DIR__, 4);

		return $this->catalogue->gather(set: 'voorbeeldzaken');
	}//end plan()

	/**
	 * The cast holds the ministry's staff, its five relations and their contacts without an account.
	 *
	 * @return void
	 */
	public function testTheCastGathers(): void {
		$plan   = $this->plan();
		$people = $plan['cast']['people'];
		$orgs   = $plan['cast']['organisations'];

		$this->assertSame(expected: 'Ministerie van Voorbeeldzaken (demo)', actual: $plan['title']);
		$this->assertSame(expected: ['brp' => ['mock' => true]], actual: $plan['requires']);
		$staff = array_keys(array_filter($people, static fn (array $p): bool => ($p['role'] ?? '') === 'employee'));
		$this->assertSame(expected: ['femke', 'daan', 'yasmin', 'wouter', 'lieke', 'hans', 'annemiek', 'sophie'], actual: $staff);
		$this->assertSame(expected: 'esther.vandam', actual: $people['esther']['uid']);
		$this->assertSame(expected: ['voorbode', 'voorbeeldkamer', 'groenewijken', 'energiekwesterbroek', 'zuiddrecht', 'koepel'], actual: array_keys($orgs));
		foreach ($orgs as $key => $organisation) {
			$this->assertSame(expected: $key, actual: $people[$organisation['contact']]['organisation'], message: $key);
		}
	}//end testTheCastGathers()

	/**
	 * Nothing is real: every address on .example, no KVK number, only test BSNs.
	 *
	 * @return void
	 */
	public function testEverythingIsFictional(): void {
		$plan = $this->plan();
		foreach ($plan['cast']['people'] as $key => $person) {
			$this->assertStringEndsWith(suffix: '.example', string: $person['email'], message: $key);
			if (isset($person['bsn']) === true) {
				$this->assertStringStartsWith(prefix: '99999', string: $person['bsn'], message: $key);
			}
		}

		foreach ($plan['cast']['organisations'] as $key => $organisation) {
			$this->assertStringEndsWith(suffix: '.example', string: $organisation['email'], message: $key);
			$this->assertArrayNotHasKey(key: 'kvk', array: $organisation, message: $key);
		}
	}//end testEverythingIsFictional()

	/**
	 * No account id, group id or BSN is one another shipped set also uses, so the sets can share an instance.
	 *
	 * @return void
	 */
	public function testNothingClashesWithTheOtherSets(): void {
		$file  = dirname(__DIR__, 4).'/lib/Settings/example-sets/voorbeeldzaken.json';
		$own   = json_decode((string) file_get_contents($file), true)['cast'];
		$ids   = array_filter(array_column($own['people'], 'uid'));
		$bsns  = array_filter(array_column($own['people'], 'bsn'));
		$gids  = array_column($own['groups'], 'gid');
		foreach (['frankendesk', 'kvk', 'zuiddrecht'] as $other) {
			$cast = json_decode((string) file_get_contents(dirname(__DIR__, 4).'/lib/Settings/example-sets/'.$other.'.json'), true)['cast'];
			$this->assertSame(expected: [], actual: array_values(array_intersect($ids, array_filter(array_column($cast['people'], 'uid')))), message: $other);
			$this->assertSame(expected: [], actual: array_values(array_intersect($bsns, array_filter(array_column($cast['people'], 'bsn')))), message: $other);
			$this->assertSame(expected: [], actual: array_values(array_intersect($gids, array_column($cast['groups'], 'gid'))), message: $other);
		}
	}//end testNothingClashesWithTheOtherSets()

	/**
	 * Esther van Dam, the portal's example resident, has a row in the mock brp register that fills from her cast entry.
	 *
	 * @return void
	 */
	public function testEstherHasAMockBrpRow(): void {
		$plan    = $this->plan();
		$objects = array_column($plan['fragments'][0]['objects'], null, 'key');
		$this->assertSame(expected: ['brp-esther'], actual: array_keys($objects));
		$row     = $objects['brp-esther'];
		$gaps    = [];
		$context = ['cast' => $plan['cast']['entries'], 'objects' => [], 'today' => $this->today()];
		$data    = (new ExampleSetValues())->fill(value: $row['data'], scope: new ExampleSetFillScope(context: $context, gaps: $gaps));

		$this->assertSame(expected: [], actual: $gaps);
		$this->assertSame(expected: ['brp', 'ingeschreven-persoon'], actual: [$row['register'], $row['schema']]);
		$this->assertSame(expected: '999993021', actual: (string) $data['burgerservicenummer']);
		$this->assertSame(expected: 'Populierenlaan', actual: $data['verblijfplaats']['straat']);
		$this->assertSame(expected: '2999BK', actual: $data['verblijfplaats']['postcode']);
	}//end testEstherHasAMockBrpRow()
}//end class
