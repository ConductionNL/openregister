<?php

/**
 * Tests for the example-set commands, through the command: exit codes 0, 1
 * and 2, the password shown once, `--check`, `--adopt`, `OC_PASS`, remove and list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\ExampleSetInstallCommand;
use OCA\OpenRegister\Command\ExampleSetInstallServices;
use OCA\OpenRegister\Command\ExampleSetListCommand;
use OCA\OpenRegister\Command\ExampleSetListSources;
use OCA\OpenRegister\Command\ExampleSetRemoveCommand;
use OCA\OpenRegister\Tests\Unit\Service\ExampleSet\ExampleSetTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(\OCA\OpenRegister\Command\ExampleSetInstallCommand::class)]
#[CoversClass(\OCA\OpenRegister\Command\ExampleSetRemoveCommand::class)]
#[CoversClass(\OCA\OpenRegister\Command\ExampleSetListCommand::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProof::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRewriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsRemoval::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNewAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolveScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolvedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentOrdering::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ObjectCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RecordLedger::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RowInstallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\KeptObjectRewrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RewriteRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RewriteTally::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RewrittenObject::class)]
#[UsesClass(\OCA\OpenRegister\Event\ExampleSetInstalledEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Command\ExampleSetAdminBusy::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Command\ExampleSetInstallServices::class)]
#[UsesClass(\OCA\OpenRegister\Command\ExampleSetListSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Command\ExampleSetInstallExtras::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Command\ExampleSetReportPrinter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Command\Support\CommandOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryCompleteness::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLetGo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
class ExampleSetCommandsTest extends ExampleSetTestCase {
	protected function setUp(): void {
		parent::setUp();
		$this->store->offer(register: 'brp', schema: 'person');
		$this->app(
			app: 'openregister',
			fragment: $this->castFile(objects: [['key' => 'brp-sanne', 'register' => 'brp', 'schema' => 'person', 'data' => ['bsn' => '{{cast:sanne.bsn}}']]])
		);
		$this->app(app: 'alpha', fragment: ['after' => ['absent'], 'objects' => []]);
	}

	protected function tearDown(): void {
		putenv('OC_PASS');
		parent::tearDown();
	}

	private function install(): CommandTester {
		return new CommandTester(new ExampleSetInstallCommand(services: new ExampleSetInstallServices(catalogue: $this->catalogue, installer: $this->installer)));
	}

	public function testACompleteInstallExitsZeroAndShowsEachPasswordOnce(): void {
		$tester = $this->install();

		$this->assertSame(0, $tester->execute(['set' => 'demo']));
		$display = $tester->getDisplay();
		$this->assertStringContainsString('fragments from: openregister, alpha', $display);
		$this->assertStringContainsString('Skipped: absent is not enabled', $display);
		$this->assertStringContainsString('  sanne.devries: generated-1', $display);
		$this->assertStringContainsString('brp person: 1 declared, 1 created, 0 already there, 1 found afterwards', $display);

		$this->assertSame(0, $tester->execute(['set' => 'demo']));
		$this->assertStringNotContainsString('generated-', $tester->getDisplay());
		$this->assertStringContainsString('Account sanne.devries: already there', $tester->getDisplay());
	}

	/**
	 * `--refresh` goes over the objects the set holds and says how many it wrote and how many already held their values.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-rewrites-every-object-the-set-declares
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-writes-only-an-object-whose-values-differ
	 */
	public function testRefreshRewritesWhatTheSetHolds(): void {
		$tester = $this->install();
		$this->assertSame(0, $tester->execute(['set' => 'demo']));

		$this->assertSame(0, $tester->execute(['set' => 'demo', '--refresh' => true]));
		$this->assertStringContainsString('brp person: 1 declared, 0 created, 1 already there (0 refreshed, 1 unchanged), 1 found afterwards', $tester->getDisplay());
	}

	public function testAnUnknownSetExitsOne(): void {
		$tester = $this->install();

		$this->assertSame(1, $tester->execute(['set' => 'nope']));
		$this->assertStringContainsString('There is no example set "nope"', $tester->getDisplay());
	}

	public function testAForeignAccountExitsOneAndAdoptLetsItThrough(): void {
		$this->accounts->users['sanne.devries'] = ['displayName' => 'Sanne', 'email' => '', 'password' => 'theirs'];
		$tester = $this->install();

		$this->assertSame(1, $tester->execute(['set' => 'demo']));
		$this->assertStringContainsString('none of its accounts, groups or objects was written', $tester->getDisplay());
		$this->assertSame(0, $this->store->creates);

		$this->assertSame(0, $tester->execute(['set' => 'demo', '--adopt' => ['sanne.devries']]));
		$this->assertStringContainsString('Account sanne.devries: adopted', $tester->getDisplay());
	}

	public function testSomethingMissingExitsTwo(): void {
		$this->store->droppedFields['brp person'] = ['bsn'];
		$tester = $this->install();

		$this->assertSame(2, $tester->execute(['set' => 'demo']));
		$this->assertStringContainsString('Written but not kept: brp person openregister/brp-sanne: bsn', $tester->getDisplay());
	}

	public function testCheckWritesNothingAndExitsOneOnARefusal(): void {
		$tester = $this->install();
		$this->assertSame(0, $tester->execute(['set' => 'demo', '--check' => true]));
		$this->assertStringContainsString('brp person: 1 checked', $tester->getDisplay());

		$this->store->refusedFields['brp person'] = ['bsn'];
		$this->assertSame(1, $tester->execute(['set' => 'demo', '--check' => true]));
		$this->assertStringContainsString('Refused: openregister/lib/Settings/example-sets/demo.json: object "brp-sanne"', $tester->getDisplay());
		$this->assertSame(0, $this->store->creates);
		$this->assertSame(0, $this->accounts->userCreates);
	}

	public function testPasswordFromEnvIsUsedAndNeverPrinted(): void {
		putenv('OC_PASS=from-the-environment');
		$tester = $this->install();

		$this->assertSame(0, $tester->execute(['set' => 'demo', '--password-from-env' => true]));
		$this->assertSame('from-the-environment', $this->accounts->users['esra.demir']['password']);
		$this->assertStringNotContainsString('from-the-environment', $tester->getDisplay());
	}

	public function testPasswordFromAnEmptyEnvExitsOne(): void {
		putenv('OC_PASS');

		$this->assertSame(1, $this->install()->execute(['set' => 'demo', '--password-from-env' => true]));
		$this->assertSame(0, $this->accounts->userCreates);
	}

	public function testRemoveExitsZeroThenTwoWhenSomethingSticks(): void {
		$remove = new CommandTester(new ExampleSetRemoveCommand(remover: $this->remover));
		$this->assertSame(0, $remove->execute(['set' => 'demo']));
		$this->assertStringContainsString('not installed', $remove->getDisplay());

		$this->install()->execute(['set' => 'demo']);
		$this->store->undeletable = $this->store->ids(register: 'brp', schema: 'person');
		$this->assertSame(2, $remove->execute(['set' => 'demo']));
		$this->assertStringContainsString('Not removed: brp person openregister/brp-sanne', $remove->getDisplay());

		$this->store->undeletable = [];
		$this->assertSame(0, $remove->execute(['set' => 'demo']));
		$this->assertSame([], $this->config);
	}

	public function testListShowsTheSetsAndWhetherTheyAreInstalled(): void {
		$list = new CommandTester(new ExampleSetListCommand(sources: new ExampleSetListSources(catalogue: $this->catalogue, record: $this->record)));

		$this->assertSame(0, $list->execute([]));
		$this->assertStringContainsString('demo (not installed): alpha, openregister', $list->getDisplay());

		$this->install()->execute(['set' => 'demo']);
		$list->execute([]);
		$this->assertStringContainsString('demo (installed): alpha, openregister', $list->getDisplay());
	}
}
