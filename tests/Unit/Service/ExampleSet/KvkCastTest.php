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

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetValues
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment
 * @uses   \OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries
 * @uses   \OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews
 * @uses   \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver
 */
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
}//end class
