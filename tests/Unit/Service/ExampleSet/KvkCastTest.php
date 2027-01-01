<?php

/**
 * The kvk example set this repository ships: its cast gathers and every
 * placeholder in OpenRegister's own fragment resolves against it.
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
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetParties::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
class KvkCastTest extends ExampleSetTestCase {

	/**
	 * The gathered kvk set.
	 *
	 * @return array<string, mixed>
	 */
	private function plan(): array {
		$this->apps['openregister'] = dirname(__DIR__, 4);

		return $this->catalogue->gather(set: 'kvk');
	}//end plan()

	/**
	 * The cast holds the registration staff, the KCC and the companies of the five scenarios.
	 *
	 * @return void
	 */
	public function testTheCastGathers(): void {
		$plan   = $this->plan();
		$people = $plan['cast']['people'];

		$this->assertSame('KVK (hackathon demo)', $plan['title']);
		$this->assertCount(8, $plan['cast']['organisations']);
		$this->assertSame(['ruud', 'esmee', 'bas'], array_keys(array_filter(
			$people,
			static fn (array $p): bool => in_array('kcc', ($p['groups'] ?? []), true)
		)));
		$this->assertSame([['ruud']], array_values(array_unique(array_column($plan['cast']['groups'], 'subAdmins'), SORT_REGULAR)));
		$this->assertSame(['brp' => ['mock' => true], 'kvk' => ['mock' => true], 'bag' => ['mock' => true]], $plan['requires']);
		// The Geschäftsführer lives in Hamburg: no BSN and no account.
		$this->assertArrayNotHasKey('bsn', $people['henrik']);
		$this->assertArrayNotHasKey('uid', $people['henrik']);
	}//end testTheCastGathers()

	/**
	 * Team vandaag (board kvk/LpTeamLead) reads each colleague's profile organisation as the short line under the name,
	 * and the display name without a title.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/kvk-team-today-roster/specs/example-sets/spec.md#requirement-the-kvk-cast-carries-the-team-lines-of-board-team-vandaag
	 */
	public function testTheCastCarriesTheTeamTodayLines(): void {
		$people = $this->plan()['cast']['people'];
		$lines  = [];
		foreach (['sanneverhoeven', 'yusuf', 'iris', 'petra', 'lotte', 'noor', 'thomas'] as $key) {
			$lines[$people[$key]['displayName']] = $people[$key]['department'];
		}

		$this->assertSame(
			[
				'Sanne Verhoeven' => 'frontoffice · balie 2',
				'Yusuf Demir'     => 'backoffice',
				'Iris Brouwer'    => 'UBO-register',
				'Petra Kwakman'   => 'handhaving',
				'Lotte de Graaf'  => 'deponeringen',
				'Noor El Idrissi' => 'afscherming en privacy',
				'Thomas Akkerman' => 'juridische zaken',
			],
			$lines
		);
	}//end testTheCastCarriesTheTeamTodayLines()

	/**
	 * The BAG holds the addresses of the registration story, and other businesses are registered at the bakery's.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/kvk-set-carries-bag-addresses/specs/example-sets/spec.md#requirement-the-kvk-set-carries-the-bag-addresses-of-its-registration-story
	 */
	public function testTheSetCarriesTheBagAddressesAndTheirOtherBusinesses(): void {
		$file    = json_decode((string) file_get_contents(__DIR__.'/../../../../lib/Settings/example-sets/kvk.json'), true);
		$objects = $file['objects'];

		$addresses = array_values(array_filter($objects, static fn (array $o): bool => $o['register'] === 'bag' && $o['schema'] === 'nummeraanduiding'));
		$keys      = array_map(static fn (array $o): string => $o['data']['postcode'].' '.$o['data']['huisnummer'], $addresses);
		$this->assertSame(['3811KX 12', '3812KR 41', '3812PL 8', '3814BC 7'], $keys);

		$atBakery = array_values(array_filter(
			$objects,
			static fn (array $o): bool => $o['schema'] === 'vestiging'
				&& ($o['data']['adressen'][0]['postcode'] ?? '') === '3811KX'
				&& ($o['data']['adressen'][0]['huisnummer'] ?? 0) === 12
		));
		$this->assertCount(3, $atBakery);
		foreach ($atBakery as $branch) {
			$this->assertStringStartsWith('9', $branch['data']['kvkNummer']);
			$this->assertNotSame('Bakkerij De Gouden Korst', $branch['data']['eersteHandelsnaam']);
		}
	}//end testTheSetCarriesTheBagAddressesAndTheirOtherBusinesses()

	/**
	 * Numbers are fictional: KVK numbers 9-prefixed, BSNs 11-proof in their own block, e-mail on .example.
	 *
	 * @return void
	 */
	public function testEveryNumberIsFictional(): void {
		$plan = $this->plan();

		$kvk = array_column($plan['cast']['organisations'], 'kvk');
		$this->assertSame($kvk, array_values(array_unique($kvk)));
		$this->assertSame([], array_values(array_filter($kvk, static fn (string $n): bool => preg_match('/^9\d{7}$/', $n) !== 1)));
		foreach ($plan['cast']['people'] as $key => $person) {
			$this->assertStringEndsWith('.example', $person['email'], $key);
			if (isset($person['bsn']) === true) {
				$this->assertTrue(ExampleSetPeople::passesElevenTest(bsn: $person['bsn']), $key.' '.$person['bsn']);
				$this->assertStringStartsWith('999997', $person['bsn'], $key);
			}
		}
	}//end testEveryNumberIsFictional()

	/**
	 * No account id is one the Zuiddrecht cast also uses, so both sets can share an instance.
	 *
	 * @return void
	 */
	public function testNoAccountIdClashesWithZuiddrecht(): void {
		$ids        = array_filter(array_column($this->plan()['cast']['people'], 'uid'));
		$zuiddrecht = json_decode((string) file_get_contents(dirname(__DIR__, 4).'/lib/Settings/example-sets/zuiddrecht.json'), true);

		$this->assertSame([], array_values(array_intersect($ids, array_filter(array_column($zuiddrecht['cast']['people'], 'uid')))));
	}//end testNoAccountIdClashesWithZuiddrecht()

	/**
	 * Every placeholder of OpenRegister's own kvk fragment resolves against the cast.
	 *
	 * @return void
	 */
	public function testEveryPlaceholderResolves(): void {
		$plan   = $this->plan();
		$values = new ExampleSetValues();
		$this->assertNotSame([], $plan['fragments'][0]['objects']);
		foreach ($plan['fragments'][0]['objects'] as $object) {
			$gaps    = [];
			$context = ['cast' => $plan['cast']['entries'], 'objects' => [], 'today' => $this->today()];
			$values->fill(value: $object['data'], scope: new ExampleSetFillScope(context: $context, gaps: $gaps));
			$this->assertSame([], $gaps, $object['key']);
		}
	}//end testEveryPlaceholderResolves()

	/**
	 * The vof the bv continues keeps its own address in the cast, not the bv's.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-the-vof-keeps-its-address
	 */
	public function testTheVofKeepsItsOwnAddress(): void {
		$byKvk = array_column($this->plan()['cast']['organisations'], null, 'kvk');

		$this->assertSame(
			['street' => 'Polderweg', 'number' => 5, 'postcode' => '8021PD', 'city' => 'Zwolle'],
			array_intersect_key($byKvk['90587214']['address'], array_flip(['street', 'number', 'postcode', 'city']))
		);
		$this->assertSame('Vennootschap onder firma', $byKvk['90587214']['legalForm']);
		$this->assertNotSame($byKvk['90587214']['address'], $byKvk[$this->bvKvk($byKvk)]['address']);
	}//end testTheVofKeepsItsOwnAddress()

	/**
	 * The KvK team lead is a member of the group the cast declares for reporting, which names him its sub admin.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-the-team-lead-reads-lead-time-per-case-type
	 */
	public function testTheTeamLeadIsInTheControllersGroup(): void {
		$plan   = $this->plan();
		$lead   = array_values(array_filter($plan['cast']['people'], static fn (array $p): bool => $p['email'] === 'ruud.hofstede@kvk.example'));
		$groups = array_column($plan['cast']['groups'], null, 'gid');

		$this->assertCount(1, $lead);
		$this->assertContains('controllers', $lead[0]['groups']);
		$this->assertArrayHasKey('controllers', $groups);
		$this->assertSame(['ruud'], $groups['controllers']['subAdmins']);
	}//end testTheTeamLeadIsInTheControllersGroup()

	/**
	 * The KVK number of the continuing bv: the organisation that lists the vof as its predecessor.
	 *
	 * @param array<string, array<string, mixed>> $byKvk The cast organisations by KVK number.
	 *
	 * @return string
	 */
	private function bvKvk(array $byKvk): string {
		foreach ($byKvk as $kvk => $organisation) {
			foreach ($organisation['relatedOrganisations'] ?? [] as $related) {
				if (($related['identifier'] ?? '') === '90587214') {
					return (string) $kvk;
				}
			}
		}

		$this->fail('no organisation continues the vof');
	}//end bvKvk()
}//end class
