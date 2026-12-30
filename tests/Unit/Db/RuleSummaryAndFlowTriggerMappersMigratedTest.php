<?php

/**
 * The rule run summary and flow trigger mappers against their migrated tables.
 *
 * Both mappers were only reached through mocked query builders. These tests run
 * their queries as SQL on `openregister_rule_summaries` and
 * `openregister_flow_triggers`: a rule's summary started, throttled, rewritten
 * on a new verdict and kept with its last error; the summaries holding an error
 * newest first; a flow's triggers replaced as a set, read per schema and per
 * event and table, and deleted.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\Flow\FlowTriggerSet;
use OCA\OpenRegister\Db\FlowTriggerMapper;
use OCA\OpenRegister\Db\RuleRun;
use OCA\OpenRegister\Db\RuleRunSummary;
use OCA\OpenRegister\Db\RuleRunSummary\RuleEvaluation;
use OCA\OpenRegister\Db\RuleRunSummaryMapper;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\RuleRunSummaryMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowTriggerMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\RuleRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\RuleRunSummary::class)]
#[UsesClass(\OCA\OpenRegister\Db\RuleRunSummary\RuleEvaluation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowTriggerSet::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RuleSummaryAndFlowTriggerMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			['openregister_rule_summaries', 'openregister_flow_triggers']
		);
	}//end setUp()

	/**
	 * A run of the given rule on the given schema.
	 *
	 * @param string $rule   The rule id.
	 * @param string $schema The schema slug.
	 *
	 * @return RuleRun
	 */
	private static function ruleRun(string $rule, string $schema='zaak'): RuleRun {
		$run = new RuleRun();
		$run->setRuleId($rule);
		$run->setSchemaSlug($schema);
		return $run;
	}//end run()

	/**
	 * The first run starts a summary; a same verdict within the throttle is not written, after it or on a new verdict it is.
	 *
	 * @return void
	 */
	public function testRecordStartsThrottlesAndRewrites(): void {
		$mapper = new RuleRunSummaryMapper(db: $this->database->idbConnection());
		$start  = new DateTime('2026-01-01 10:00:00');

		$first = $mapper->record(run: self::ruleRun('rule-1'), evaluation: new RuleEvaluation('pass', $start));
		self::assertNotNull($first->getId());
		self::assertSame('pass', $mapper->findByRule(ruleId: 'rule-1')->getLastVerdict());

		$soon = new DateTime('2026-01-01 10:00:30');
		$mapper->record(run: self::ruleRun('rule-1'), evaluation: new RuleEvaluation('pass', $soon));
		self::assertSame('10:00:00', $mapper->findByRule(ruleId: 'rule-1')->getLastRun()->format('H:i:s'));

		$later = new DateTime('2026-01-01 10:01:00');
		$mapper->record(run: self::ruleRun('rule-1'), evaluation: new RuleEvaluation('pass', $later));
		self::assertSame('10:01:00', $mapper->findByRule(ruleId: 'rule-1')->getLastRun()->format('H:i:s'));

		$flip = new DateTime('2026-01-01 10:01:10');
		$mapper->record(run: self::ruleRun('rule-1', 'besluit'), evaluation: new RuleEvaluation('fail', $flip));
		$stored = $mapper->findByRule(ruleId: 'rule-1');
		self::assertSame('fail', $stored->getLastVerdict());
		self::assertSame('besluit', $stored->getSchemaSlug());
		self::assertNull($stored->getLastError());
		self::assertNull($mapper->findByRule(ruleId: 'rule-9'));
	}//end testRecordStartsThrottlesAndRewrites()

	/**
	 * An error is always written and kept until another error; error holders list newest error first, capped at least one.
	 *
	 * @return void
	 */
	public function testErrorsAreKeptAndListed(): void {
		$mapper = new RuleRunSummaryMapper(db: $this->database->idbConnection());
		$mapper->record(run: self::ruleRun('rule-1'), evaluation: new RuleEvaluation('error', new DateTime('2026-01-01 10:00:00'), 'boom'));
		$mapper->record(run: self::ruleRun('rule-1'), evaluation: new RuleEvaluation('error', new DateTime('2026-01-01 10:00:05'), 'boom again'));
		$mapper->record(run: self::ruleRun('rule-2'), evaluation: new RuleEvaluation('error', new DateTime('2026-01-02 10:00:00'), 'late'));
		$mapper->record(run: self::ruleRun('rule-3'), evaluation: new RuleEvaluation('pass', new DateTime('2026-01-03 10:00:00'), ''));
		$mapper->record(run: self::ruleRun('rule-1'), evaluation: new RuleEvaluation('pass', new DateTime('2026-01-04 10:00:00')));

		$one = $mapper->findByRule(ruleId: 'rule-1');
		self::assertSame('pass', $one->getLastVerdict());
		self::assertSame('boom again', $one->getLastError());
		self::assertSame('2026-01-01 10:00:05', $one->getLastErrorAt()->format('Y-m-d H:i:s'));
		self::assertNull($mapper->findByRule(ruleId: 'rule-3')->getLastError());

		$rules = static fn (array $rows): array => array_map(static fn (RuleRunSummary $row): string => (string) $row->getRuleId(), $rows);
		self::assertSame(['rule-2', 'rule-1'], $rules($mapper->findHoldingAnError()));
		self::assertSame(['rule-2'], $rules($mapper->findHoldingAnError(limit: 0)));
	}//end testErrorsAreKeptAndListed()

	/**
	 * A schema's summaries come back keyed by rule id.
	 *
	 * @return void
	 */
	public function testFindBySchemaKeysByRule(): void {
		$mapper = new RuleRunSummaryMapper(db: $this->database->idbConnection());
		$moment = new DateTime('2026-01-01');
		foreach ([['rule-1', 'zaak'], ['rule-2', 'zaak'], ['rule-3', 'besluit']] as [$rule, $schema]) {
			$mapper->record(run: self::ruleRun($rule, $schema), evaluation: new RuleEvaluation('pass', $moment));
		}

		$keyed = $mapper->findBySchema(schemaSlug: 'zaak');
		ksort($keyed);
		self::assertSame(['rule-1', 'rule-2'], array_keys($keyed));
		self::assertSame('rule-2', $keyed['rule-2']->getRuleId());
		self::assertSame([], $mapper->findBySchema(schemaSlug: 'none'));
	}//end testFindBySchemaKeysByRule()

	/**
	 * Replacing a flow's triggers drops its old rows only; reads per schema, per event and table, and the represented flows.
	 *
	 * @return void
	 */
	public function testTriggersReplacedAndRead(): void {
		$mapper = new FlowTriggerMapper(db: $this->database->idbConnection());
		$old    = [['event' => 'created', 'register' => 'r1', 'schema' => 'zaak']];
		self::assertSame(1, $mapper->replaceFor(set: new FlowTriggerSet('flow-a', $old, true)));

		$triggers = [
			['event' => 'updated', 'register' => 'r1', 'schema' => 'zaak'],
			['event' => 'deleted', 'register' => 'r1', 'schema' => 'zaak'],
			['event' => 'updated', 'register' => 'r2', 'schema' => 'besluit'],
		];
		self::assertSame(3, $mapper->replaceFor(set: new FlowTriggerSet('flow-a', $triggers, true)));
		$mapper->replaceFor(set: new FlowTriggerSet('flow-b', [['event' => 'updated', 'register' => 'r1', 'schema' => 'zaak']], false));
		$mapper->replaceFor(set: new FlowTriggerSet('flow-c', [['event' => 'updated', 'register' => 'r1', 'schema' => 'zaak']], true));

		self::assertSame(
			[
				['flow_uuid' => 'flow-a', 'event' => 'deleted', 'register' => 'r1', 'enabled' => true],
				['flow_uuid' => 'flow-a', 'event' => 'updated', 'register' => 'r1', 'enabled' => true],
				['flow_uuid' => 'flow-b', 'event' => 'updated', 'register' => 'r1', 'enabled' => false],
				['flow_uuid' => 'flow-c', 'event' => 'updated', 'register' => 'r1', 'enabled' => true],
			],
			$mapper->findBySchema(schemaSlug: 'zaak')
		);

		$subscribed = $mapper->flowUuidsSubscribedTo(event: 'updated', table: new RegisterSchemaRef('r1', 'zaak'));
		sort($subscribed);
		self::assertSame(['flow-a', 'flow-c'], $subscribed);
		self::assertSame([], $mapper->flowUuidsSubscribedTo(event: 'created', table: new RegisterSchemaRef('r1', 'zaak')));
		self::assertSame(['flow-a'], $mapper->flowUuidsSubscribedTo(event: 'updated', table: new RegisterSchemaRef('r2', 'besluit')));

		$represented = $mapper->representedFlowUuids();
		sort($represented);
		self::assertSame(['flow-a', 'flow-b', 'flow-c'], $represented);

		self::assertSame(3, $mapper->deleteFor(flowUuid: 'flow-a'));
		self::assertSame(0, $mapper->deleteFor(flowUuid: 'flow-a'));
		self::assertSame(['flow-b', 'flow-c'], array_column($mapper->findBySchema(schemaSlug: 'zaak'), 'flow_uuid'));
	}//end testTriggersReplacedAndRead()
}//end class
