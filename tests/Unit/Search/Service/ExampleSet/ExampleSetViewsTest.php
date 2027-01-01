<?php

/**
 * A fragment may declare saved views for the set's own accounts: checked
 * before anything is written, written once through the view service with
 * their alert, proved, and deleted on remove.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\ExampleSet;

use OCA\OpenRegister\Tests\Unit\Service\ExampleSet\ExampleSetTestCase;

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews;
use OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViewIds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViewIds::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProof::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewAudience::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewEdit::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewSeeding::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetMadeEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNewAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FilledRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentOrdering::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RecordLedger::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RowInstallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RowInstallStep::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\UserPreferenceKey::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape::class)]
#[UsesClass(\OCA\OpenRegister\Event\ExampleSetInstalledEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetActingAs::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetBackgroundRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViewOwner::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDeclaredPreference::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLetGo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
class ExampleSetViewsTest extends ExampleSetTestCase {
	protected function setUp(): void {
		parent::setUp();
		$this->app(app: 'openregister', fragment: $this->castFile());
	}

	/**
	 * A fragment with the given views.
	 *
	 * @param array<int, array<string, mixed>> $views The views.
	 *
	 * @return void
	 */
	private function withViews(array $views): void {
		$this->app(app: 'alpha', fragment: ['views' => $views]);
	}

	/**
	 * A saved search with a count alert, owned by the cast's employee.
	 *
	 * @return array<string, mixed>
	 */
	private function savedSearch(): array {
		return ['key' => 'zoek-lindelaan', 'data' => [
			'name'     => 'Lindelaan',
			'owner'    => '{{cast:esra.uid}}',
			'isPublic' => true,
			'query'    => ['filters' => [], 'search' => 'Lindelaan', 'sort' => null, 'scope' => 'source:search'],
			'alert'    => ['operator' => 'gte', 'threshold' => 12],
		]];
	}

	public function testASavedSearchIsWrittenOnceWithItsAlertAndRemoved(): void {
		$this->withViews([$this->savedSearch()]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->assertSame([], $this->savedViews, 'the check writes no view');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame(['alpha/zoek-lindelaan' => 'created'], $report['views']);
		$view = $this->savedViews[ExampleSetViewIds::uuidFor(app: 'alpha', key: 'zoek-lindelaan')];
		$this->assertSame('esra.demir', $view->getOwner());
		$this->assertTrue($view->getIsPublic());
		$this->assertSame('Lindelaan', $view->getQuery()['search']);
		$this->assertSame(['operator' => 'gte', 'threshold' => 12], $view->getAlert());

		$this->assertSame(['alpha/zoek-lindelaan' => 'kept'], $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['views']);
		$this->assertCount(1, $this->savedViews, 'a second install writes nothing');

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame(1, $removed['removed']['views']);
		$this->assertSame([], $this->savedViews);
	}

	/**
	 * A view can be shared with the set's own groups and accounts, as board
	 * DqFilterDelen draws Pieter's "Wacht op inwoner" shared with Woo en
	 * informatie (may use) and Anouk Bakker (may update).
	 *
	 * @return void
	 */
	public function testAViewIsWrittenWithItsShares(): void {
		$view = $this->savedSearch();
		$view['data']['sharedWith'] = [
			['group' => '{{cast:staff.gid}}', 'mode' => 'read'],
			['user' => '{{cast:sanne.uid}}', 'mode' => 'write'],
		];
		$this->withViews(views: [$view]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertSame(
			[['group' => 'demo-staff', 'mode' => 'read'], ['user' => 'sanne.devries', 'mode' => 'write']],
			$this->savedViews[ExampleSetViewIds::uuidFor(app: 'alpha', key: 'zoek-lindelaan')]->getSharedWith()
		);
	}//end testAViewIsWrittenWithItsShares()

	/**
	 * A user preference may quote a view the same fragment declares, as
	 * board DqFilterInMenu has Pieter's "Termijn deze week" in his menu: the
	 * check accepts the placeholder before the view exists, and the install
	 * writes the preference after the view, with its uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-preference-may-quote-a-view-of-its-fragment
	 */
	public function testAPreferenceQuotesAViewOfItsFragment(): void {
		$this->app(app: 'alpha', fragment: [
			'views'           => [$this->savedSearch()],
			'userPreferences' => [[
				'user'  => '{{cast:esra.uid}}',
				'key'   => 'pref_cn_saved_view_menu',
				'value' => '[{"id":"{{view:zoek-lindelaan.uuid}}","page":"Search","name":"Lindelaan"}]',
			]],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->assertSame([], $this->savedViews, 'the check writes no view');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame(
			'[{"id":"'.ExampleSetViewIds::uuidFor(app: 'alpha', key: 'zoek-lindelaan').'","page":"Search","name":"Lindelaan"}]',
			$this->userValues['esra.demir']['alpha']['pref_cn_saved_view_menu']
		);
	}//end testAPreferenceQuotesAViewOfItsFragment()

	/**
	 * A preference quoting a view the fragment does not declare refuses the set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-preference-may-quote-a-view-of-its-fragment
	 */
	public function testAPreferenceQuotingAnUnknownViewIsRefused(): void {
		$this->app(app: 'alpha', fragment: [
			'views'           => [$this->savedSearch()],
			'userPreferences' => [[
				'user'  => '{{cast:esra.uid}}',
				'key'   => 'pref_cn_saved_view_menu',
				'value' => '[{"id":"{{view:nope.uuid}}","page":"Search","name":"Nope"}]',
			]],
		]);

		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];
		$this->assertCount(1, $refusals);
		$this->assertStringContainsString('cannot resolve', $refusals[0]);
	}//end testAPreferenceQuotingAnUnknownViewIsRefused()

	/**
	 * A refresh updates a view where it is, so its uuid, and every link and menu entry that names it, stays.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public function testARefreshUpdatesAViewInPlace(): void {
		$this->withViews([$this->savedSearch()]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$before = array_keys($this->savedViews);

		$this->withViews([['key' => 'zoek-lindelaan', 'data' => ['name' => 'Lindelaan en Parkweg'] + $this->savedSearch()['data']]]);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: ($this->catalogue->gather(set: 'demo') + ['refresh' => true]), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame($before, array_keys($this->savedViews));
		$this->assertSame('Lindelaan en Parkweg', $this->savedViews[$before[0]]->getName());
	}//end testARefreshUpdatesAViewInPlace()

	/**
	 * A seeded view's uuid comes from its app and key, so a remove and a new install give it the same uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public function testAViewKeepsItsUuidAcrossARemove(): void {
		$this->withViews([$this->savedSearch()]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->remover->remove(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertSame([ExampleSetViewIds::uuidFor(app: 'alpha', key: 'zoek-lindelaan')], array_keys($this->savedViews));
	}//end testAViewKeepsItsUuidAcrossARemove()

	/**
	 * A view lands in its owner's active organisation, as a view the owner saved would, so the owner finds it (board
	 * DqFilterInMenu: Pieter's "Termijn deze week" opens applied from his menu); a refresh and a remove reach it there.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	public function testAViewIsWrittenInItsOwnersOrganisation(): void {
		$this->activeOrganisationOf['esra.demir'] = 'org-zuiddrecht';
		$this->withViews([$this->savedSearch()]);
		$plan = $this->catalogue->gather(set: 'demo');
		$uuid = ExampleSetViewIds::uuidFor(app: 'alpha', key: 'zoek-lindelaan');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame('org-zuiddrecht', $this->savedViews[$uuid]->getOrganisation());
		$this->assertNull($this->viewActor, 'the installing context is back afterwards');

		$this->withViews([['key' => 'zoek-lindelaan', 'data' => ['name' => 'Lindelaan en Parkweg'] + $this->savedSearch()['data']]]);
		$refresh = $this->installer->install(input: new ExampleSetInstallInput(plan: ($this->catalogue->gather(set: 'demo') + ['refresh' => true]), today: $this->today()));
		$this->assertTrue($refresh['ok'], (string) json_encode($refresh));
		$this->assertSame('Lindelaan en Parkweg', $this->savedViews[$uuid]->getName());

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame([], $this->savedViews);
	}//end testAViewIsWrittenInItsOwnersOrganisation()

	/**
	 * A view an earlier install stamped with the installing context's organisation is written again in its owner's
	 * on the next refresh, under the same uuid, so the links and menu entries that name it hold.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	public function testARefreshMovesAViewOfTheInstallingContextToItsOwnersOrganisation(): void {
		$this->withViews([$this->savedSearch()]);
		$plan = $this->catalogue->gather(set: 'demo');
		$uuid = ExampleSetViewIds::uuidFor(app: 'alpha', key: 'zoek-lindelaan');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame('org-default', $this->savedViews[$uuid]->getOrganisation());

		$this->activeOrganisationOf['esra.demir'] = 'org-zuiddrecht';
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: ($plan + ['refresh' => true]), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame([$uuid], array_keys($this->savedViews));
		$this->assertSame('org-zuiddrecht', $this->savedViews[$uuid]->getOrganisation());
		$this->assertSame(['operator' => 'gte', 'threshold' => 12], $this->savedViews[$uuid]->getAlert());
	}//end testARefreshMovesAViewOfTheInstallingContextToItsOwnersOrganisation()

	/**
	 * A remove deletes a view an earlier install left in the installing context's organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-the-views-a-set-wrote
	 */
	public function testARemoveDeletesAViewLeftInTheInstallingContext(): void {
		$this->withViews([$this->savedSearch()]);
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$this->activeOrganisationOf['esra.demir'] = 'org-zuiddrecht';

		$removed = $this->remover->remove(set: 'demo');

		$this->assertSame([], $removed['failed']);
		$this->assertSame([], $this->savedViews);
	}//end testARemoveDeletesAViewLeftInTheInstallingContext()

	/**
	 * Where the set may not act as an account, a view is written in the current context, as before.
	 *
	 * @return void
	 */
	public function testWithoutActingAsTheViewStaysInTheCurrentContext(): void {
		$this->viewsActAsOwner = false;
		$this->activeOrganisationOf['esra.demir'] = 'org-zuiddrecht';
		$this->withViews([$this->savedSearch()]);
		$plan = $this->catalogue->gather(set: 'demo');
		$uuid = ExampleSetViewIds::uuidFor(app: 'alpha', key: 'zoek-lindelaan');

		$this->assertTrue($this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['ok']);
		$this->assertSame('org-default', $this->savedViews[$uuid]->getOrganisation());
		$this->assertTrue($this->installer->install(input: new ExampleSetInstallInput(plan: ($plan + ['refresh' => true]), today: $this->today()))['ok']);
		$this->assertSame([$uuid], array_keys($this->savedViews), 'a refresh does not write the view again');
		$this->assertSame('org-default', $this->savedViews[$uuid]->getOrganisation());
	}//end testWithoutActingAsTheViewStaysInTheCurrentContext()

	public function testAViewThatDisappearedIsReportedMissing(): void {
		$this->withViews([$this->savedSearch()]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->savedViews = [];

		$this->assertContains('view alpha/zoek-lindelaan', $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['missing']);
	}

	/**
	 *
	 * @param array<string, mixed> $data   The view's fields.
	 * @param string               $reason A part of the refusal.
	 */
	#[DataProvider('refusedViews')]
	public function testACheckRefusesAFaultyViewAndWritesNothing(array $data, string $reason): void {
		$this->withViews([['key' => 'bad', 'data' => $data]]);

		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];

		$this->assertCount(1, $refusals);
		$this->assertStringContainsString('view "bad"', $refusals[0]);
		$this->assertStringContainsString($reason, $refusals[0]);
		$this->assertSame([], $this->savedViews);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedViews(): array {
		return [
			'no name'       => [['owner' => '{{cast:esra.uid}}'], 'needs a name'],
			'a stranger'    => [['name' => 'V', 'owner' => 'somebody.else'], 'owner "somebody.else"'],
			'another field' => [['name' => 'V', 'owner' => '{{cast:esra.uid}}', 'favoredBy' => []], 'field "favoredBy"'],
			'a bad query'   => [['name' => 'V', 'owner' => '{{cast:esra.uid}}', 'query' => 'Lindelaan'], 'query must be an object'],
			'shares not a list' => [['name' => 'V', 'owner' => '{{cast:esra.uid}}', 'sharedWith' => 'staff'], 'sharedWith must be a list'],
			'a share to a stranger' => [
				['name' => 'V', 'owner' => '{{cast:esra.uid}}', 'sharedWith' => [['user' => 'somebody.else', 'mode' => 'read']]],
				'share to "somebody.else"',
			],
			'a share without a target' => [
				['name' => 'V', 'owner' => '{{cast:esra.uid}}', 'sharedWith' => [['mode' => 'read']]],
				'a share names one user or one group',
			],
			'a share with a bad mode' => [
				['name' => 'V', 'owner' => '{{cast:esra.uid}}', 'sharedWith' => [['group' => 'demo-staff', 'mode' => 'admin']]],
				'mode "admin"',
			],
		];
	}
}//end class
