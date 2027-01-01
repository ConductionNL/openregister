<?php

/**
 * A set an administrator marks for a daily refresh is refreshed once a day, so
 * everything it dates against "today" (notes, read states, inspections,
 * deadlines) follows the day it is viewed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\BackgroundJob\JobRuntime;
use OCA\OpenRegister\BackgroundJob\ExampleSetDailyRefreshJob;
use OCA\OpenRegister\Command\ExampleSetInstallCommand;
use OCA\OpenRegister\Command\ExampleSetInstallExtras;
use OCA\OpenRegister\Command\ExampleSetInstallServices;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDailyRefresh;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Tester\CommandTester;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDailyRefresh::class)]
#[CoversClass(\OCA\OpenRegister\BackgroundJob\ExampleSetDailyRefreshJob::class)]
#[CoversClass(\OCA\OpenRegister\Command\ExampleSetInstallCommand::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLock::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetParties::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProof::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRewriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetActingAs::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetBackgroundRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProofPlace::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\CastOrganisationsRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastOrganisations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCheckRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerSetup::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerWriters::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetKeptObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNewAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolveScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolvedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentOrdering::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\KeptObjectRewrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ObjectCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RecordLedger::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RewriteRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RewriteTally::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RewrittenObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RowInstallRun::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\JobRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Event\ExampleSetInstalledEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Command\ExampleSetAdminBusy::class)]
#[UsesClass(\OCA\OpenRegister\Command\ExampleSetInstallExtras::class)]
#[UsesClass(\OCA\OpenRegister\Command\ExampleSetInstallServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryCompleteness::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLetGo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
class ExampleSetDailyRefreshTest extends ExampleSetTestCase {
	/** @var array<string, string> OpenRegister's own app config for the marks. */
	private array $marks = [];

	/**
	 * A case dated "today" in a set.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store->offer(register: 'cases', schema: 'case');
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['objects' => [
			['key' => 'case-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Inspectie', 'scheduledAt' => '{{date:0}}']],
		]]);
	}

	/**
	 * The daily refresh over the harness's catalogue and installer.
	 *
	 * @return ExampleSetDailyRefresh
	 */
	private function daily(): ExampleSetDailyRefresh {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => ($this->marks[$key] ?? $default));
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->marks[$key] = $value;
			return true;
		});

		return new ExampleSetDailyRefresh(appConfig: $config, catalogue: $this->catalogue, installer: $this->installer, record: $this->record);
	}//end daily()

	/**
	 * A marked, installed set is refreshed against the day of the run; an unmarked one is left alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-be-refreshed-every-day
	 */
	public function testAMarkedSetIsRefreshedAgainstTheDayOfTheRun(): void {
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$daily = $this->daily();
		$id    = $this->store->ids(register: 'cases', schema: 'case')[0];

		$this->assertSame([], $daily->run(today: $this->today()->modify('+1 day')), 'nothing is marked');
		$this->assertSame('2026-10-13', $this->store->row(ref: new ObjectRef(register: 'cases', schema: 'case', id: $id))['scheduledAt']);

		$daily->mark(set: 'demo', daily: true);
		$this->assertSame(['demo'], $daily->sets());
		$report = $daily->run(today: $this->today()->modify('+1 day'));

		$this->assertTrue($report['demo']['ok'], (string) json_encode($report));
		$this->assertSame('2026-10-14', $this->store->row(ref: new ObjectRef(register: 'cases', schema: 'case', id: $id))['scheduledAt']);

		$daily->mark(set: 'demo', daily: false);
		$this->assertSame([], $daily->sets());
	}//end testAMarkedSetIsRefreshedAgainstTheDayOfTheRun()

	/**
	 * A member the set added and an admin removed since stays removed after the daily refresh.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function testTheRefreshDoesNotGiveBackAMembershipAnAdminRemoved(): void {
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$withMembers = array_filter($this->accounts->groups, static fn (array $members): bool => $members !== []);
		$this->assertNotSame([], $withMembers, 'the set adds members');
		$gid = (string) array_key_first($withMembers);
		$uid = (string) $withMembers[$gid][0];
		$this->accounts->removeFromGroup(gid: $gid, uid: $uid);
		$users = $this->accounts->userCreates;

		$daily = $this->daily();
		$daily->mark(set: 'demo', daily: true);
		$report = $daily->run(today: $this->today()->modify('+1 day'));

		$this->assertSame([], $report['demo']['refusals'], (string) json_encode($report));
		$this->assertFalse($this->accounts->inGroup(gid: $gid, uid: $uid), 'the removed member stays removed');
		$this->assertSame(['membership ' . $gid . ' / ' . $uid], $report['demo']['missing'], 'the refresh reports it, it does not redo it');
		$this->assertSame($users, $this->accounts->userCreates, 'no account is made by a refresh');
	}//end testTheRefreshDoesNotGiveBackAMembershipAnAdminRemoved()

	/**
	 * A marked set that is not installed (removed since) is skipped, never installed by the job.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-be-refreshed-every-day
	 */
	public function testAMarkedSetThatIsNotInstalledIsSkipped(): void {
		$daily = $this->daily();
		$daily->mark(set: 'demo', daily: true);

		$this->assertSame(['demo' => ['ok' => false, 'skipped' => 'not installed']], $daily->run(today: $this->today()));
		$this->assertSame([], $this->store->ids(register: 'cases', schema: 'case'));
	}//end testAMarkedSetThatIsNotInstalledIsSkipped()

	/**
	 * A marked set whose record holds only prerequisites (an imported register and a created organisation, left by a
	 * refused install) is skipped as not installed, the answer example-set:list gives, and is never installed by the job.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-set-refused-install-not-installed/specs/example-sets/spec.md#requirement-only-a-set-that-wrote-its-own-data-reads-as-installed
	 */
	public function testAMarkedSetHoldingOnlyPrerequisitesIsSkippedAsNotInstalled(): void {
		$this->record->write(set: 'demo', record: ['registers' => ['cases' => ['job-1']], 'organisations' => ['org-1']]);
		$daily = $this->daily();
		$daily->mark(set: 'demo', daily: true);

		$this->assertSame(['demo' => ['ok' => false, 'skipped' => 'not installed']], $daily->run(today: $this->today()));
		$this->assertSame([], $this->store->ids(register: 'cases', schema: 'case'));
	}//end testAMarkedSetHoldingOnlyPrerequisitesIsSkippedAsNotInstalled()

	/**
	 * `--daily` marks the set while it installs; `--no-daily` takes the mark away.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-be-refreshed-every-day
	 */
	public function testTheInstallCommandMarksAndUnmarksTheSet(): void {
		$daily   = $this->daily();
		$command = new CommandTester(new ExampleSetInstallCommand(services: new ExampleSetInstallServices(catalogue: $this->catalogue, installer: $this->installer), extras: new ExampleSetInstallExtras(daily: $daily)));

		$command->execute(['set' => 'demo', '--refresh' => true, '--daily' => true]);
		$this->assertSame(['demo'], $daily->sets());
		$this->assertStringContainsString('Daily refresh: demo', $command->getDisplay());

		$command->execute(['set' => 'demo', '--check' => true, '--no-daily' => true]);
		$this->assertSame([], $daily->sets());
		$this->assertStringContainsString('Daily refresh: none', $command->getDisplay());
	}//end testTheInstallCommandMarksAndUnmarksTheSet()

	/**
	 * The job runs the daily refresh and logs each set, a failing one as a warning.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-be-refreshed-every-day
	 */
	public function testTheJobRefreshesAndLogsEachSet(): void {
		$daily = $this->createMock(ExampleSetDailyRefresh::class);
		$daily->expects($this->once())->method('run')->willReturn(['demo' => ['ok' => true], 'other' => ['ok' => false, 'skipped' => 'not installed']]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info');
		$logger->expects($this->once())->method('warning');
		$job = new ExampleSetDailyRefreshJob(runtime: new JobRuntime(time: $this->createMock(ITimeFactory::class), logger: $logger), daily: $daily);

		$method = new \ReflectionMethod($job, 'run');
		$method->invoke($job, null);
	}//end testTheJobRefreshesAndLogsEachSet()
}//end class
