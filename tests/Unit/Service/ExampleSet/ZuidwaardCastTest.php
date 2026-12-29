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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment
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
 * @uses   \OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries
 * @uses   \OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews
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

		$this->assertSame('Zuidwaard Installatietechniek (demo)', $plan['title']);
		$this->assertSame([], $plan['requires']);
		$this->assertSame(
			['marloes', 'joost', 'lotte', 'ilse', 'kees', 'bram', 'youssef', 'niek', 'femke', 'ellen', 'wilma', 'ahmed'],
			array_keys(array_filter($people, static fn (array $p): bool => isset($p['uid']) === true))
		);
		$this->assertSame('customer', $people['wilma']['role']);
		$this->assertArrayNotHasKey('groups', $people['wilma'], 'the portal client is in no staff group');
		// Ahmed Benali signs in to Mijn Zuidwaard to accept his quote (board zuidwaard/PtQuoteAccept).
		$this->assertSame('customer', $people['ahmed']['role']);
		$this->assertArrayNotHasKey('groups', $people['ahmed'], 'the portal client is in no staff group');
		$this->assertSame(
			['zuidwaard', 'dewaard', 'parkzicht', 'garagevanrijn', 'warmtebron', 'zonnehandel'],
			array_keys($orgs)
		);
		foreach ($orgs as $key => $organisation) {
			$this->assertArrayHasKey($organisation['contact'], $people, $key);
		}

		$contacts = [
			'saskia' => 'dewaard',
			'rob'    => 'parkzicht',
			'dennis' => 'garagevanrijn',
			'eva'    => 'warmtebron',
			'frank'  => 'zonnehandel',
		];
		foreach ($contacts as $person => $organisation) {
			$this->assertSame($organisation, $people[$person]['organisation'], $person);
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

			$this->assertContains('medewerkers', $person['groups'], $key);
			$this->assertGreaterThan(1, count($person['groups']), $key);
			$this->assertSame([], array_values(array_diff($person['groups'], $groups)), $key);
		}
	}//end testEveryStaffMemberHasATeam()

	/**
	 * Each staff member's role is a job title of one or two words, as the boards draw it: the workplace top bar
	 * shows the profile role under the name in about 150 px (design-system#1468); the long function stays the headline.
	 *
	 * @return void
	 */
	public function testEveryStaffRoleIsAShortJobTitle(): void {
		$people = $this->plan()['cast']['people'];
		$this->assertSame(['Directeur-eigenaar'], $people['marloes']['roles']);
		$this->assertSame(['Adviseur'], $people['joost']['roles']);
		$this->assertSame(['Planner'], $people['ilse']['roles']);
		$this->assertSame(['Servicemonteur'], $people['youssef']['roles']);
		$this->assertSame(['Administratie'], $people['femke']['roles']);
		$this->assertSame(['Personeelszaken'], $people['ellen']['roles']);
		foreach ($people as $key => $person) {
			if (isset($person['uid']) === false || $person['role'] === 'customer') {
				continue;
			}

			$this->assertCount(1, $person['roles'], $key);
			$this->assertLessThanOrEqual(2, str_word_count($person['roles'][0], 0, '-'), $key);
			$this->assertLessThanOrEqual(20, mb_strlen($person['roles'][0]), $key);
			$this->assertNotSame('', $person['function'], $key);
		}
	}//end testEveryStaffRoleIsAShortJobTitle()

	/**
	 * Nothing is real: no BSN, no KVK number, every address on .example.
	 *
	 * @return void
	 */
	public function testEverythingIsFictional(): void {
		$plan = $this->plan();
		foreach ($plan['cast']['people'] as $key => $person) {
			$this->assertStringEndsWith('.example', $person['email'], $key);
			$this->assertArrayNotHasKey('bsn', $person, $key);
		}

		foreach ($plan['cast']['organisations'] as $key => $organisation) {
			$this->assertStringEndsWith('.example', $organisation['email'], $key);
			$this->assertArrayNotHasKey('kvk', $organisation, $key);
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
			$this->assertSame([], array_values(array_intersect($ids, $theirs)), $other);
			$this->assertSame([], array_values(array_intersect($gids, array_column($cast['cast']['groups'], 'gid'))), $other);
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

		$this->assertSame([], $gaps);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $value['since']);
	}//end testTheRelationStartResolves()
}//end class
