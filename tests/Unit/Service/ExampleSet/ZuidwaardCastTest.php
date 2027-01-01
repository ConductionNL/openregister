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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\CastOrganisationsRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastOrganisations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerSetup::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerWriters::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLock::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetParties::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentOrdering::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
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
