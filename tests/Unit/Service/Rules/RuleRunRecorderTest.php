<?php

/**
 * The recorder: what a save writes, and what it refuses to break.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Service\Rules\RuleRunSubject;
use DateTime;
use OCA\OpenRegister\Db\RuleRun;
use OCA\OpenRegister\Db\RuleRunMapper;
use OCA\OpenRegister\Db\RuleRunSummary;
use OCA\OpenRegister\Db\RuleRunSummary\RuleEvaluation;
use OCA\OpenRegister\Db\RuleRunSummaryMapper;
use OCA\OpenRegister\Service\Rules\RuleRunRecorder;
use OCA\OpenRegister\Service\Rules\RuleRunStores;
use OCA\OpenRegister\Service\Rules\RuleTrace;
use OCA\OpenRegister\Service\Rules\RuleVocabulary;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Exercises the detail row, the switch that turns it off and the failure that
 * must never reach the save.
 *
 * @package OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class RuleRunRecorderTest extends TestCase {

	/**
	 * The run store of the last recorder built.
	 *
	 * @var RuleRunMapper&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $runMapper;

	/**
	 * How often the run rows were inserted together.
	 *
	 * @var integer
	 */
	private int $insertAllCalls = 0;

	/**
	 * Whether inserting the run rows together fails.
	 *
	 * @var boolean
	 */
	private bool $insertAllFails = false;

	/**
	 * The summary store of the last recorder built.
	 *
	 * @var RuleRunSummaryMapper&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $summaryMapper;

	/**
	 * Build a recorder over doubles, capturing what it wrote.
	 *
	 * @param string $logEnabled The configured value of the detail-log switch.
	 * @param array<int, RuleRun> $rows Captures the detail rows written.
	 * @param array<int, array<string, mixed>> $summaries Captures the summary calls.
	 * @param bool $summaryThrows Whether the summary store refuses the write.
	 * @param string|null $ontoFailsFor The rule whose write onto the batch read fails, if any.
	 *
	 * @return RuleRunRecorder The recorder.
	 */
	private function recorder(
		string $logEnabled,
		array &$rows,
		array &$summaries,
		bool $summaryThrows = false,
		?string $ontoFailsFor = null,
		?IDBConnection $db = null,
	): RuleRunRecorder {
		$runs = $this->createMock(RuleRunMapper::class);
		$this->runMapper = $runs;
		$runs->method('insert')->willReturnCallback(
			static function (RuleRun $run) use (&$rows): RuleRun {
				$rows[] = $run;
				return $run;
			}
		);
		$runs->method('insertAll')->willReturnCallback(
			function (array $batch) use (&$rows): void {
				if ($this->insertAllFails === true) {
					throw new RuntimeException('multi-row insert refused');
				}

				$this->insertAllCalls++;
				array_push($rows, ...$batch);
			}
		);

		$summaryMapper = $this->createMock(RuleRunSummaryMapper::class);
		$this->summaryMapper = $summaryMapper;
		$summaryMapper->method('recordOnto')->willReturnCallback(
			static function (?RuleRunSummary $known, RuleRun $run, RuleEvaluation $evaluation) use (&$summaries, $summaryThrows, $ontoFailsFor): RuleRunSummary {
				if ($summaryThrows === true || $run->getRuleId() === $ontoFailsFor) {
					throw new RuntimeException('the summary table is gone');
				}

				$summaries[] = ['ruleId' => $run->getRuleId(), 'verdict' => $evaluation->verdict, 'error' => $evaluation->error, 'known' => $known?->getId()];
				$summary = new RuleRunSummary();
				$summary->setId(($known?->getId() ?? 0) + 100);
				return $summary;
			}
		);
		$summaryMapper->method('record')->willReturnCallback(
			static function (RuleRun $run, RuleEvaluation $evaluation) use (&$summaries, $summaryThrows): RuleRunSummary {
				if ($summaryThrows === true) {
					throw new RuntimeException('the summary table is gone');
				}

				$summaries[] = ['ruleId' => $run->getRuleId(), 'verdict' => $evaluation->verdict, 'error' => $evaluation->error];
				return new RuleRunSummary();
			}
		);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($logEnabled): string {
				if ($key === RuleRunRecorder::CONFIG_ENABLED) {
					return $logEnabled;
				}

				return $default;
			}
		);

		return new RuleRunRecorder(
			stores: new RuleRunStores(runs: $runs, summaries: $summaryMapper, db: $db),
			userSession: $this->createMock(IUserSession::class),
			config: $config,
			logger: $this->createMock(LoggerInterface::class)
		);

	}//end recorder()

	/**
	 * A connection that records the transaction calls the recorder makes.
	 *
	 * @param list<string> $calls Filled with 'begin', 'commit' and 'rollBack' in order.
	 *
	 * @return IDBConnection The connection.
	 */
	private function savepoints(array &$calls): IDBConnection {
		$db = $this->createStub(IDBConnection::class);
		$db->method('beginTransaction')->willReturnCallback(static function () use (&$calls): void {
			$calls[] = 'begin';
		});
		$db->method('commit')->willReturnCallback(static function () use (&$calls): void {
			$calls[] = 'commit';
		});
		$db->method('rollBack')->willReturnCallback(static function () use (&$calls): void {
			$calls[] = 'rollBack';
		});

		return $db;
	}//end savepoints()

	/**
	 * Each log write runs in a savepoint of its own, so inside the save's
	 * transaction a failed write can be rolled back without the save.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testEachLogWriteRunsInASavepointOfItsOwn(): void {
		$rows = [];
		$summaries = [];
		$calls = [];

		$this->recorder(logEnabled: '', rows: $rows, summaries: $summaries, db: $this->savepoints(calls: $calls))->record(
			subject: new RuleRunSubject(ruleId: 'calculation:lead:score', schemaSlug: 'lead'),
			trace: RuleTrace::fired()
		);

		$this->assertCount(1, $summaries);
		$this->assertCount(1, $rows);
		$this->assertSame(['begin', 'commit', 'begin', 'commit'], $calls);

	}//end testEachLogWriteRunsInASavepointOfItsOwn()

	/**
	 * Two first saves of a schema race to insert the same rule's summary. The
	 * loser's unique violation is rolled back alone (on PostgreSQL it would
	 * otherwise abort the save's whole transaction) and its summary is written
	 * again, onto the row the winner inserted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testASummaryInsertThatLostTheRaceIsRolledBackAloneAndWrittenAgain(): void {
		$rows = [];
		$summaries = [];
		$calls = [];
		$this->recorder(logEnabled: 'false', rows: $rows, summaries: $summaries);
		$tries = 0;
		$this->summaryMapper = $this->createMock(RuleRunSummaryMapper::class);
		$this->summaryMapper->method('record')->willReturnCallback(
			static function (RuleRun $run) use (&$tries, &$summaries): RuleRunSummary {
				$tries++;
				if ($tries === 1) {
					throw new RuntimeException('duplicate key value violates unique constraint "or_rulesum_rule_idx"');
				}

				$summaries[] = ['ruleId' => $run->getRuleId()];
				return new RuleRunSummary();
			}
		);
		$recorder = new RuleRunRecorder(
			stores: new RuleRunStores(runs: $this->runMapper, summaries: $this->summaryMapper, db: $this->savepoints(calls: $calls)),
			userSession: $this->createMock(IUserSession::class),
			config: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => 'false']),
			logger: $this->createMock(LoggerInterface::class)
		);

		$recorder->record(subject: new RuleRunSubject(ruleId: 'calculation:lead:score', schemaSlug: 'lead'), trace: RuleTrace::fired());

		$this->assertSame(2, $tries);
		$this->assertSame([['ruleId' => 'calculation:lead:score']], $summaries);
		$this->assertSame(['begin', 'rollBack', 'begin', 'commit'], $calls);

	}//end testASummaryInsertThatLostTheRaceIsRolledBackAloneAndWrittenAgain()

	/**
	 * A run row the database refuses is rolled back alone and reported; the save goes on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testARefusedRunRowIsRolledBackAlone(): void {
		$rows = [];
		$summaries = [];
		$calls = [];
		$this->recorder(logEnabled: '', rows: $rows, summaries: $summaries);
		$this->runMapper = $this->createMock(RuleRunMapper::class);
		$this->runMapper->method('insert')->willThrowException(new RuntimeException('the run table is gone'));
		$recorder = new RuleRunRecorder(
			stores: new RuleRunStores(runs: $this->runMapper, summaries: $this->summaryMapper, db: $this->savepoints(calls: $calls)),
			userSession: $this->createMock(IUserSession::class),
			config: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '']),
			logger: $this->createMock(LoggerInterface::class)
		);

		$recorder->record(subject: new RuleRunSubject(ruleId: 'calculation:lead:score', schemaSlug: 'lead'), trace: RuleTrace::fired());

		$this->assertCount(1, $summaries);
		$this->assertSame(['begin', 'commit', 'begin', 'rollBack'], $calls);

	}//end testARefusedRunRowIsRolledBackAlone()

	/**
	 * A refusal writes the verdict, the operand and the value it read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-rule-that-did-not-fire-says-why
	 */
	public function testARefusalIsRecordedWithItsDecidingOperand(): void {
		$rows = [];
		$summaries = [];

		$this->recorder(logEnabled: '', rows: $rows, summaries: $summaries)->record(
			subject: new RuleRunSubject(ruleId: 'lifecycleCondition:bezwaar:sluiten', schemaSlug: 'bezwaar', objectUuid: 'uuid-1', registerSlug: 'zaken'),
			trace: new RuleTrace(
				verdict: RuleVocabulary::VERDICT_NO_MATCH,
				operand: 'bedrag',
				operandValue: '120'
			)
		);

		$this->assertCount(1, $rows);
		$this->assertSame(RuleVocabulary::VERDICT_NO_MATCH, $rows[0]->getVerdict());
		$this->assertSame('bedrag', $rows[0]->getOperand());
		$this->assertSame('120', $rows[0]->getOperandValue());
		$this->assertSame('uuid-1', $rows[0]->getObjectUuid());
		$this->assertSame('zaken', $rows[0]->getRegisterSlug());
		$this->assertCount(1, $summaries);

	}//end testARefusalIsRecordedWithItsDecidingOperand()

	/**
	 * With the detail log off, no row is written and the summary still is: the
	 * inventory keeps working on an instance that does not want the weight.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testSwitchingTheDetailLogOffKeepsTheSummary(): void {
		$rows = [];
		$summaries = [];

		$this->recorder(logEnabled: 'false', rows: $rows, summaries: $summaries)->record(
			subject: new RuleRunSubject(ruleId: 'calculation:bezwaar:uiterlijkeDatum', schemaSlug: 'bezwaar'),
			trace: RuleTrace::fired()
		);

		$this->assertSame([], $rows);
		$this->assertCount(1, $summaries);

	}//end testSwitchingTheDetailLogOffKeepsTheSummary()

	/**
	 * An error verdict hands its message to the summary, which is what keeps a
	 * last error readable after a thousand good runs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testAnErrorCarriesItsMessageIntoTheSummary(): void {
		$rows = [];
		$summaries = [];

		$this->recorder(logEnabled: '', rows: $rows, summaries: $summaries)->record(
			subject: new RuleRunSubject(ruleId: 'calculation:bezwaar:uiterlijkeDatum', schemaSlug: 'bezwaar'),
			trace: RuleTrace::errored(message: 'Unknown property "ontvangstdatum".')
		);

		$this->assertSame('Unknown property "ontvangstdatum".', $summaries[0]['error']);
		$this->assertSame(RuleVocabulary::VERDICT_ERROR, $rows[0]->getVerdict());

	}//end testAnErrorCarriesItsMessageIntoTheSummary()

	/**
	 * A log store that refuses the write costs the explanation and nothing
	 * else. The recorder sits inside the save pipeline, so a throw here would
	 * be a save that failed because its own audit of itself failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testAFailingLogStoreNeverReachesTheSave(): void {
		$rows = [];
		$summaries = [];

		$this->recorder(
			logEnabled: '',
			rows: $rows,
			summaries: $summaries,
			summaryThrows: true
		)->record(
			subject: new RuleRunSubject(ruleId: 'calculation:bezwaar:uiterlijkeDatum', schemaSlug: 'bezwaar'),
			trace: RuleTrace::fired()
		);

		$this->assertSame([], $summaries);
		$this->assertCount(1, $rows);

	}//end testAFailingLogStoreNeverReachesTheSave()

	/**
	 * The moment the caller names is the moment that is recorded.
	 *
	 * THIS TEST EXISTS BECAUSE THE BUG DID. Renaming this parameter left the
	 * body reading the old name, so the argument was silently ignored and every
	 * row carried "now" instead. Every other test here passes no moment, so all
	 * of them stayed green while the one thing a caller can control about a log
	 * row stopped working.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testTheRecordedMomentIsTheOneTheCallerNamed(): void {
		$rows = [];
		$summaries = [];
		$moment = new DateTime('2026-03-04 05:06:07');

		$this->recorder(logEnabled: '', rows: $rows, summaries: $summaries)->record(
			subject: new RuleRunSubject(ruleId: 'calculation:bezwaar:uiterlijkeDatum', schemaSlug: 'bezwaar'),
			trace: RuleTrace::fired(),
			moment: $moment
		);

		$this->assertSame(
			'2026-03-04 05:06:07',
			$rows[0]->getCreated()->format('Y-m-d H:i:s')
		);

	}//end testTheRecordedMomentIsTheOneTheCallerNamed()

	/**
	 * The retention period falls back to the default for anything that is not
	 * a count of days, rather than to zero, which would prune everything.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testAnUnreadableRetentionPeriodFallsBackToTheDefault(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				if ($key === RuleRunRecorder::CONFIG_RETENTION_DAYS) {
					return 'zeven';
				}

				return $default;
			}
		);

		$recorder = new RuleRunRecorder(
			stores: new RuleRunStores(runs: $this->createMock(RuleRunMapper::class), summaries: $this->createMock(RuleRunSummaryMapper::class)),
			userSession: $this->createMock(IUserSession::class),
			config: $config,
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame(RuleRunRecorder::DEFAULT_RETENTION_DAYS, $recorder->retentionDays());

	}//end testAnUnreadableRetentionPeriodFallsBackToTheDefault()
	/**
	 * One save's evaluations, batched: one summary read, then each written in order exactly as record() writes it.
	 *
	 * @return void
	 */
	public function testABatchReadsTheSummariesOnceAndWritesEveryEvaluationInOrder(): void {
		$rows = [];
		$summaries = [];
		$recorder = $this->recorder(logEnabled: '', rows: $rows, summaries: $summaries);
		$stored = new RuleRunSummary();
		$stored->setId(5);
		$this->summaryMapper->expects($this->once())->method('findByRules')
			->with(['calculation:zaak:a', 'calculation:zaak:b'])
			->willReturn(['calculation:zaak:b' => $stored]);
		$this->summaryMapper->expects($this->never())->method('record');

		$recorder->beginBatch();
		$recorder->record(new RuleRunSubject(ruleId: 'calculation:zaak:a', schemaSlug: 'zaak', objectUuid: 'u1'), new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$recorder->record(new RuleRunSubject(ruleId: 'calculation:zaak:b', schemaSlug: 'zaak', objectUuid: 'u1'), new RuleTrace(verdict: RuleVocabulary::VERDICT_ERROR, message: 'boom'));
		$this->assertSame([], $rows, 'nothing is written while the batch is open');
		$recorder->endBatch();

		$this->assertSame(['calculation:zaak:a', 'calculation:zaak:b'], array_map(static fn (RuleRun $r): string => $r->getRuleId(), $rows));
		$this->assertSame(1, $this->insertAllCalls, 'the run rows go in together');
		$this->assertSame(RuleVocabulary::VERDICT_ERROR, $rows[1]->getVerdict());
		$this->assertSame('boom', $rows[1]->getMessage());
		$this->assertSame([null, 5], array_column($summaries, 'known'));
		$this->assertSame('boom', $summaries[1]['error']);
	}//end testABatchReadsTheSummariesOnceAndWritesEveryEvaluationInOrder()

	/**
	 * A nested batch writes only when the outermost one closes.
	 *
	 * @return void
	 */
	public function testOnlyTheOutermostBatchWrites(): void {
		$rows = [];
		$summaries = [];
		$recorder = $this->recorder(logEnabled: '', rows: $rows, summaries: $summaries);
		$this->summaryMapper->method('findByRules')->willReturn([]);

		$recorder->beginBatch();
		$recorder->beginBatch();
		$recorder->record(new RuleRunSubject(ruleId: 'r1', schemaSlug: 'zaak'), new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$recorder->endBatch();
		$this->assertSame([], $rows);
		$recorder->endBatch();
		$this->assertCount(1, $rows);

		// Outside a batch record() writes at once again; a stray endBatch() is harmless.
		$recorder->endBatch();
		$recorder->record(new RuleRunSubject(ruleId: 'r2', schemaSlug: 'zaak'), new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$this->assertCount(2, $rows);
	}//end testOnlyTheOutermostBatchWrites()

	/**
	 * When the summaries cannot be read at once, each evaluation is recorded as record() does it.
	 *
	 * @return void
	 */
	public function testAFailedBatchReadFallsBackToOneReadPerRule(): void {
		$rows = [];
		$summaries = [];
		$recorder = $this->recorder(logEnabled: '', rows: $rows, summaries: $summaries);
		$this->summaryMapper->method('findByRules')->willThrowException(new RuntimeException('no IN today'));
		$this->summaryMapper->expects($this->never())->method('recordOnto');

		$recorder->beginBatch();
		$recorder->record(new RuleRunSubject(ruleId: 'r1', schemaSlug: 'zaak'), new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$recorder->record(new RuleRunSubject(ruleId: 'r2', schemaSlug: 'zaak'), new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$recorder->endBatch();

		$this->assertCount(2, $rows);
		$this->assertSame(['r1', 'r2'], array_column($summaries, 'ruleId'));
	}//end testAFailedBatchReadFallsBackToOneReadPerRule()

	/**
	 * When a summary cannot be written onto the batch read, the rest of the
	 * batch reads and writes its summaries per rule.
	 *
	 * @return void
	 */
	public function testAFailedSummaryWriteSendsTheRestOfTheBatchPerRule(): void {
		$rows = [];
		$summaries = [];
		$recorder = $this->recorder(logEnabled: '', rows: $rows, summaries: $summaries, ontoFailsFor: 'r1');
		$this->summaryMapper->method('findByRules')->willReturn([]);

		$recorder->beginBatch();
		$recorder->record(new RuleRunSubject(ruleId: 'r1', schemaSlug: 'zaak'), new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$recorder->record(new RuleRunSubject(ruleId: 'r2', schemaSlug: 'zaak'), new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$recorder->endBatch();

		$this->assertCount(2, $rows);
		// r1 is written again per rule (another save may have inserted its summary first), and so is r2.
		$this->assertSame(['r1', 'r2'], array_column($summaries, 'ruleId'));
		$this->assertArrayNotHasKey('known', $summaries[1], 'r2 was written per rule, not onto the batch read');
	}//end testAFailedSummaryWriteSendsTheRestOfTheBatchPerRule()

	/**
	 * When the rows cannot go in together, each is inserted on its own, as record() does.
	 *
	 * @return void
	 */
	public function testAFailedMultiRowInsertFallsBackToOneInsertPerRow(): void {
		$rows = [];
		$summaries = [];
		$this->insertAllFails = true;
		$recorder = $this->recorder(logEnabled: '', rows: $rows, summaries: $summaries);
		$this->summaryMapper->method('findByRules')->willReturn([]);
		$this->runMapper->expects($this->exactly(2))->method('insert');

		$recorder->beginBatch();
		$recorder->record(new RuleRunSubject(ruleId: 'r1', schemaSlug: 'zaak'), new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$recorder->record(new RuleRunSubject(ruleId: 'r2', schemaSlug: 'zaak'), new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$recorder->endBatch();

		$this->assertSame(['r1', 'r2'], array_map(static fn (RuleRun $r): string => $r->getRuleId(), $rows));
	}//end testAFailedMultiRowInsertFallsBackToOneInsertPerRow()

	/**
	 * With the detail log off a batch writes summaries only.
	 *
	 * @return void
	 */
	public function testABatchWithTheDetailLogOffWritesNoRows(): void {
		$rows = [];
		$summaries = [];
		$recorder = $this->recorder(logEnabled: 'off', rows: $rows, summaries: $summaries);
		$this->summaryMapper->method('findByRules')->willReturn([]);
		$this->runMapper->expects($this->never())->method('insertAll');

		$recorder->beginBatch();
		$recorder->record(new RuleRunSubject(ruleId: 'r1', schemaSlug: 'zaak'), new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$recorder->endBatch();

		$this->assertSame([], $rows);
		$this->assertCount(1, $summaries);
	}//end testABatchWithTheDetailLogOffWritesNoRows()

}//end class
