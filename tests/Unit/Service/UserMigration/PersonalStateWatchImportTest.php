<?php

/**
 * A watch from an export is restored only when this instance knows its register and schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\UserMigration
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Service\UserMigration\ImportReport;
use OCA\OpenRegister\Service\UserMigration\ImportTarget;
use OCA\OpenRegister\Service\UserMigration\PersonalStateReader;
use OCA\OpenRegister\Service\UserMigration\PersonalStateStores;
use OCA\OpenRegister\Service\UserMigration\PersonalStateWatchImport;
use OCA\OpenRegister\Service\UserMigration\RegisterReferences;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * REQ-PUM-001: restoring watches.
 */
#[CoversClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateWatchImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\ImportReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\ImportTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateStores::class)]
final class PersonalStateWatchImportTest extends TestCase {

	/** @var ObjectFollowsInterface&MockObject */
	private ObjectFollowsInterface $follows;

	private ImportReport $report;

	protected function setUp(): void {
		$this->follows = $this->createMock(ObjectFollowsInterface::class);
		$this->report = new ImportReport();
	}//end setUp()

	private function import(): PersonalStateWatchImport {
		// This instance knows register "zaken" as 3 and schema "zaak" as 9; nothing else.
		$references = $this->createMock(RegisterReferences::class);
		$references->method('local')->willReturnCallback(
			static fn (string $kind, string $reference): ?string => ([
				RegisterReferences::REGISTER => ['zaken' => '3'],
				RegisterReferences::SCHEMA => ['zaak' => '9'],
			][$kind][$reference] ?? null)
		);

		return new PersonalStateWatchImport(
			stores: new PersonalStateStores(
				reader: $this->createMock(PersonalStateReader::class),
				references: $references,
				follows: $this->follows
			)
		);
	}//end import()

	public function testAKnownWatchIsRestoredWithLocalIds(): void {
		$this->follows->expects($this->once())->method('restoreFollow')->with(
			'alice',
			['objectUuid' => 'u-1', 'register' => '3', 'schema' => '9', 'notify' => false]
		);

		$this->import()->restoreWatch(
			data: ['objectUuid' => 'u-1', 'register' => 'zaken', 'schema' => 'zaak', 'notify' => false],
			target: new ImportTarget(userId: 'alice', report: $this->report)
		);

		$this->assertSame(['OpenRegister: restored 1, not restored 0.'], $this->report->lines());
	}//end testAKnownWatchIsRestoredWithLocalIds()

	public function testNotifyDefaultsToTrue(): void {
		$this->follows->expects($this->once())->method('restoreFollow')->with(
			'alice',
			['objectUuid' => 'u-1', 'register' => '3', 'schema' => '9', 'notify' => true]
		);

		$this->import()->restoreWatch(
			data: ['objectUuid' => 'u-1', 'register' => 'zaken', 'schema' => 'zaak'],
			target: new ImportTarget(userId: 'alice', report: $this->report)
		);
	}//end testNotifyDefaultsToTrue()

	public function testAnUnknownSchemaIsSkippedAndNamed(): void {
		$this->follows->expects($this->never())->method('restoreFollow');

		$this->import()->restoreWatch(
			data: ['objectUuid' => 'u-1', 'register' => 'zaken', 'schema' => 'melding'],
			target: new ImportTarget(userId: 'alice', report: $this->report)
		);

		$this->assertSame(
			['watch on object u-1: this instance has no register "zaken" with schema "melding"'],
			$this->report->notRestored()
		);
	}//end testAnUnknownSchemaIsSkippedAndNamed()

	public function testAWatchWithoutObjectIsSkipped(): void {
		$this->follows->expects($this->never())->method('restoreFollow');

		$this->import()->restoreWatch(
			data: ['register' => 'zaken', 'schema' => 'zaak'],
			target: new ImportTarget(userId: 'alice', report: $this->report)
		);

		$this->assertCount(1, $this->report->notRestored());
	}//end testAWatchWithoutObjectIsSkipped()

	public function testAFailedStoreIsReportedNotThrown(): void {
		$this->follows->method('restoreFollow')->willThrowException(new RuntimeException('database gone'));

		$this->import()->restoreWatch(
			data: ['objectUuid' => 'u-1', 'register' => 'zaken', 'schema' => 'zaak'],
			target: new ImportTarget(userId: 'alice', report: $this->report)
		);

		$this->assertSame(['watch on object u-1: it could not be stored: database gone'], $this->report->notRestored());
	}//end testAFailedStoreIsReportedNotThrown()
}//end class
