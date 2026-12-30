<?php

declare(strict_types=1);

/**
 * ExampleSetRunRecord unit tests
 *
 * The run record helper shapes an example-set run through its life: read from
 * its stored form, marked running, finished, failed and closed, and shown to a
 * caller. These tests lock each step's fields, so a background run keeps
 * recording what an administrator reads back.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunRecord;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the shaping of an example-set run record.
 */
class ExampleSetRunRecordTest extends TestCase {

	/**
	 * The helper under test.
	 *
	 * @var ExampleSetRunRecord
	 */
	private ExampleSetRunRecord $record;

	/**
	 * A fresh helper for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->record = new ExampleSetRunRecord();
	}//end setUp()

	/**
	 * A stored record is read back as its array; nothing stored, or something that is not an object, reads as null.
	 *
	 * @return void
	 */
	public function testParsedReadsOnlyAStoredObject(): void {
		$this->assertSame(['set' => 'demo', 'state' => 'queued'], $this->record->parsed(raw: '{"set":"demo","state":"queued"}'));
		$this->assertNull($this->record->parsed(raw: ''));
		$this->assertNull($this->record->parsed(raw: 'not json'));
		$this->assertNull($this->record->parsed(raw: '"just a string"'));
	}//end testParsedReadsOnlyAStoredObject()

	/**
	 * A running record drops the sealed run password and records when it started.
	 *
	 * @return void
	 */
	public function testRunningDropsThePasswordAndStampsTheStart(): void {
		$run = $this->record->running(run: ['set' => 'demo', 'state' => 'queued', 'password' => 'sealed'], now: 1700000000);

		$this->assertSame(['set' => 'demo', 'state' => 'running', 'startedAt' => 1700000000], $run);
	}//end testRunningDropsThePasswordAndStampsTheStart()

	/**
	 * An install is ok only when nothing was refused and the installer said ok.
	 *
	 * @return void
	 */
	public function testInstalledIsOkOnlyWithoutRefusalsAndWithTheInstallersOk(): void {
		$clean = ['refusals' => [], 'ok' => true];
		$this->assertTrue($this->record->installed(run: ['set' => 'demo'], result: $clean)['ok']);

		$refused = ['refusals' => ['schema taken'], 'ok' => true];
		$this->assertFalse($this->record->installed(run: ['set' => 'demo'], result: $refused)['ok']);

		$notOk = ['refusals' => [], 'ok' => false];
		$this->assertFalse($this->record->installed(run: ['set' => 'demo'], result: $notOk)['ok']);

		$silent = ['refusals' => []];
		$done   = $this->record->installed(run: ['set' => 'demo'], result: $silent);
		$this->assertFalse($done['ok']);
		$this->assertSame('done', $done['state']);
		$this->assertSame($silent, $done['result']);
	}//end testInstalledIsOkOnlyWithoutRefusalsAndWithTheInstallersOk()

	/**
	 * A finished record carries the state, the verdict and the result.
	 *
	 * @return void
	 */
	public function testFinishedCarriesTheResult(): void {
		$run = $this->record->finished(run: ['set' => 'demo', 'state' => 'running'], result: ['failed' => []], ok: true);

		$this->assertSame(['set' => 'demo', 'state' => 'done', 'ok' => true, 'result' => ['failed' => []]], $run);
	}//end testFinishedCarriesTheResult()

	/**
	 * A failed record says it failed, is not ok, and keeps the reason.
	 *
	 * @return void
	 */
	public function testFailedKeepsTheReason(): void {
		$run = $this->record->failed(run: ['set' => 'demo', 'state' => 'running'], message: 'disk full');

		$this->assertSame(['set' => 'demo', 'state' => 'failed', 'ok' => false, 'message' => 'disk full'], $run);
	}//end testFailedKeepsTheReason()

	/**
	 * A closed record carries when it finished and the memory the process used and was allowed.
	 *
	 * @return void
	 */
	public function testClosedRecordsTheFinishAndTheMemory(): void {
		$run = $this->record->closed(run: ['set' => 'demo', 'state' => 'done'], now: 1700000100);

		$this->assertSame('done', $run['state']);
		$this->assertSame(1700000100, $run['finishedAt']);
		$this->assertIsInt($run['peakMemory']);
		$this->assertGreaterThan(0, $run['peakMemory']);
		$this->assertSame((string) ini_get('memory_limit'), $run['memoryLimit']);
	}//end testClosedRecordsTheFinishAndTheMemory()

	/**
	 * A caller never sees a sealed password, only whether new passwords wait.
	 *
	 * @return void
	 */
	public function testForCallerHidesThePasswords(): void {
		$this->assertNull($this->record->forCaller(run: null));
		$this->assertSame(
			['set' => 'demo', 'passwordsWaiting' => true],
			$this->record->forCaller(run: ['set' => 'demo', 'passwords' => 'sealed', 'password' => 'sealed'])
		);
		$this->assertSame(['set' => 'demo', 'passwordsWaiting' => false], $this->record->forCaller(run: ['set' => 'demo']));
	}//end testForCallerHidesThePasswords()
}//end class
