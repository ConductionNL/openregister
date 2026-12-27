<?php

/**
 * The four states, the preserved local addition and the conflict that waits.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts;
use OCA\OpenRegister\Service\ShippedBaseline\DescriptorRevisions;
use OCA\OpenRegister\Service\ShippedBaseline\DivergenceComparator;
use OCA\OpenRegister\Service\ShippedBaseline\GuardedDescriptorMerge;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuthorizationDecision;
use PHPUnit\Framework\TestCase;

/**
 * Verifies REQ-LCA-003: apply upstream, preserve local, report both.
 */
class GuardedDescriptorMergeTest extends TestCase {

	/**
	 * The subject under test.
	 *
	 * @var GuardedDescriptorMerge
	 */
	private GuardedDescriptorMerge $merge;

	/**
	 * The comparator, used directly for the state table.
	 *
	 * @var DivergenceComparator
	 */
	private DivergenceComparator $comparator;

	/**
	 * Build the collaborators; none of them touches a database.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$parts = new DescriptorParts();
		$this->comparator = new DivergenceComparator(parts: $parts);
		$this->merge = new GuardedDescriptorMerge(parts: $parts, comparator: $this->comparator);
	}//end setUp()

	/**
	 * What an app shipped two releases ago.
	 *
	 * @return array<string, mixed> The baseline.
	 */
	private function shipped(): array {
		return [
			'properties' => [
				'zaaknummer' => ['type' => 'string', 'title' => 'Zaaknummer'],
				'toelichting' => ['type' => 'string', 'title' => 'Toelichting', 'maxLength' => 500],
			],
			'required' => ['zaaknummer'],
		];
	}//end shipped()

	/**
	 * Each of the four states gets its own name.
	 *
	 * @return void
	 */
	public function testTheFourStates(): void {
		$baseline = $this->shipped();

		$live = $baseline;
		$live['properties']['toelichting']['maxLength'] = 2000;
		$live['properties']['wijk'] = ['type' => 'string', 'title' => 'Wijk'];

		$incoming = $baseline;
		$incoming['properties']['zaaknummer']['title'] = 'Zaak-ID';
		$incoming['properties']['toelichting']['maxLength'] = 1000;

		$states = $this->comparator->states(descriptors: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertSame(
			DivergenceComparator::UNCHANGED,
			$states['properties.zaaknummer.type'],
			'a part nobody touched is unchanged'
		);
		$this->assertSame(
			DivergenceComparator::UPSTREAM,
			$states['properties.zaaknummer.title'],
			'a part only the app moved is upstream'
		);
		$this->assertSame(
			DivergenceComparator::LOCAL,
			$states['properties.wijk.title'],
			'a part only the instance added is local'
		);
		$this->assertSame(
			DivergenceComparator::BOTH,
			$states['properties.toelichting.maxLength'],
			'a part both moved, differently, is a conflict'
		);
	}//end testTheFourStates()

	/**
	 * 🔴 The scenario the row opens with: the extra field survives the release.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-an-upgrade-never-silently-discards-a-local-change-req-lca-003
	 */
	public function testTheExtraFieldSurvivesTheRelease(): void {
		$baseline = $this->shipped();

		$live = $baseline;
		$live['properties']['wijk'] = ['type' => 'string', 'title' => 'Wijk'];

		$incoming = $baseline;
		$incoming['properties']['zaaknummer']['title'] = 'Zaak-ID';

		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertArrayHasKey(
			'wijk',
			$result['merged']['properties'],
			'the property the municipality added must still be there after the upgrade'
		);
		$this->assertSame(
			'Zaak-ID',
			$result['merged']['properties']['zaaknummer']['title'],
			'and the upstream change must be applied'
		);
		$this->assertSame([], $result['conflicts'], 'nothing here needed a person');
	}//end testTheExtraFieldSurvivesTheRelease()

	/**
	 * 🔴 A part changed on both sides keeps its local value and is reported.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-an-upgrade-never-silently-discards-a-local-change-req-lca-003
	 */
	public function testAPartChangedOnBothSidesWaitsForAPerson(): void {
		$baseline = $this->shipped();

		$live = $baseline;
		$live['properties']['toelichting']['maxLength'] = 2000;

		$incoming = $baseline;
		$incoming['properties']['toelichting']['maxLength'] = 1000;

		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertSame(
			2000,
			$result['merged']['properties']['toelichting']['maxLength'],
			'the local definition is kept: an unattended upgrade must never choose'
		);
		$this->assertCount(1, $result['conflicts'], 'and the conflict is reported');
		$this->assertSame('properties.toelichting.maxLength', $result['conflicts'][0]['path']);
		$this->assertSame(1000, $result['conflicts'][0]['shipped'], 'the report names both definitions');
		$this->assertSame(2000, $result['conflicts'][0]['live']);
	}//end testAPartChangedOnBothSidesWaitsForAPerson()

	/**
	 * A conflict moves only on an explicit decision for that part.
	 *
	 * @return void
	 */
	public function testAConflictMovesOnlyOnAnExplicitDecision(): void {
		$baseline = $this->shipped();

		$live = $baseline;
		$live['properties']['toelichting']['maxLength'] = 2000;

		$incoming = $baseline;
		$incoming['properties']['toelichting']['maxLength'] = 1000;

		$result = $this->merge->mergeRevisions(
			revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming),
			decisions: ['properties.toelichting.maxLength']
		);

		$this->assertSame(
			1000,
			$result['merged']['properties']['toelichting']['maxLength'],
			'the decided part takes the shipped definition'
		);
		$this->assertSame([], $result['conflicts'], 'and it is no longer reported as waiting');
	}//end testAConflictMovesOnlyOnAnExplicitDecision()

	/**
	 * A decision for one part does not move another.
	 *
	 * @return void
	 */
	public function testADecisionIsPerPart(): void {
		$baseline = $this->shipped();

		$live = $baseline;
		$live['properties']['toelichting']['maxLength'] = 2000;
		$live['properties']['zaaknummer']['title'] = 'Ons kenmerk';

		$incoming = $baseline;
		$incoming['properties']['toelichting']['maxLength'] = 1000;
		$incoming['properties']['zaaknummer']['title'] = 'Zaak-ID';

		$result = $this->merge->mergeRevisions(
			revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming),
			decisions: ['properties.toelichting.maxLength']
		);

		$this->assertSame(
			'Ons kenmerk',
			$result['merged']['properties']['zaaknummer']['title'],
			'the part nobody decided about keeps its local value'
		);
		$this->assertCount(1, $result['conflicts'], 'and is still reported');
	}//end testADecisionIsPerPart()

	/**
	 * An upstream removal of an untouched part is applied.
	 *
	 * @return void
	 */
	public function testAnUpstreamRemovalOfAnUntouchedPartIsApplied(): void {
		$baseline = $this->shipped();
		$live = $baseline;

		$incoming = $baseline;
		unset($incoming['properties']['toelichting']);

		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertArrayNotHasKey(
			'toelichting',
			$result['merged']['properties'],
			'the app removed it and nobody locally disagreed'
		);
	}//end testAnUpstreamRemovalOfAnUntouchedPartIsApplied()

	/**
	 * 🔴 An upstream removal of a LOCALLY CHANGED part is a conflict, not a
	 * deletion.
	 *
	 * @return void
	 */
	public function testAnUpstreamRemovalOfALocallyChangedPartIsAConflict(): void {
		$baseline = $this->shipped();

		$live = $baseline;
		$live['properties']['toelichting']['maxLength'] = 4000;

		$incoming = $baseline;
		unset($incoming['properties']['toelichting']);

		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertSame(
			4000,
			$result['merged']['properties']['toelichting']['maxLength'],
			'a part somebody locally changed is not deleted by an upgrade without a decision'
		);
		$this->assertNotSame([], $result['conflicts'], 'and the removal is reported as a conflict');
	}//end testAnUpstreamRemovalOfALocallyChangedPartIsAConflict()

	/**
	 * Both sides moving to the same value is nobody disagreeing.
	 *
	 * @return void
	 */
	public function testBothSidesMovingToTheSameValueIsNotAConflict(): void {
		$baseline = $this->shipped();

		$live = $baseline;
		$live['properties']['toelichting']['maxLength'] = 1000;

		$incoming = $baseline;
		$incoming['properties']['toelichting']['maxLength'] = 1000;

		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertSame([], $result['conflicts'], 'there is nothing to resolve');
		$this->assertSame(1000, $result['merged']['properties']['toelichting']['maxLength']);
	}//end testBothSidesMovingToTheSameValueIsNotAConflict()

	/**
	 * The new baseline follows what was applied, and not what was preserved
	 * (D-5): two upgrades later the report still names the version the part
	 * diverged from.
	 *
	 * @return void
	 */
	public function testTheBaselineMovesOnlyForWhatWasApplied(): void {
		$baseline = $this->shipped();

		$live = $baseline;
		$live['properties']['toelichting']['maxLength'] = 2000;

		$incoming = $baseline;
		$incoming['properties']['zaaknummer']['title'] = 'Zaak-ID';
		$incoming['properties']['toelichting']['maxLength'] = 1000;

		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertSame(
			'Zaak-ID',
			$result['baseline']['properties']['zaaknummer']['title'],
			'the baseline records the new shipped definition for the part that was applied'
		);
		$this->assertSame(
			500,
			$result['baseline']['properties']['toelichting']['maxLength'],
			'and still names what the conflicting part was shipped as, not what either side now holds'
		);
	}//end testTheBaselineMovesOnlyForWhatWasApplied()

	/**
	 * An untouched instance reports nothing.
	 *
	 * @return void
	 */
	public function testAnUntouchedInstanceReportsNothing(): void {
		$baseline = $this->shipped();

		$this->assertSame(
			[],
			$this->comparator->report(baseline: $baseline, live: $baseline),
			'every part unchanged reports nothing, rather than reporting everything as fine'
		);
	}//end testAnUntouchedInstanceReportsNothing()

	/**
	 * Two local edits are both listed.
	 *
	 * @return void
	 */
	public function testTwoLocalEditsAreBothListed(): void {
		$baseline = $this->shipped();

		$live = $baseline;
		$live['properties']['toelichting']['maxLength'] = 2000;
		$live['properties']['wijk'] = ['type' => 'string', 'title' => 'Wijk'];

		$report = $this->comparator->report(baseline: $baseline, live: $live);
		$paths = array_column($report, 'path');

		$this->assertContains('properties.toelichting.maxLength', $paths);
		$this->assertContains('properties.wijk.title', $paths);
	}//end testTwoLocalEditsAreBothListed()

	/**
	 * 🔴 An absent baseline is not an empty one.
	 *
	 * @return void
	 */
	public function testAnAbsentBaselineIsNotAnEmptyOne(): void {
		$this->assertFalse($this->comparator->hasBaseline(baseline: null), 'null means nobody ever recorded one');
		$this->assertFalse($this->comparator->hasBaseline(baseline: []), 'and neither does an empty one');
		$this->assertTrue($this->comparator->hasBaseline(baseline: ['properties' => []]));
	}//end testAnAbsentBaselineIsNotAnEmptyOne()

	/**
	 * `required` is a set: reordering it is not a change.
	 *
	 * @return void
	 */
	public function testReorderingARequiredListIsNotAChange(): void {
		$baseline = ['required' => ['a', 'b', 'c']];
		$live = ['required' => ['c', 'a', 'b']];

		$this->assertSame(
			[],
			$this->comparator->report(baseline: $baseline, live: $live),
			'a set with the same members in another order is the same set'
		);
	}//end testReorderingARequiredListIsNotAChange()

	/**
	 * Adding a member to `required` IS a change.
	 *
	 * The mirror of the test above: a comparison that normalised everything
	 * away would pass that one and fail this one.
	 *
	 * @return void
	 */
	public function testAddingARequiredMemberIsAChange(): void {
		$baseline = ['required' => ['a', 'b']];
		$live = ['required' => ['a', 'b', 'c']];

		$this->assertCount(
			1,
			$this->comparator->report(baseline: $baseline, live: $live),
			'a member the instance added to required is a local change'
		);
	}//end testAddingARequiredMemberIsAChange()

	/**
	 * The portaliq 0.96.0 to 0.97.0 upgrade, as the instance held it.
	 *
	 * @return array{baseline: array<string, mixed>, live: array<string, mixed>, incoming: array<string, mixed>}
	 */
	private function portaliqUpgrade(): array {
		return [
			// 0.96.0 shipped read only.
			'baseline' => ['authorization' => ['read' => ['authenticated']]],
			// The instance carried an export rule the file never shipped.
			'live' => ['authorization' => ['read' => ['authenticated'], 'export' => ['authenticated']]],
			// 0.97.0 closes both to the staff group.
			'incoming' => ['authorization' => ['read' => ['portaliq-medewerkers'], 'export' => ['portaliq-medewerkers']]],
		];
	}//end portaliqUpgrade()

	/**
	 * 🔴 AN AUTHORIZATION BLOCK IS NEVER MERGED KEY BY KEY.
	 *
	 * Per key, the upgrade took `read` from the app and kept `export` from the
	 * instance: staff-only reading, export for every signed-in account. That
	 * policy was written by nobody. The block settles whole: both sides moved
	 * it, so the instance's block stands and ONE conflict names the block.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
	 */
	public function testAnAuthorizationBlockIsNeverMergedKeyByKey(): void {
		$case = $this->portaliqUpgrade();
		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $case['baseline'], live: $case['live'], incoming: $case['incoming']));

		$this->assertEquals(
			['read' => ['authenticated'], 'export' => ['authenticated']],
			$result['merged']['authorization'],
			'the block is the instance\'s, whole, never read from one side and export from the other'
		);
		$this->assertSame(['authorization'], array_column($result['conflicts'], 'path'));
		$this->assertEquals(
			['read' => ['portaliq-medewerkers'], 'export' => ['portaliq-medewerkers']],
			$result['conflicts'][0]['shipped']
		);
		$this->assertSame(['read' => ['authenticated']], $result['baseline']['authorization'], 'the baseline stays, so the conflict is found again');
	}//end testAnAuthorizationBlockIsNeverMergedKeyByKey()

	/**
	 * A decision on the block root takes the shipped policy whole, and says it replaced a local one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
	 */
	public function testADecisionOnTheBlockTakesTheShippedPolicyWhole(): void {
		$case = $this->portaliqUpgrade();
		$result = $this->merge->mergeRevisions(
			revisions: new DescriptorRevisions(baseline: $case['baseline'], live: $case['live'], incoming: $case['incoming']),
			decisions: ['authorization']
		);

		$this->assertEquals($case['incoming']['authorization'], $result['merged']['authorization']);
		$this->assertSame([], $result['conflicts']);
		$this->assertSame(['authorization'], $result['replacedLocal']);
		$this->assertEquals($case['incoming']['authorization'], $result['baseline']['authorization']);
	}//end testADecisionOnTheBlockTakesTheShippedPolicyWhole()

	/**
	 * A key the app dropped from a block it changed alone is dropped too: the block is the app's.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
	 */
	public function testAnUpstreamOnlyBlockChangeIsTakenWhole(): void {
		$block = ['read' => ['authenticated'], 'export' => ['authenticated']];
		$result = $this->merge->mergeRevisions(
			revisions: new DescriptorRevisions(baseline: ['authorization' => $block], live: ['authorization' => $block], incoming: ['authorization' => ['read' => ['staff']]])
		);

		$this->assertSame(['read' => ['staff']], $result['merged']['authorization']);
		$this->assertSame([], $result['conflicts']);
		$this->assertSame([], $result['replacedLocal']);
	}//end testAnUpstreamOnlyBlockChangeIsTakenWhole()

	/**
	 * A property's authorization is its own block, settled apart from the schema's.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
	 */
	public function testAPropertyAuthorizationIsItsOwnBlock(): void {
		$property = static fn (array $auth): array => ['properties' => ['bsn' => ['type' => 'string', 'authorization' => $auth]]];

		$result = $this->merge->mergeRevisions(
			revisions: new DescriptorRevisions(baseline: $property(['read' => ['a']]), live: $property(['read' => ['a'], 'update' => ['b']]), incoming: $property(['read' => ['c'], 'update' => ['c']]))
		);

		$this->assertEquals(['read' => ['a'], 'update' => ['b']], $result['merged']['properties']['bsn']['authorization']);
		$this->assertSame(['properties.bsn.authorization'], array_column($result['conflicts'], 'path'));
		$this->assertSame('string', $result['merged']['properties']['bsn']['type']);
	}//end testAPropertyAuthorizationIsItsOwnBlock()

	/**
	 * Under an administrator's decision, a local block the shipped definition does not declare is kept, not dropped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
	 */
	public function testADecisionKeepsALocalBlockTheShippedDefinitionLacks(): void {
		$parts = new DescriptorParts();
		$decision = new ShippedAuthorizationDecision();
		$merge = new GuardedDescriptorMerge(parts: $parts, comparator: new DivergenceComparator(parts: $parts), decision: $decision);
		$local = ['read' => ['staff'], 'update' => ['staff']];

		$result = $decision->run(
			via: 'import',
			operation: static fn (): array => $merge->mergeRevisions(
				revisions: new DescriptorRevisions(baseline: ['title' => 'T'], live: ['title' => 'T', 'authorization' => $local], incoming: ['title' => 'T2'])
			)
		);

		$this->assertSame('T2', $result['merged']['title']);
		$this->assertEquals($local, $result['merged']['authorization']);
		$this->assertSame([], $result['replacedLocal']);
	}//end testADecisionKeepsALocalBlockTheShippedDefinitionLacks()

	/**
	 * 🔴 An ordered list keeps its order through the merge.
	 *
	 * A classification scale's `levels` rank from low to high. Sorted, the
	 * default clearance `intern` admitted `beperkt_openbaar`, `confidentieel`
	 * and `geheim` and refused `openbaar` (dossiq informatieobject, 6 Dec).
	 *
	 * @return void
	 */
	public function testAnOrderedListKeepsItsOrderThroughTheMerge(): void {
		$levels = ['openbaar', 'beperkt_openbaar', 'intern', 'zaakvertrouwelijk', 'geheim'];
		$baseline = $this->shipped();
		$live = $baseline;
		$incoming = $baseline;
		$incoming['configuration']['x-openregister-classification']['levels'] = $levels;
		$incoming['properties']['zaaknummer']['enum'] = ['z', 'a'];

		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertSame($levels, $result['merged']['configuration']['x-openregister-classification']['levels']);
		$this->assertSame(['z', 'a'], $result['merged']['properties']['zaaknummer']['enum']);
		$this->assertSame($levels, $result['baseline']['configuration']['x-openregister-classification']['levels']);
	}//end testAnOrderedListKeepsItsOrderThroughTheMerge()

	/**
	 * A list an earlier import stored sorted gets the app's order back.
	 *
	 * The comparison reads both as the same, so the part is settled and the
	 * app's copy is written.
	 *
	 * @return void
	 */
	public function testAListStoredSortedGetsTheAppsOrderBack(): void {
		$levels = ['openbaar', 'intern', 'geheim'];
		$sorted = ['geheim', 'intern', 'openbaar'];
		$baseline = $this->shipped();
		$baseline['configuration']['x-openregister-classification']['levels'] = $sorted;
		$live = $baseline;
		$incoming = $baseline;
		$incoming['configuration']['x-openregister-classification']['levels'] = $levels;

		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertSame($levels, $result['merged']['configuration']['x-openregister-classification']['levels']);
		$this->assertSame([], $result['conflicts']);
	}//end testAListStoredSortedGetsTheAppsOrderBack()

	/**
	 * The destruction-list schema imported at 1.0.0 (no authorization) takes the
	 * authorization 1.1.0 ships: the instance's empty block (`getAuthorization() ?? []`)
	 * is no local change against a baseline that has none.
	 *
	 * @spec openspec/specs/schema-import/spec.md#scenario-an-empty-block-is-no-local-change
	 *
	 * @return void
	 */
	public function testAnEmptyLiveAuthorizationTakesTheShippedBlockOnUpgrade(): void {
		$descriptor = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/destruction_list_register.json'), true);
		$schema = $descriptor['components']['schemas']['destructionList'];
		$incoming = ['properties' => $schema['properties'], 'required' => $schema['required'], 'authorization' => $schema['authorization']];
		$baseline = ['properties' => $schema['properties'], 'required' => $schema['required']];
		$live = $baseline + ['authorization' => []];

		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertSame([], $result['conflicts']);
		foreach (['read', 'create', 'update', 'delete'] as $action) {
			$this->assertEqualsCanonicalizing(['archivaris', 'admin'], $result['merged']['authorization'][$action], $action);
		}
	}//end testAnEmptyLiveAuthorizationTakesTheShippedBlockOnUpgrade()

	/**
	 * A block the instance itself filled in is still its own: only an EMPTY one equals absence.
	 *
	 * @return void
	 */
	public function testALocalAuthorizationAgainstAnAbsentBaselineStaysLocal(): void {
		$baseline = $this->shipped();
		$live = $baseline + ['authorization' => ['read' => ['medewerkers']]];
		$incoming = $baseline + ['authorization' => ['read' => ['admin']]];

		$result = $this->merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertSame(['medewerkers'], $result['merged']['authorization']['read']);
	}//end testALocalAuthorizationAgainstAnAbsentBaselineStaysLocal()

	/**
	 * Spec scenario: the administrator's decision ends with the import, finished or thrown; a later unattended import keeps local authorization again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md#scenario-the-decision-ends-with-the-import
	 */
	public function testTheDecisionEndsWithTheImport(): void {
		$parts = new DescriptorParts();
		$decision = new ShippedAuthorizationDecision();
		$merge = new GuardedDescriptorMerge(parts: $parts, comparator: new DivergenceComparator(parts: $parts), decision: $decision);
		$case = $this->portaliqUpgrade();
		$upgrade = static fn (): array => $merge->mergeRevisions(
			revisions: new DescriptorRevisions(baseline: $case['baseline'], live: $case['live'], incoming: $case['incoming'])
		);

		$reimport = $decision->run(via: 'occ openregister:descriptors:list --import', operation: $upgrade);
		$this->assertEquals($case['incoming']['authorization'], $reimport['merged']['authorization'], 'inside the re-import the shipped block is taken');

		$after = $upgrade();
		$this->assertEquals($case['live']['authorization'], $after['merged']['authorization'], 'after it finished, an unattended import keeps local authorization');
		$this->assertSame(['authorization'], array_column($after['conflicts'], 'path'));

		try {
			$decision->run(
				via: 'occ openregister:descriptors:list --import',
				operation: static function (): never {
					throw new \RuntimeException('import failed half-way');
				}
			);
			$this->fail('the failing re-import must throw');
		} catch (\RuntimeException $e) {
			$this->assertSame('import failed half-way', $e->getMessage());
		}

		$this->assertNull($decision->via(), 'a thrown re-import leaves no decision behind');
		$this->assertEquals($case['live']['authorization'], $upgrade()['merged']['authorization'], 'after it threw, an unattended import keeps local authorization');
	}//end testTheDecisionEndsWithTheImport()
}//end class
