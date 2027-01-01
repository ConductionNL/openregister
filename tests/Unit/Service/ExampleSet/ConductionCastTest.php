<?php

/**
 * The conduction example set this repository ships: the cast of Conduction's
 * services team and its clients gathers, is fictional apart from Conduction's
 * own public details, and shares an instance with the other shipped sets.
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
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
class ConductionCastTest extends ExampleSetTestCase {

	/**
	 * Role groups an app creates at install: a set only adds members to them.
	 *
	 * @var array<int, string>
	 */
	private const APP_ROLE_GROUPS = ['sales', 'shillinq_auditor'];

	/**
	 * The gathered conduction set.
	 *
	 * @return array<string, mixed>
	 */
	private function plan(): array {
		$this->apps['openregister'] = dirname(__DIR__, 4);

		return $this->catalogue->gather(set: 'conduction');
	}//end plan()

	/**
	 * The staff carry the uids and groups of launchpad's seed conduction-boards; three client contacts
	 * have an account for a portal; every client organisation names a contact of its own.
	 *
	 * @return void
	 */
	public function testTheCastGathers(): void {
		$plan   = $this->plan();
		$people = $plan['cast']['people'];
		$orgs   = $plan['cast']['organisations'];

		$this->assertSame('Conduction (demo)', $plan['title']);
		$this->assertSame([], $plan['requires']);
		$this->assertSame(['conduction-medewerkers', 'conduction-dienstverlening', 'sales', 'shillinq_auditor'], array_values(array_column($plan['cast']['groups'], 'gid')));
		$this->assertSame(
			['noor' => 'noor', 'jules' => 'jules', 'sam' => 'sam', 'fenna' => 'fenna', 'joris' => 'joris', 'fatima' => 'fatima.elidrissi', 'bramkoster' => 'bram.koster', 'sanne' => 'sanne.devries.nw'],
			array_map(static fn (array $p): string => $p['uid'], array_filter($people, static fn (array $p): bool => isset($p['uid']) === true))
		);
		$this->assertSame('Noor de Vries', $people['noor']['displayName']);
		$this->assertSame('noor@conduction.example', $people['noor']['email']);
		$this->assertSame('zuiddrecht', $people['fatima']['organisation']);
		$this->assertSame('veldhuis', $people['bramkoster']['organisation']);
		$this->assertSame('noorderwaard', $people['sanne']['organisation']);
		$this->assertSame(
			['conduction', 'zuiddrecht', 'delft', 'hoekschewaard', 'veldhuis', 'westerhaven', 'rijnmonden', 'zuidrand', 'dedelta', 'noorderwaard'],
			array_keys($orgs)
		);
		$this->assertSame('K-2024-031', $orgs['zuiddrecht']['identifier']);
		foreach ($orgs as $key => $organisation) {
			if (isset($organisation['contact']) === true) {
				$this->assertArrayHasKey($organisation['contact'], $people, $key);
			}
		}
	}//end testTheCastGathers()

	/**
	 * Each staff member is in the staff group and Team Dienstverlening, and reads the leads and invoices
	 * Commercieel shows (pipelinq's sales group, shillinq's read-only auditor group), with a short job title as role.
	 *
	 * @return void
	 */
	public function testEveryStaffMemberIsInTheServicesTeam(): void {
		foreach ($this->plan()['cast']['people'] as $key => $person) {
			if ($person['role'] !== 'employee') {
				$this->assertArrayNotHasKey('groups', $person, $key);
				continue;
			}

			$this->assertSame(['medewerkers', 'dienstverlening', 'verkoop', 'facturenlezen'], $person['groups'], $key);
			$this->assertCount(1, $person['roles'], $key);
			$this->assertLessThanOrEqual(20, mb_strlen($person['roles'][0]), $key);
		}
	}//end testEveryStaffMemberIsInTheServicesTeam()

	/**
	 * Nothing is real but Conduction's public name, site and mail address: no BSN, no KVK number, every other address on .example.
	 *
	 * @return void
	 */
	public function testEverythingElseIsFictional(): void {
		$plan = $this->plan();
		foreach ($plan['cast']['people'] as $key => $person) {
			$this->assertStringEndsWith('.example', $person['email'], $key);
			$this->assertArrayNotHasKey('bsn', $person, $key);
		}

		foreach ($plan['cast']['organisations'] as $key => $organisation) {
			$this->assertArrayNotHasKey('kvk', $organisation, $key);
			if ($key === 'conduction') {
				$this->assertSame('info@conduction.nl', $organisation['email']);
				continue;
			}

			$this->assertStringEndsWith('.example', $organisation['email'], $key);
		}
	}//end testEverythingElseIsFictional()

	/**
	 * No account id or group id is one another shipped set also uses, so the sets can share an instance.
	 * The apps' own role groups are the exception: pipelinq and shillinq create them at install, so no set
	 * creates or removes them.
	 *
	 * @return void
	 */
	public function testNoAccountOrGroupClashesWithTheOtherSets(): void {
		$plan = $this->plan();
		$ids  = array_filter(array_column($plan['cast']['people'], 'uid'));
		$gids = array_values(array_diff(array_column($plan['cast']['groups'], 'gid'), self::APP_ROLE_GROUPS));
		foreach (['frankendesk', 'kvk', 'voorbeeldzaken', 'zuiddrecht', 'zuidwaard'] as $other) {
			$cast   = json_decode((string) file_get_contents(dirname(__DIR__, 4).'/lib/Settings/example-sets/'.$other.'.json'), true);
			$theirs = array_filter(array_column($cast['cast']['people'], 'uid'));
			$this->assertSame([], array_values(array_intersect($ids, $theirs)), $other);
			$this->assertSame([], array_values(array_intersect($gids, array_column($cast['cast']['groups'] ?? [], 'gid'))), $other);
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
			value: ['since' => '{{cast:zuiddrecht.relationSince}}'],
			scope: new ExampleSetFillScope(context: $context, gaps: $gaps)
		);

		$this->assertSame([], $gaps);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $value['since']);
	}//end testTheRelationStartResolves()
}//end class
