<?php

/**
 * AdministeredValidationRunLogTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Rules\AdministeredValidationRunLog}:
 * a warning or refusal of an administered validation becomes one rule-run row,
 * nothing is recorded without a schema slug or validation key, and a failing
 * recorder is logged, never thrown.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rules\AdministeredValidationRunLog;
use OCA\OpenRegister\Service\Rules\RuleDescriptor;
use OCA\OpenRegister\Service\Rules\RuleRunRecorder;
use OCA\OpenRegister\Service\Rules\RuleRunSubject;
use OCA\OpenRegister\Service\Rules\RuleTrace;
use OCA\OpenRegister\Service\Rules\ValidatedWrite;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Run rows of administered-validation verdicts.
 */
final class AdministeredValidationRunLogTest extends TestCase {

	/** @var RuleRunRecorder&MockObject */
	private RuleRunRecorder $recorder;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private AdministeredValidationRunLog $log;

	/**
	 * Recorded runs as [subject, trace].
	 *
	 * @var list<array{RuleRunSubject, RuleTrace}>
	 */
	private array $runs = [];

	/**
	 * Build the log over a recorder that keeps what it is given.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->recorder = $this->createMock(RuleRunRecorder::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->recorder->method('record')->willReturnCallback(
			function (RuleRunSubject $subject, RuleTrace $trace): void {
				$this->runs[] = [$subject, $trace];
			}
		);
		$this->log = new AdministeredValidationRunLog($this->recorder, $this->logger);
	}//end setUp()

	/**
	 * A warning and a refusal each record one row naming the rule, schema, object and register.
	 *
	 * @return void
	 */
	public function testWarningAndRefusalRecordOneRowEach(): void {
		$this->log->recordWarning(write: $this->write(slug: 'zaak'), entry: ['validation' => 'einddatum-na-start']);
		$this->log->recordRefusal(write: $this->write(slug: 'zaak'), entry: ['validation' => 'bsn-geldig'], decidedBy: 'rule');

		$this->assertCount(2, $this->runs);
		[$subject, $trace] = $this->runs[0];
		$this->assertSame(RuleDescriptor::idFor(kind: 'administeredValidation', schemaSlug: 'zaak', key: 'einddatum-na-start'), $subject->ruleId);
		$this->assertSame('zaak', $subject->schemaSlug);
		$this->assertSame('o-1', $subject->objectUuid);
		$this->assertSame('7', $subject->registerSlug);
		$this->assertSame('fired', $trace->getVerdict());
		$this->assertSame('refused', $this->runs[1][1]->getVerdict());
		$this->assertStringEndsWith('bsn-geldig', $this->runs[1][0]->ruleId);
	}//end testWarningAndRefusalRecordOneRowEach()

	/**
	 * An unevaluable check is recorded as an error, not as its verdict.
	 *
	 * @return void
	 */
	public function testUnevaluableIsRecordedAsError(): void {
		$this->log->recordRefusal(write: $this->write(slug: 'zaak'), entry: ['validation' => 'v', 'unevaluable' => true]);

		$this->assertSame('error', $this->runs[0][1]->getVerdict());
	}//end testUnevaluableIsRecordedAsError()

	/**
	 * Without a schema slug or a validation key nothing is recorded.
	 *
	 * @return void
	 */
	public function testNothingRecordedWithoutSlugOrKey(): void {
		$this->recorder->expects($this->never())->method('record');

		$this->log->recordWarning(write: $this->write(slug: null), entry: ['validation' => 'v']);
		$this->log->recordRefusal(write: $this->write(slug: 'zaak'), entry: []);
	}//end testNothingRecordedWithoutSlugOrKey()

	/**
	 * A recorder failure is logged as a warning and never reaches the caller.
	 *
	 * @return void
	 */
	public function testARecorderFailureIsLoggedNotThrown(): void {
		$recorder = $this->createMock(RuleRunRecorder::class);
		$recorder->method('record')->willThrowException(new RuntimeException('table missing'));
		$this->logger->expects($this->once())->method('warning')
			->with('Administered validation run could not be recorded: table missing');

		(new AdministeredValidationRunLog($recorder, $this->logger))->recordRefusal(write: $this->write(slug: 'zaak'), entry: ['validation' => 'v']);
	}//end testARecorderFailureIsLoggedNotThrown()

	/**
	 * A write of object o-1 in register 7 under a schema.
	 *
	 * @param string|null $slug The schema slug.
	 *
	 * @return ValidatedWrite The write.
	 */
	private function write(?string $slug): ValidatedWrite {
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$object->setRegister('7');
		$schema = new Schema();
		$schema->setSlug($slug);

		return new ValidatedWrite(object: $object, schema: $schema);
	}//end write()
}//end class
