<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue;


/**
 * ExampleSetInstaller tails: writes that fail after a clean check, refreshes, floors and read-back losses.
 *
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetProof
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetStore
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetValues
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentInstall
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDateRefusals
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks
 * @uses \OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLock
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetParties
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRewriter
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations
 * @uses \OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers
 * @uses \OCA\OpenRegister\Service\WriteCause
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkMint
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetProofPlace
 * @uses \OCA\OpenRegister\Kernel\Contracts\ObjectRef
 * @uses \OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef
 * @uses \OCA\OpenRegister\Service\CauseFrame
 * @uses \OCA\OpenRegister\Service\ExampleSet\CastOrganisationsRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountTerms
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsInstall
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsRemoval
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCastOrganisations
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCheckRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentCheck
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentWrite
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRequest
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerSetup
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerWriters
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetKeptObject
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetNewAccount
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordedObject
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetResolveScope
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetResolvedObject
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentOrdering
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentPart
 * @uses \OCA\OpenRegister\Service\ExampleSet\ObjectCheck
 * @uses \OCA\OpenRegister\Service\ExampleSet\RecordLedger
 * @uses \OCA\OpenRegister\Service\ExampleSet\RowInstallRun
 * @uses \OCA\OpenRegister\Service\OrganisationContext
 * @uses   \OCA\OpenRegister\Event\ExampleSetInstalledEvent
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover
 * @uses \OCA\OpenRegister\Service\ExampleSet\AttachedFile
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigKey
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigValue
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFollowedEntry
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetMadeEntry
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPathValue
 * @uses \OCA\OpenRegister\Service\ExampleSet\FileAttachRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\LocalFile
 * @uses \OCA\OpenRegister\Service\ExampleSet\UserPreferenceKey
 * @uses \OCA\OpenRegister\Service\File\FileTarget
 * @uses \OCA\OpenRegister\Service\File\FileUpload
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDeclaredPreference
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ExampleSetInstallerTailW12Test extends ExampleSetTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->store->offer(register: 'pub', schema: 'theme');
		$this->store->offer(register: 'pub', schema: 'publication');
		$this->app(app: 'openregister', fragment: $this->castFile());
	}

	private function install(array $plan): array {
		return $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
	}

	/**
	 * Every report line without the apps root it starts with.
	 *
	 * @param array<int, string> $lines Report lines.
	 *
	 * @return array<int, string>
	 */
	private function lines(array $lines): array {
		return array_values(array_map(static fn (string $line): string => preg_replace('#^.*?/lib/#', 'lib/', $line), $lines));
	}

	/**
	 * A theme whose `owner` must name an account: the check lets the planned account through, the write does not
	 * once the store no longer sees any account.
	 *
	 * @return array<string, mixed>
	 */
	private function themeOwnedBySanne(): array {
		$this->store->userFields['pub theme'] = ['owner'];
		return ['key' => 'theme-1', 'register' => 'pub', 'schema' => 'theme', 'data' => ['slug' => 'wonen', 'owner' => '{{cast:sanne.uid}}']];
	}

	public function testAnObjectTheStoreRefusesAfterACleanCheckIsDropped(): void {
		$this->app(app: 'alpha', fragment: ['objects' => [$this->themeOwnedBySanne()]]);
		$this->store->userExists = static fn (string $uid): bool => false;

		$report = $this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->assertSame([], $report['refusals'], 'the check let the planned account through');
		$this->assertSame(
			['lib/Settings/example-sets/demo.json: object "theme-1": Property \'owner\' should match format \'user\' but \'sanne.devries\' does not.'],
			$this->lines($report['dropped'])
		);
		$this->assertSame([], $this->store->ids(register: 'pub', schema: 'theme'));
		$this->assertArrayNotHasKey('alpha/theme-1', $this->record->read(set: 'demo')['objects']);
		$this->assertFalse($report['ok']);
	}

	public function testAKeptObjectWhoseReferenceNoLongerResolvesIsDroppedAndItsRefreshFailed(): void {
		$this->app(app: 'alpha', fragment: ['objects' => [
			$this->themeOwnedBySanne(),
			['key' => 'pub-1', 'register' => 'pub', 'schema' => 'publication', 'data' => ['title' => 'Besluit', 'theme' => '{{object:theme-1.id}}']],
		]]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->assertTrue($this->install(plan: $plan)['ok']);
		$publication = $this->store->ids(register: 'pub', schema: 'publication')[0];
		$oldTheme    = $this->store->ids(register: 'pub', schema: 'theme')[0];

		// A partial remove takes the theme and keeps the publication; then the theme cannot be written again.
		$this->store->undeletable = [$publication];
		$this->remover->remove(set: 'demo');
		$this->store->undeletable = [];
		$this->store->userExists  = static fn (string $uid): bool => false;
		$updates = $this->store->updates;

		$report = $this->install(plan: $plan);

		$this->assertSame('failed', $report['changes']['alpha/pub-1#references'], (string) json_encode($report));
		$this->assertContains(
			'lib/Settings/example-sets/demo.json: object "pub-1": its references cannot be refreshed: cannot resolve {{object:theme-1.id}}',
			$this->lines($report['dropped']),
			(string) json_encode($report['dropped'])
		);
		$this->assertSame($updates, $this->store->updates, 'nothing is written over the kept publication');
		$this->assertSame($oldTheme, $this->store->row(ref: new ObjectRef(register: 'pub', schema: 'publication', id: $publication))['theme']);
		$this->assertFalse($report['ok']);
	}

	public function testAFieldRefreshedTwiceKeepsWhatItFirstReplaced(): void {
		$this->app(app: 'alpha', fragment: ['objects' => [
			['key' => 'theme-1', 'register' => 'pub', 'schema' => 'theme', 'data' => ['slug' => 'wonen']],
			['key' => 'pub-1', 'register' => 'pub', 'schema' => 'publication', 'data' => ['title' => 'Besluit', 'theme' => '{{object:theme-1.id}}']],
		]]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->install(plan: $plan);
		$themeId = $this->store->ids(register: 'pub', schema: 'theme')[0];
		$pubId   = $this->store->ids(register: 'pub', schema: 'publication')[0];

		foreach (['stale-1', 'stale-2'] as $stale) {
			$record = $this->record->read(set: 'demo');
			$record['objects']['alpha/pub-1']['refs']['theme'] = $stale;
			// As if the earlier refresh had written the stale id: the field then reads as the install's own value.
			foreach (($record['changes']['alpha/pub-1#references']['set'] ?? []) as $at => $earlier) {
				$record['changes']['alpha/pub-1#references']['set'][$at]['new'] = $stale;
			}

			$this->record->write(set: 'demo', record: $record);
			$this->store->rows['pub publication'][$pubId]['theme'] = $stale;
			$report = $this->install(plan: $plan);
			$this->assertSame('refreshed', $report['changes']['alpha/pub-1#references'], $stale);
		}

		$set = $this->record->read(set: 'demo')['changes']['alpha/pub-1#references']['set'];
		$this->assertCount(1, $set, 'one entry per field');
		$this->assertSame('stale-1', $set[0]['old'], 'the old value is the one the field was first replaced from');
		$this->assertSame($themeId, $set[0]['new']);
		$this->assertSame($themeId, $this->store->row(ref: new ObjectRef(register: 'pub', schema: 'publication', id: $pubId))['theme']);
	}

	public function testAChangeTheStoreRefusesIsFailedAndDropped(): void {
		$this->store->offer(register: 'cases', schema: 'case');
		$this->app(app: 'alpha', fragment: [
			'objects' => [['key' => 'case-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Zaak', 'status' => 'new']]],
			'changes' => [['key' => 'case-1-open', 'register' => 'cases', 'schema' => 'case', 'object' => 'case-1', 'set' => ['status' => 'open']]],
		]);
		$this->store->appendOnly['cases case'] = true;

		$report = $this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->assertSame('failed', $report['changes']['alpha/case-1-open'], (string) json_encode($report));
		$dropped = array_values(array_filter($this->lines($report['dropped']), static fn (string $l): bool => str_contains($l, 'change "case-1-open"')));
		$this->assertCount(1, $dropped, (string) json_encode($report['dropped']));
		$this->assertStringStartsWith('lib/Settings/example-sets/demo.json: change "case-1-open": ', $dropped[0]);
		$this->assertArrayNotHasKey('alpha/case-1-open', $this->record->read(set: 'demo')['changes']);
	}

	public function testAChangeStoredInAnotherFormIsReportedLost(): void {
		$this->store->offer(register: 'cases', schema: 'case');
		$this->app(app: 'alpha', fragment: [
			'objects' => [['key' => 'case-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Zaak', 'status' => 'new']]],
			'changes' => [['key' => 'case-1-open', 'register' => 'cases', 'schema' => 'case', 'object' => 'case-1', 'set' => ['status' => 'open']]],
		]);
		$this->store->storedAs['cases case'] = ['status' => static fn (mixed $v): mixed => match ($v) {
			'open' => 'OPEN',
			default => $v,
		}];

		$report = $this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->assertSame('created', $report['changes']['alpha/case-1-open'], (string) json_encode($report));
		$this->assertContains('change alpha/case-1-open: status', $report['lost'], (string) json_encode($report['lost']));
		$this->assertFalse($report['ok']);
	}

	public function testAFileGoneAfterTheInstallIsReportedMissing(): void {
		$this->app(app: 'alpha', fragment: ['objects' => [[
			'key'      => 'pub-1',
			'register' => 'pub',
			'schema'   => 'publication',
			'data'     => ['title' => 'Besluit'],
			'files'    => [['path' => 'demo/pub-1/01-besluit.pdf', 'title' => 'Besluit']],
		]]]);
		$folder = $this->apps['alpha'].'/'.ExampleSetCatalogue::FOLDER.'/demo/pub-1';
		@mkdir($folder, 0777, true);
		file_put_contents($folder.'/01-besluit.pdf', '%PDF-1.4 example');
		$plan = $this->catalogue->gather(set: 'demo');
		$this->assertTrue($this->install(plan: $plan)['ok']);

		$this->files = [];
		$report      = $this->install(plan: $plan);

		$this->assertSame(['file 01-besluit.pdf on alpha/pub-1'], $report['missing'], (string) json_encode($report));
		$this->assertFalse($report['ok']);
	}

	public function testAnAppConfigValueChangedAfterTheInstallIsReportedLost(): void {
		$this->app(app: 'alpha', fragment: ['appConfig' => [['key' => 'mode', 'value' => 'demo']]]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->assertTrue($this->install(plan: $plan)['ok']);

		$this->appValues['alpha']['mode'] = 'live';
		$report = $this->install(plan: $plan);

		$this->assertSame(['app config alpha mode (alpha/mode)'], $report['lost'], (string) json_encode($report));
		$this->assertFalse($report['ok']);
	}

	public function testAnAppConfigValueThatCannotResolveIsRefusedByTheCheck(): void {
		$this->app(app: 'alpha', fragment: ['appConfig' => [['key' => 'owner', 'value' => 'by {{cast:nobody.uid}}']]]);

		$report = $this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->assertSame(
			['lib/Settings/example-sets/demo.json: app config "owner": cannot resolve {{cast:nobody.uid}}'],
			$this->lines($report['refusals'])
		);
		$this->assertArrayNotHasKey('owner', ($this->appValues['alpha'] ?? []));
	}

	public function testAnAppConfigWriteThatThrowsIsFailedAndDropped(): void {
		$this->appValues['alpha'] = ['flag' => '7'];
		$this->appTypes['alpha']  = ['flag' => 'int'];
		$this->app(app: 'alpha', fragment: ['appConfig' => [['key' => 'flag', 'value' => 'on']]]);

		$report = $this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->assertSame('failed', $report['appConfig']['alpha/flag']);
		$this->assertSame(['lib/Settings/example-sets/demo.json: app config "flag": the key flag is typed int'], $this->lines($report['dropped']));
	}

	private function counter(string $value, bool $atLeast = true): void {
		$this->app(app: 'alpha', fragment: ['appConfig' => [['key' => 'counter', 'value' => $value, 'type' => 'int', 'atLeast' => $atLeast]]]);
	}

	public function testARecordedLowerFloorIsRaisedAndRecorded(): void {
		$this->counter(value: '400');
		$this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->counter(value: '423');
		$report = $this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->assertSame('raised', $report['appConfig']['alpha/counter']);
		$this->assertSame('423', $this->appValues['alpha']['counter']);
		$this->assertSame('423', $this->record->read(set: 'demo')['appConfig']['alpha/counter']['new']);
	}

	public function testARecordedFloorAtLeastTheDeclaredOneIsKeptUntouched(): void {
		$this->counter(value: '423');
		$this->install(plan: $this->catalogue->gather(set: 'demo'));
		$this->appValues['alpha']['counter'] = '500';
		$before = $this->record->read(set: 'demo')['appConfig']['alpha/counter'];

		$this->counter(value: '400');
		$report = $this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->assertSame('kept', $report['appConfig']['alpha/counter']);
		$this->assertSame('500', $this->appValues['alpha']['counter']);
		$this->assertSame($before, $this->record->read(set: 'demo')['appConfig']['alpha/counter'], 'the record is not touched');
	}

	public function testARecordedPlainEntryAboveTheNewFloorIsKeptButLearnsTheFloor(): void {
		$this->counter(value: '402', atLeast: false);
		$this->install(plan: $this->catalogue->gather(set: 'demo'));
		$this->appValues['alpha']['counter'] = '450';

		$this->counter(value: '423');
		$report = $this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->assertSame('kept', $report['appConfig']['alpha/counter']);
		$this->assertSame('450', $this->appValues['alpha']['counter']);
		$entry = $this->record->read(set: 'demo')['appConfig']['alpha/counter'];
		$this->assertTrue($entry['atLeast']);
		$this->assertSame('423', $entry['new']);
	}

	private const KEY = 'pref_tour';

	public function testAPreferenceForAnAccountThatIsNoTextIsRefusedByTheCheck(): void {
		$this->app(app: 'alpha', fragment: ['userPreferences' => [['user' => '{{cast:sanne.address}}', 'key' => self::KEY, 'value' => '1']]]);

		$report = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame(
			['lib/Settings/example-sets/demo.json: user preference "'.self::KEY.'": cannot resolve {{cast:sanne.address}}'],
			$this->lines($report['refusals'])
		);
	}

	public function testARefreshFollowsAHeldPreferenceToItsNewValueAndKeepsTheRecord(): void {
		$this->app(app: 'alpha', fragment: ['userPreferences' => [['user' => '{{cast:esra.uid}}', 'key' => self::KEY, 'value' => '1.0']]]);
		$this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->app(app: 'alpha', fragment: ['userPreferences' => [['user' => '{{cast:esra.uid}}', 'key' => self::KEY, 'value' => '2.0']]]);
		$plan            = $this->catalogue->gather(set: 'demo');
		$plain           = $this->install(plan: $plan);
		$this->assertSame('1.0', $this->userValues['esra.demir']['alpha'][self::KEY], 'without a refresh the held value stays');
		$this->assertSame('kept', $plain['userPreferences']['alpha/esra.demir/'.self::KEY]);

		$plan['refresh'] = true;
		$report          = $this->install(plan: $plan);

		$this->assertSame('2.0', $this->userValues['esra.demir']['alpha'][self::KEY]);
		$entry = $this->record->read(set: 'demo')['userPreferences']['alpha/esra.demir/'.self::KEY];
		$this->assertSame('2.0', $entry['new'], 'the record holds what the refresh wrote');
		$this->assertTrue($report['ok'], (string) json_encode($report));
	}

	public function testAPreferenceChangedAfterTheInstallIsReportedLost(): void {
		$this->app(app: 'alpha', fragment: ['userPreferences' => [['user' => '{{cast:esra.uid}}', 'key' => self::KEY, 'value' => '1.0']]]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->install(plan: $plan);

		$this->userValues['esra.demir']['alpha'][self::KEY] = '9.9';
		$report = $this->install(plan: $plan);

		$this->assertSame(['user preference alpha/esra.demir/'.self::KEY], $report['lost'], (string) json_encode($report));
	}

	public function testAPreferenceWhoseValueNamesAnObjectThatWasNotWrittenIsDropped(): void {
		$this->app(app: 'alpha', fragment: [
			'objects'         => [$this->themeOwnedBySanne()],
			'userPreferences' => [['user' => '{{cast:esra.uid}}', 'key' => self::KEY, 'value' => '{{object:theme-1.id}}']],
		]);
		$this->store->userExists = static fn (string $uid): bool => false;

		$report = $this->install(plan: $this->catalogue->gather(set: 'demo'));

		$this->assertSame([], $report['refusals']);
		$this->assertSame('failed', $report['userPreferences']['alpha/esra.demir/'.self::KEY], (string) json_encode($report));
		$this->assertContains(
			'lib/Settings/example-sets/demo.json: user preference "'.self::KEY.'" for esra.demir: cannot resolve {{object:theme-1.id}}',
			$this->lines($report['dropped'])
		);
		$this->assertArrayNotHasKey(self::KEY, ($this->userValues['esra.demir']['alpha'] ?? []));
	}

	public function testACheckWithoutADayInAnUnknownTimeZoneStillRuns(): void {
		$cast             = $this->castFile();
		$cast['timezone'] = 'Mars/Olympus_Mons';
		$this->app(app: 'openregister', fragment: $cast);
		$this->app(app: 'alpha', fragment: ['appConfig' => [['key' => 'owner', 'value' => 'by {{cast:nobody.uid}}']]]);

		$report = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo')));

		$this->assertSame('Mars/Olympus_Mons', $this->catalogue->gather(set: 'demo')['timezone']);
		$this->assertSame(
			['lib/Settings/example-sets/demo.json: app config "owner": cannot resolve {{cast:nobody.uid}}'],
			$this->lines($report['refusals'])
		);
	}
}
