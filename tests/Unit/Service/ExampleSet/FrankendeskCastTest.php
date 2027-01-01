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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryCompleteness::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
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

		$this->assertSame('La Frankendesk (demo)', $plan['title']);
		$this->assertSame('ORG-2026-0087', $org['identifier']);
		$this->assertSame(['brp' => ['mock' => true]], $plan['requires']);
		$this->assertSame(['ines', 'jonas', 'sofia', 'piotr', 'nadia', 'anneli', 'lukas', 'matteo', 'noor'], array_keys(array_filter($people, static fn (array $p): bool => isset($p['uid']) === true)));
		$contacts = array_keys(array_filter($people, static fn (array $p): bool => ($p['organisation'] ?? '') === 'stadtfreiburg'));
		$this->assertSame(['mathilde', 'klaus', 'anja', 'rolf'], $contacts);
		$this->assertSame('mathilde', $org['contact']);
		$this->assertSame('ines', $org['owner']);
	}//end testTheCastGathers()

	/**
	 * The Joint Office works in English: its staff and Stadt Freiburg's contacts carry English functions, roles and
	 * departments, which their profiles and the top bar show. Mijn Lindenmark's residents keep their own words.
	 *
	 * @return void
	 */
	public function testTheOfficeAndItsContactsAreTitledInEnglish(): void {
		$people = $this->plan()['cast']['people'];
		$this->assertSame(expected: 'Shared workplace adviser', actual: $people['ines']['function']);
		$this->assertSame(expected: ['Shared workplace adviser'], actual: $people['ines']['roles']);

		$dutch = '/\b(adviseur|beheerder|inkoop|hoofd|juridisch|projectleider|functionaris|toegang|werkplek(ken)?)\b/i';
		foreach ($people as $key => $person) {
			if (in_array($key, ['noor', 'ava'], true) === true) {
				continue;
			}

			$texts = [($person['function'] ?? ''), ($person['department'] ?? ''), ...($person['roles'] ?? [])];
			foreach ($texts as $text) {
				$this->assertDoesNotMatchRegularExpression(pattern: $dutch, string: (string) $text, message: $key);
			}
		}
	}//end testTheOfficeAndItsContactsAreTitledInEnglish()

	/**
	 * Nothing is real: no KVK number, every address on .example, and the one BSN is the example resident's test number.
	 *
	 * @return void
	 */
	public function testEverythingIsFictional(): void {
		$plan = $this->plan();
		foreach ($plan['cast']['people'] as $key => $person) {
			if (isset($person['email']) === true) {
				$this->assertStringEndsWith('.example', $person['email'], $key);
			}

			if ($key === 'noor') {
				$this->assertStringStartsWith('9999', $person['bsn']);
				continue;
			}

			$this->assertArrayNotHasKey('bsn', $person, $key);
		}

		foreach ($plan['cast']['organisations'] as $key => $organisation) {
			$this->assertStringEndsWith('.example', $organisation['email'], $key);
			$this->assertArrayNotHasKey('kvk', $organisation, $key);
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

		$this->assertSame('noor.lindqvist', $people['noor']['uid']);
		$this->assertSame(['ava'], $people['noor']['represents']);
		$this->assertArrayNotHasKey('uid', $people['ava']);
		$this->assertContains('ministerie-van-burgerzaken-en-binnenland', $slugs);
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
			$this->assertSame([], array_values(array_intersect($ids, array_filter(array_column($cast['cast']['people'], 'uid')))), $other);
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

		$this->assertSame([], $gaps);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $value['since']);
	}//end testTheRelationStartResolves()

	/**
	 * Noor Lindqvist and her daughter Ava have rows in the mock brp register, so Mijn gegevens (board PtMyData) reads her name, birth date, address and daughter.
	 *
	 * @return void
	 */
	public function testNoorAndAvaHaveMockBrpRows(): void {
		$plan    = $this->plan();
		$objects = array_column($plan['fragments'][0]['objects'], null, 'key');
		$this->assertSame(['brp-noor', 'brp-ava'], array_keys($objects));
		$gaps    = [];
		$context = ['cast' => $plan['cast']['entries'], 'objects' => [], 'today' => $this->today()];
		$noor    = (new ExampleSetValues())->fill(value: $objects['brp-noor']['data'], scope: new ExampleSetFillScope(context: $context, gaps: $gaps));
		$ava     = (new ExampleSetValues())->fill(value: $objects['brp-ava']['data'], scope: new ExampleSetFillScope(context: $context, gaps: $gaps));

		$this->assertSame([], $gaps);
		$this->assertSame('999903731', (string) $noor['burgerservicenummer']);
		$this->assertSame('1988-05-03', $noor['geboortedatum']);
		$this->assertSame(['Kastanjehof', '4', '1017KH', 'Lindenstad'], array_map('strval', [$noor['verblijfplaats']['straat'], $noor['verblijfplaats']['huisnummer'], $noor['verblijfplaats']['postcode'], $noor['verblijfplaats']['woonplaats']]));
		$this->assertSame([['burgerservicenummer' => '999903743', 'naam' => 'Ava Lindqvist']], $noor['kinderen']);
		$this->assertSame('999903743', (string) $ava['burgerservicenummer']);
		$this->assertSame((string) $noor['burgerservicenummer'], (string) $ava['ouders'][0]['burgerservicenummer']);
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
