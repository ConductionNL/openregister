<?php

/**
 * PersonalStateViewTransfer: views leave and arrive through Search's section, or are named as not restored.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Kernel\Contracts\Core\PersonalStateSectionInterface;
use OCA\OpenRegister\Service\UserMigration\ImportReport;
use OCA\OpenRegister\Service\UserMigration\ImportTarget;
use OCA\OpenRegister\Service\UserMigration\PersonalStateViewTransfer;
use OCA\OpenRegister\Service\UserMigration\RegisterReferences;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\UserMigration\PersonalStateViewTransfer
 * @uses   \OCA\OpenRegister\Service\UserMigration\ImportReport
 * @uses   \OCA\OpenRegister\Service\UserMigration\ImportTarget
 */
final class PersonalStateViewTransferTest extends TestCase {

	/** @var PersonalStateSectionInterface&MockObject */
	private PersonalStateSectionInterface $views;

	/** @var RegisterReferences&MockObject */
	private RegisterReferences $references;

	protected function setUp(): void {
		$this->views = $this->createMock(PersonalStateSectionInterface::class);
		$this->references = $this->createMock(RegisterReferences::class);
		// Register 3 is "zaken" and schema 9 is "zaak" here; nothing else.
		$slugs = [RegisterReferences::REGISTER => ['3' => 'zaken'], RegisterReferences::SCHEMA => ['9' => 'zaak']];
		$this->references->method('local')->willReturnCallback(
			static function (string $kind, string $reference) use ($slugs): ?string {
				$id = array_search($reference, $slugs[$kind], true);
				return $id === false ? null : (string)$id;
			}
		);
	}//end setUp()

	private function transfer(): PersonalStateViewTransfer {
		return new PersonalStateViewTransfer(views: $this->views, references: $this->references);
	}//end transfer()

	/**
	 * The export holds the rows Search's section writes for the user.
	 */
	public function testTheExportHoldsTheSectionsRows(): void {
		$rows = [['name' => 'Mijn zaken', 'query' => ['registers' => ['zaken']]]];
		$this->views->expects($this->once())->method('export')->with('alice')->willReturn($rows);

		$this->assertSame($rows, $this->transfer()->exported(userId: 'alice'));
	}//end testTheExportHoldsTheSectionsRows()

	/**
	 * An exported view whose registers exist here is handed to Search's section for the user.
	 */
	public function testAViewWhoseRegistersExistIsHandedToTheSection(): void {
		$this->views->expects($this->once())->method('restore')->with(
			'carol',
			['name' => 'Mijn zaken', 'query' => ['registers' => ['zaken'], 'schemas' => ['zaak']]]
		)->willReturn(true);
		$report = new ImportReport();

		$this->transfer()->restoreView(
			data: ['name' => 'Mijn zaken', 'query' => ['registers' => ['zaken'], 'schemas' => ['zaak']]],
			target: new ImportTarget(userId: 'carol', report: $report)
		);

		$this->assertSame(['OpenRegister: restored 1, not restored 0.'], $report->lines());
	}//end testAViewWhoseRegistersExistIsHandedToTheSection()

	/**
	 * A view naming a register this instance lacks is not stored, and the report names the register.
	 */
	public function testAViewNamingAnAbsentRegisterIsNamedNotStored(): void {
		$this->views->expects($this->never())->method('restore');
		$report = new ImportReport();

		$this->transfer()->restoreView(
			data: ['name' => 'Bezwaren', 'query' => ['registers' => ['bezwaar']]],
			target: new ImportTarget(userId: 'carol', report: $report)
		);

		$this->assertSame(['Not restored: view "Bezwaren": this instance has no register bezwaar'], array_values(array_filter($report->lines(), static fn (string $line): bool => str_starts_with($line, 'Not restored'))));
	}//end testAViewNamingAnAbsentRegisterIsNamedNotStored()

	/**
	 * A view the section cannot store is reported as not stored.
	 */
	public function testAViewTheSectionRefusesIsReported(): void {
		$this->views->method('restore')->willReturn(false);
		$report = new ImportReport();

		$this->transfer()->restoreView(data: ['name' => 'V', 'query' => []], target: new ImportTarget(userId: 'carol', report: $report));

		$this->assertSame(['OpenRegister: restored 0, not restored 1.', 'Not restored: view "V": it could not be stored'], $report->lines());
	}//end testAViewTheSectionRefusesIsReported()
}//end class
