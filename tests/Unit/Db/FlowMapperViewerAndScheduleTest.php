<?php

/**
 * FlowMapper: which flows a viewer is shown, scheduled flows, and the single-row reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The viewer filter (applyViewer through findAllFlows), findScheduled, findByUuid,
 * findDeclared and findWithRetentionOverride.
 */
#[CoversClass(\OCA\OpenRegister\Db\FlowMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowShares::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowViewer::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ReleasedArguments::class)]
final class FlowMapperViewerAndScheduleTest extends TestCase {
	use RecordsQueries;

	/**
	 * The listing statement for a selection.
	 *
	 * @param FlowSelection $selection The selection.
	 *
	 * @return string
	 */
	private function listed(FlowSelection $selection): string {
		(new FlowMapper($this->recordingDb()))->findAllFlows($selection, new ListQuery(limit: 100, offset: 0));

		return $this->sql(count($this->queries) - 1);
	}//end listed()

	public function testAViewerSeesOwnFlowsAndFlowsSharedWithThemTheirGroupsOrEveryone(): void {
		$sql = $this->listed(new FlowSelection(viewer: new FlowViewer(uid: 'anna', groupIds: ['team', ''], seesUnowned: false)));

		$this->assertStringEndsWith(
			'andWhere(orX(like(shared_users, :p0), like(shared_groups, :p1), like(shared_groups, :p2), eq(owner, :p3))) executeQuery()',
			$sql
		);
		$this->assertSame(['%,anna,%', '%,team,%', '%,authenticated,%', 'anna'], $this->boundValues());
	}//end testAViewerSeesOwnFlowsAndFlowsSharedWithThemTheirGroupsOrEveryone()

	public function testAViewerWhoSeesUnownedFlowsAlsoGetsFlowsWithoutAnOwner(): void {
		$sql = $this->listed(new FlowSelection(viewer: new FlowViewer(uid: 'root', groupIds: [], seesUnowned: true)));

		$this->assertStringEndsWith(
			'andWhere(orX(like(shared_users, :p0), like(shared_groups, :p1), eq(owner, :p2), isNull(owner), eq(owner, :p3))) executeQuery()',
			$sql
		);
		$this->assertSame('', $this->bound(':p3'));
	}//end testAViewerWhoSeesUnownedFlowsAlsoGetsFlowsWithoutAnOwner()

	public function testAViewerWithoutAUserOrUnownedRightSeesNothing(): void {
		$this->assertStringEndsWith('andWhere(1 = 0) executeQuery()', $this->listed(new FlowSelection(viewer: new FlowViewer(uid: '', groupIds: ['team'], seesUnowned: false))));
	}//end testAViewerWithoutAUserOrUnownedRightSeesNothing()

	public function testSharedOnlyListsFlowsSharedWithTheViewerThatTheyDoNotOwn(): void {
		$sql = $this->listed(new FlowSelection(viewer: new FlowViewer(uid: 'anna', groupIds: [], seesUnowned: true), sharedOnly: true));

		$this->assertStringEndsWith(
			'andWhere(orX(like(shared_users, :p0), like(shared_groups, :p1))) andWhere(neq(owner, :p2)) executeQuery()',
			$sql
		);
		$this->assertStringNotContainsString('isNull(owner)', $sql, 'unowned flows are nobody\'s share');
		$this->assertStringEndsWith(
			'andWhere(1 = 0) executeQuery()',
			$this->listed(new FlowSelection(viewer: new FlowViewer(uid: '', groupIds: [], seesUnowned: true), sharedOnly: true))
		);
	}//end testSharedOnlyListsFlowsSharedWithTheViewerThatTheyDoNotOwn()

	public function testAUidIsEscapedBeforeTheShareMatch(): void {
		$this->listed(new FlowSelection(viewer: new FlowViewer(uid: 'an_na%', groupIds: [], seesUnowned: false)));

		$this->assertSame('%,an\_na\%,%', $this->bound(':p0'));
	}//end testAUidIsEscapedBeforeTheShareMatch()

	public function testScheduledFlowsAreEnabledScheduleTriggersWithACronOptionallyOfOneOrganisation(): void {
		$mapper = new FlowMapper($this->recordingDb());
		$mapper->findScheduled();
		$mapper->findScheduled('');
		$mapper->findScheduled('org-1');

		$base = 'select(*) from(openregister_flows) where(eq(trigger, :p%d)) andWhere(eq(enabled, :p%d)) andWhere(isNotNull(cron)) andWhere(neq(cron, :p%d))';
		$this->assertSame(sprintf($base, 0, 1, 2).' executeQuery()', $this->sql(0));
		$this->assertSame(sprintf($base, 3, 4, 5).' executeQuery()', $this->sql(1), 'an empty organisation filters nothing');
		$this->assertSame(sprintf($base, 6, 7, 8).' andWhere(eq(organisation, :p9)) executeQuery()', $this->sql(2));
		$this->assertSame([Flow::TRIGGER_SCHEDULE, true, '', Flow::TRIGGER_SCHEDULE, true, '', Flow::TRIGGER_SCHEDULE, true, '', 'org-1'], $this->boundValues());
	}//end testScheduledFlowsAreEnabledScheduleTriggersWithACronOptionallyOfOneOrganisation()

	public function testSingleRowReadsAndRetentionOverrides(): void {
		$this->results = [[['id' => 3]], [['id' => 4], ['id' => 9]], [], [['id' => 5]], []];
		$mapper = new FlowMapper($this->recordingDb());

		$this->assertSame(3, $mapper->findByUuid('flow-1')->getId());
		$this->assertSame(4, $mapper->findDeclared('intake', 'zaak')?->getId(), 'the first declared, by id');
		$this->assertNull($mapper->findDeclared('intake', 'melding'));
		$this->assertCount(1, $mapper->findWithRetentionOverride());

		$this->assertSame('select(*) from(openregister_flows) where(eq(uuid, :p0)) executeQuery()', $this->sql(0));
		$this->assertSame('select(*) from(openregister_flows) where(eq(name, :p1)) andWhere(eq(trigger_schema, :p2)) orderBy(id, ASC) setMaxResults(1) executeQuery()', $this->sql(1));
		$this->assertSame('select(*) from(openregister_flows) where(isNotNull(retention_days)) andWhere(gt(retention_days, :p5)) executeQuery()', $this->sql(3));
		$this->assertSame(0, $this->bound(':p5'));

		$this->expectException(DoesNotExistException::class);
		$mapper->findByUuid('flow-2');
	}//end testSingleRowReadsAndRetentionOverrides()
}//end class
