<?php

/**
 * ExampleSetRemover: an import job that cannot be removed, and a setting whose revert fails, stay in the record.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccounts;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRegisters;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStore;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordedObject::class)]
class ExampleSetRemoverLeftInRecordTest extends TestCase {

	private ExampleSetRegisters&MockObject $registers;

	private ExampleSetRecord&MockObject $record;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registers = $this->createMock(ExampleSetRegisters::class);
		$this->record    = $this->createMock(ExampleSetRecord::class);
	}//end setUp()

	/**
	 * The remover under test.
	 *
	 * @return ExampleSetRemover The remover.
	 */
	private function remover(): ExampleSetRemover {
		return new ExampleSetRemover(
			new ExampleSetRemoverObjects(
				$this->createMock(ExampleSetStore::class),
				$this->record,
				$this->createMock(ExampleSetFiles::class),
				$this->createMock(ExampleSetChanges::class)
			),
			new ExampleSetRemoverSettings(
				appConfig: $this->createMock(ExampleSetAppConfig::class),
				userPreferences: $this->createMock(ExampleSetUserPreferences::class),
				registers: $this->registers,
				instance: $this->createMock(ExampleSetInstance::class)
			),
			new ExampleSetRemoverRows($this->createMock(ExampleSetAccounts::class))
		);
	}//end remover()

	/**
	 * An import job that cannot be removed is reported and kept; the next one is removed.
	 *
	 * @return void
	 */
	public function testAJobThatCannotBeRemovedIsKept(): void {
		$this->registers->expects($this->exactly(2))->method('removeImport')->willReturnCallback(
			static fn (string $appId, string $jobId): bool => $jobId !== 'job-1'
		);
		$run = new ExampleSetRemovalRun(set: 'demo', record: ['registers' => ['zaken' => [['appId' => 'procest', 'jobId' => 'job-1'], ['appId' => 'procest', 'jobId' => 'job-2']]]]);
		$run->report = ['failed' => [], 'removed' => ['register imports' => 0]];

		$left = (new ReflectionMethod(ExampleSetRemover::class, 'removeJobs'))->invoke($this->remover(), $run, 'zaken');

		$this->assertSame([['appId' => 'procest', 'jobId' => 'job-1']], $left);
		$this->assertSame(['register zaken import job job-1'], $run->report['failed']);
		$this->assertSame(1, $run->report['removed']['register imports']);
	}//end testAJobThatCannotBeRemovedIsKept()

	/**
	 * A setting whose revert fails is reported, stays in the record, and the record is not rewritten for it.
	 *
	 * @return void
	 */
	public function testASettingWhoseRevertFailsStays(): void {
		$this->record->expects($this->never())->method('write');
		$entry = ['app' => 'procest', 'key' => 'theme'];
		$run   = new ExampleSetRemovalRun(set: 'demo', record: ['appConfig' => ['procest/theme' => $entry]]);
		$run->report = ['failed' => [], 'left' => [], 'removed' => ['app config' => 0]];

		(new ReflectionMethod(ExampleSetRemover::class, 'restore'))->invoke(
			$this->remover(),
			$run,
			new ExampleSetRestorePart(part: 'appConfig', revert: static fn (array $held): string => 'failed')
		);

		$this->assertSame(['app config procest theme'], $run->report['failed']);
		$this->assertSame(['procest/theme' => $entry], $run->record['appConfig']);
		$this->assertSame(0, $run->report['removed']['app config']);
	}//end testASettingWhoseRevertFailsStays()
}//end class
