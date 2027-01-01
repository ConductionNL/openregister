<?php

/**
 * Tests for ExampleSetCatalogue: discovery in enabled apps, the cast rule, and
 * the zuiddrecht file this repository ships.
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

use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLock::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetParties::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\CastOrganisationsRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastOrganisations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerSetup::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerWriters::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentOrdering::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryCompleteness::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNextcloudSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
class ExampleSetCatalogueTest extends ExampleSetTestCase {
	public function testGathersEnabledAppsInOrderAndNamesTheAbsentOnes(): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['after' => ['beta', 'gamma'], 'objects' => []]);
		$this->app(app: 'beta', fragment: ['objects' => []]);
		$this->app(app: 'bystander');

		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame(['openregister', 'beta', 'alpha'], array_column($plan['fragments'], 'app'));
		$this->assertSame(['gamma'], $plan['skipped']);
		$this->assertSame('alpha/lib/Settings/example-sets/demo.json', $plan['fragments'][2]['file']);
		$this->assertArrayHasKey('sanne', $plan['cast']['entries']);
		$this->assertArrayHasKey('shop', $plan['cast']['entries']);
	}

	public function testACastOutsideOpenRegisterRefusesTheSet(): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['cast' => ['people' => []]]);

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('alpha/lib/Settings/example-sets/demo.json carries a cast');
		$this->catalogue->gather(set: 'demo');
	}

	public function testASetWithoutOpenRegistersCastDoesNotExist(): void {
		$this->app(app: 'openregister');
		$this->app(app: 'alpha', fragment: ['objects' => []]);

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('There is no example set "demo"');
		$this->catalogue->gather(set: 'demo');
	}

	public function testADuplicateObjectKeyRefusesTheSet(): void {
		$object = ['key' => 'one', 'register' => 'r', 'schema' => 's', 'data' => []];
		$this->app(app: 'openregister', fragment: $this->castFile(objects: [$object, $object]));

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('the key "one" is used twice');
		$this->catalogue->gather(set: 'demo');
	}

	/**
	 * A fragment's parts add their objects after the main file's, in file-name order, and list no set of their own.
	 *
	 * @return void
	 */
	public function testAFragmentsPartsAddTheirListsInFileNameOrder(): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['objects' => [['key' => 'main', 'register' => 'r', 'schema' => 's', 'data' => []]]]);
		$this->part(app: 'alpha', name: '20-later.json', part: ['objects' => [['key' => 'later', 'register' => 'r', 'schema' => 's', 'data' => []]]]);
		$this->part(
			app: 'alpha',
			name: '10-sooner.json',
			part: [
				'$comment' => 'The sooner part.',
				'objects'  => [['key' => 'sooner', 'register' => 'r', 'schema' => 's', 'data' => []]],
				'appConfig' => [['key' => 'counter', 'value' => '1']],
			]
		);

		$plan  = $this->catalogue->gather(set: 'demo');
		$alpha = $plan['fragments'][1];

		$this->assertSame(['main', 'sooner', 'later'], array_column($alpha['objects'], 'key'));
		$this->assertSame(['demo' => ['alpha', 'openregister']], $this->catalogue->sets());
	}

	/**
	 * A part that sets a value other than a list is refused, naming the part and the key.
	 *
	 * @return void
	 */
	public function testAPartThatSetsMoreThanAListIsRefused(): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['objects' => []]);
		$this->part(app: 'alpha', name: 'extra.json', part: ['after' => 'beta']);

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage(
			'alpha/lib/Settings/example-sets/demo.d/extra.json: a part may only add lists; "after" belongs in the main file.'
		);
		$this->catalogue->gather(set: 'demo');
	}

	/**
	 * An object key used in the main file and again in a part refuses the set.
	 *
	 * @return void
	 */
	public function testAKeyRepeatedAcrossPartsRefusesTheSet(): void {
		$object = ['key' => 'one', 'register' => 'r', 'schema' => 's', 'data' => []];
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['objects' => [$object]]);
		$this->part(app: 'alpha', name: 'again.json', part: ['objects' => [$object]]);

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('the key "one" is used twice');
		$this->catalogue->gather(set: 'demo');
	}

	/**
	 * Write one part of an app's fragment of the demo set.
	 *
	 * @param string               $app  The app id.
	 * @param string               $name The part's file name.
	 * @param array<string, mixed> $part The part.
	 *
	 * @return void
	 */
	private function part(string $app, string $name, array $part): void {
		$folder = $this->apps[$app].'/'.ExampleSetCatalogue::FOLDER.'/demo.d';
		@mkdir($folder, 0777, true);
		file_put_contents($folder.'/'.$name, (string) json_encode($part));
	}

	public function testAnUnsafeSetIdIsRefused(): void {
		$this->expectException(ExampleSetException::class);
		$this->catalogue->gather(set: '../etc');
	}

	public function testListsTheSetsAndTheirApps(): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['objects' => []]);
		$this->app(app: 'alpha', set: 'other', fragment: ['objects' => []]);

		$this->assertSame(['demo' => ['alpha', 'openregister'], 'other' => ['alpha']], $this->catalogue->sets());
	}

	/**
	 * The shipped zuiddrecht file gathers, its BSNs pass the eleven test and
	 * every placeholder it uses resolves against its own cast.
	 */
	public function testTheShippedZuiddrechtSetIsWhole(): void {
		$this->apps['openregister'] = dirname(__DIR__, 4);
		$plan = $this->catalogue->gather(set: 'zuiddrecht');

		// 44: the colleague sanne (key sannecollega) joined for launchpad's boards.
		$this->assertCount(44, $plan['cast']['people']);
		// DqOrganisaties: 23 organisations in Zuiddrecht, 8 associations, 6 foundations, 9 companies, each with its own made-up KvK number.
		$forms = array_count_values(array_column($plan['cast']['organisations'], 'legalForm'));
		$companies = ($forms['Besloten Vennootschap'] + $forms['Eenmanszaak']);
		$this->assertSame([8, 6, 9], [$forms['Vereniging'], $forms['Stichting'], $companies]);
		$kvk = array_column($plan['cast']['organisations'], 'kvk');
		$this->assertSame($kvk, array_values(array_unique($kvk)));
		$this->assertSame([], array_values(array_filter($kvk, static fn (string $n): bool => preg_match('/^00001\d{3}$/', $n) !== 1)));
		// DqOverdragen's team picker: Juridische zaken with six members, Juridische zaken sociaal domein with four.
		$members = static fn (string $group): int => count(
			array_filter($plan['cast']['people'], static fn (array $person): bool => in_array($group, ($person['groups'] ?? []), true))
		);
		$this->assertSame([6, 4], [$members('juridische-zaken'), $members('juridische-zaken-sociaal-domein')]);
		// Buurtvereniging Oost and its chair, whom DqOrganisatie draws.
		$this->assertSame('buurtoost', $plan['cast']['people']['marja']['organisation']);
		// The parties on the Lindelaan Woo case: Van Wijk's representative and the residents' association.
		$this->assertSame('vanwijk', $plan['cast']['people']['jvanwijk']['organisation']);
		// The contacts and companies the dossiq list and new-case boards name, and the second tenant with its contact.
		$this->assertSame(
			['Pieter Bos', 'Henk Visser', 'Marieke Visser'],
			[$plan['cast']['people']['pieterbos']['displayName'], $plan['cast']['people']['henkvisser']['displayName'], $plan['cast']['people']['marieke']['displayName']]
		);
		$this->assertSame('Beukenlaan', $plan['cast']['people']['henkvisser']['address']['street']);
		// Sanne's first names as the BRP holds them, which DqContact, PqKlant and PqBriefOpstellen draw
		// ("Sanne Johanna"); her given name stays "Sanne", the name the portal greets her by, and her
		// initials stay "S.", which the case lists draw as "S. de Vries".
		$sanne = $plan['cast']['people']['sanne'];
		$this->assertSame(['Sanne Johanna', 'Sanne'], [$sanne['firstNames'], $sanne['givenName']]);
		$brp = array_column($plan['fragments'][0]['objects'], 'data', 'key')['brp-sanne'];
		$this->assertSame(['{{cast:sanne.firstNames}}', 'S.'], [$brp['voornamen'], $brp['voorletters']]);
		// The handler the dossiq boards draw as "u", who owns a saved view; his one team is Woo en informatie, so the
		// team queue (DqTeamwachtrij) is that team's. Dossiq's and Pipelinq's staff groups are app roles, not teams.
		$pieter = $plan['cast']['people']['pieter'];
		$this->assertSame(
			['pieter', 'Pieter Jansen', ['woo-en-informatie']],
			[
				$pieter['uid'],
				$pieter['displayName'],
				array_values(array_diff($pieter['groups'], ['medewerkers', 'dossiq-medewerkers', 'behandelaars', 'sales'])),
			]
		);
		// The jeugdteam's regisseur of the jeugdwet example case.
		$this->assertSame(['fatma.kaya', ['sociaal-domein']], [$plan['cast']['people']['fatma']['uid'], array_values(array_diff($plan['cast']['people']['fatma']['groups'], ['medewerkers']))]);
		$this->assertSame(
			['brp' => ['mock' => true], 'kvk' => ['mock' => true], 'destruction-lists' => ['mock' => false], 'public-space' => ['mock' => true]],
			$plan['requires']
		);
		// Dossiq's archival review widget reads the destruction lists in the register the archival setting names.
		$this->assertSame(
			[['key' => 'destruction-lists', 'data' => ['destructionListRegister' => '{{register:destruction-lists}}', 'destructionListSchema' => '{{schema:destruction-lists/destructionList}}']]],
			$plan['fragments'][0]['archival']
		);
		// The colleague at Mobiliteit en verkeer the dossiq case boards ask for the Lindelaan documents.
		$this->assertSame(
			['lars.dekoning', 'Lars de Koning', ['mobiliteit-en-verkeer']],
			[$plan['cast']['people']['lars']['uid'], $plan['cast']['people']['lars']['displayName'], array_values(array_diff($plan['cast']['people']['lars']['groups'], ['medewerkers']))]
		);
		// DqTeamwachtrij / DqAfdelingen: Lars is in a meeting until two.
		$this->assertSame(['status' => 'busy', 'message' => 'In overleg tot 14:00'], $plan['cast']['people']['lars']['status']);
		// Buurtvereniging Oost's secretary, a contact person with no BSN and no account (dossiq DqOrganisatie).
		$kees = $plan['cast']['people']['keesdewit'];
		$this->assertSame(['Kees de Wit', 'buurtoost', 'kees.dewit@zuiddrecht.example'], [$kees['displayName'], $kees['organisation'], $kees['email']]);
		$this->assertArrayNotHasKey('bsn', $kees);
		$this->assertArrayNotHasKey('uid', $kees);
		$this->assertSame(['vergunningen'], array_values(array_diff($plan['cast']['people']['marleen']['groups'], ['medewerkers'])));
		$this->assertSame('Teamleider', $plan['cast']['people']['marleen']['function']);
		// The Woo team of six the dossiq boards name, led by Anouk Bakker; Tim Mulder is away today.
		$woo = array_keys(array_filter($plan['cast']['people'], static fn (array $p): bool => in_array('woo-en-informatie', ($p['groups'] ?? []), true)));
		$this->assertSame(['thomas', 'anouk', 'pieter', 'hannabos', 'timmulder', 'fatmayildiz'], $woo);
		$absence = $plan['cast']['people']['timmulder']['absence'];
		$this->assertSame([0, 1], [$absence['fromDay'], $absence['untilDay']]);
		$this->assertSame(['Teamleider', 'Woo en informatie'], [$plan['cast']['people']['anouk']['function'], $plan['cast']['people']['anouk']['department']]);
		// The dossiq header reads the profile role: Pieter is the Woo-coördinator there, as on the boards.
		$this->assertSame(['Woo-coördinator', ['Woo-coördinator']], [$plan['cast']['people']['pieter']['function'], $plan['cast']['people']['pieter']['roles']]);
		// The ketenpartner DqZaakSamenwerken shares a case with: an organisation of type partner.
		$partner = array_values(array_filter($plan['organisations'], static fn (array $o): bool => $o['slug'] === 'odzhz'))[0];
		$this->assertSame(['Omgevingsdienst Zuid-Holland Zuid', 'partner'], [$partner['name'], $partner['type']]);
		// Gemeente Waterland, the second tenant: its quota, its administrator and Pieter, who reads it on DqTenant.
		$waterland = array_values(array_filter($plan['organisations'], static fn (array $o): bool => $o['slug'] === 'waterland'))[0];
		$this->assertSame(['marieke.visser', 'pieter'], $waterland['members']);
		$this->assertSame(107374182400, $waterland['quota']['storage']);
		// DqTenant's quota: 5,000 cases and 50 users.
		$this->assertSame([5000, 'case', 50], [$waterland['quota']['objects'], $waterland['quota']['objectsSchema'], $waterland['quota']['users']]);
		$this->assertNotContains('admin', array_column($plan['cast']['groups'], 'gid'));
		// DqAfdelingen: Pieter, the boards' functional administrator, is sub-admin of every cast group, so he sees the department tree.
		$this->assertSame([['pieter']], array_values(array_unique(array_column($plan['cast']['groups'], 'subAdmins'), SORT_REGULAR)));
		$this->assertNotContains('noor', array_keys(array_filter($plan['cast']['people'], static fn (array $p): bool => in_array('admin', ($p['groups'] ?? []), true))));
		$apps = json_decode((string) file_get_contents(dirname(__DIR__, 4).'/lib/Settings/example-sets/zuiddrecht.json'), true)['apps'];
		$this->assertCount(18, $apps);
		foreach (['learniq', 'larpinq', 'zaakafhandelapp'] as $out) {
			$this->assertNotContains($out, $apps);
		}

		foreach ($plan['cast']['people'] as $key => $person) {
			$this->assertStringEndsWith('@zuiddrecht.example', $person['email'], $key);
			if (isset($person['bsn']) === true) {
				$this->assertTrue(ExampleSetPeopleRefusals::passesElevenTest(bsn: $person['bsn']), $key.' '.$person['bsn']);
				$this->assertStringStartsWith('99999', $person['bsn'], $key);
			}
		}

		$values = new ExampleSetValues();
		foreach ($plan['fragments'][0]['objects'] as $object) {
			$gaps = [];
			$values->fill(value: $object['data'], scope: new ExampleSetFillScope(context: ['cast' => $plan['cast']['entries'], 'objects' => [], 'today' => $this->today()], gaps: $gaps));
			$this->assertSame([], $gaps, $object['key']);
		}
	}

	/**
	 * The shipped wilgenboom file gathers with an empty cast: the school's
	 * accounts come from learniq's po set, so the set creates and takes over none,
	 * and portaliq's part installs after OpenRegister's.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function testTheShippedWilgenboomSetCreatesNoAccounts(): void {
		$this->apps['openregister'] = dirname(__DIR__, 4);
		$this->app(app: 'portaliq', set: 'wilgenboom', fragment: ['objects' => []]);

		$plan = $this->catalogue->gather(set: 'wilgenboom');

		$this->assertSame(expected: ['Basisschool De Wilgenboom', 'Europe/Amsterdam'], actual: [$plan['title'], $plan['timezone']]);
		$this->assertSame(expected: [], actual: $plan['cast']['entries']);
		$this->assertSame(expected: ['openregister', 'portaliq'], actual: array_column($plan['fragments'], 'app'));
		$this->assertSame(expected: ['learniq'], actual: $plan['skipped']);
	}
}
