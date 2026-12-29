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
 * @uses \OCA\OpenRegister\Service\ExampleSet\CastOrganisationsRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCastOrganisations
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerSetup
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerWriters
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLock
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetParties
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentOrdering
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun
 * @uses   \OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries
 * @uses   \OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews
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

		$this->assertSame('Ministerie van Voorbeeldzaken (demo)', $plan['title']);
		$this->assertSame(['brp' => ['mock' => true]], $plan['requires']);
		$staff = array_keys(array_filter($people, static fn (array $p): bool => ($p['role'] ?? '') === 'employee'));
		$this->assertSame(['femke', 'daan', 'yasmin', 'wouter', 'lieke', 'hans', 'annemiek', 'sophie'], $staff);
		$this->assertSame('esther.vandam', $people['esther']['uid']);
		$this->assertSame(['voorbode', 'voorbeeldkamer', 'groenewijken', 'energiekwesterbroek', 'zuiddrecht', 'koepel'], array_keys($orgs));
		foreach ($orgs as $key => $organisation) {
			$this->assertSame($key, $people[$organisation['contact']]['organisation'], $key);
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
			$this->assertStringEndsWith('.example', $person['email'], $key);
			if (isset($person['bsn']) === true) {
				$this->assertStringStartsWith('99999', $person['bsn'], $key);
			}
		}

		foreach ($plan['cast']['organisations'] as $key => $organisation) {
			$this->assertStringEndsWith('.example', $organisation['email'], $key);
			$this->assertArrayNotHasKey('kvk', $organisation, $key);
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
			$this->assertSame([], array_values(array_intersect($ids, array_filter(array_column($cast['people'], 'uid')))), $other);
			$this->assertSame([], array_values(array_intersect($bsns, array_filter(array_column($cast['people'], 'bsn')))), $other);
			$this->assertSame([], array_values(array_intersect($gids, array_column($cast['groups'], 'gid'))), $other);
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
		$this->assertSame(['brp-esther'], array_keys($objects));
		$row     = $objects['brp-esther'];
		$gaps    = [];
		$context = ['cast' => $plan['cast']['entries'], 'objects' => [], 'today' => $this->today()];
		$data    = (new ExampleSetValues())->fill(value: $row['data'], scope: new ExampleSetFillScope(context: $context, gaps: $gaps));

		$this->assertSame([], $gaps);
		$this->assertSame(['brp', 'ingeschreven-persoon'], [$row['register'], $row['schema']]);
		$this->assertSame('999993021', (string) $data['burgerservicenummer']);
		$this->assertSame('Populierenlaan', $data['verblijfplaats']['straat']);
		$this->assertSame('2999BK', $data['verblijfplaats']['postcode']);
	}//end testEstherHasAMockBrpRow()
}//end class
