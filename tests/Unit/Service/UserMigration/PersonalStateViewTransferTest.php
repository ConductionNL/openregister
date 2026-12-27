<?php

/**
 * PersonalStateViewTransfer: views leave with portable slugs and arrive private, or are named as not restored.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Kernel\Contracts\Search\PortableViewsInterface;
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

	/** @var PortableViewsInterface&MockObject */
	private PortableViewsInterface $views;

	/** @var RegisterReferences&MockObject */
	private RegisterReferences $references;

	protected function setUp(): void {
		$this->views = $this->createMock(PortableViewsInterface::class);
		$this->references = $this->createMock(RegisterReferences::class);
		// Register 3 is "zaken" and schema 9 is "zaak" here; nothing else.
		$slugs = [RegisterReferences::REGISTER => ['3' => 'zaken'], RegisterReferences::SCHEMA => ['9' => 'zaak']];
		$this->references->method('portable')->willReturnCallback(
			static fn (string $kind, string|int $reference): string => ($slugs[$kind][(string)$reference] ?? (string)$reference)
		);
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
	 * A stored row leaves with its register and schema ids as slugs.
	 */
	public function testARowLeavesWithPortableSlugs(): void {
		$this->views->method('fields')->willReturn(
			['name' => 'Mijn zaken', 'description' => null, 'isDefault' => false, 'query' => ['registers' => [3], 'schemas' => [9], 'terms' => 'x'], 'presentation' => null]
		);

		$exported = $this->transfer()->exported(rows: [['id' => 1]]);

		$this->assertSame(
			[['name' => 'Mijn zaken', 'description' => null, 'isDefault' => false, 'query' => ['registers' => ['zaken'], 'schemas' => ['zaak'], 'terms' => 'x'], 'presentation' => null]],
			$exported
		);
	}//end testARowLeavesWithPortableSlugs()

	/**
	 * An exported view whose registers exist here is restored for the user with local ids.
	 */
	public function testAViewWhoseRegistersExistIsRestoredWithLocalIds(): void {
		$this->views->expects($this->once())->method('restorePrivate')->with(
			['query' => ['registers' => ['3'], 'schemas' => ['9']], 'name' => 'Mijn zaken'],
			'carol'
		);
		$report = new ImportReport();

		$this->transfer()->restoreView(
			data: ['name' => 'Mijn zaken', 'query' => ['registers' => ['zaken'], 'schemas' => ['zaak']]],
			target: new ImportTarget(userId: 'carol', report: $report)
		);

		$this->assertSame(['OpenRegister: restored 1, not restored 0.'], $report->lines());
	}//end testAViewWhoseRegistersExistIsRestoredWithLocalIds()

	/**
	 * A view naming a register this instance lacks is not stored, and the report names the register.
	 */
	public function testAViewNamingAnAbsentRegisterIsNamedNotStored(): void {
		$this->views->expects($this->never())->method('restorePrivate');
		$report = new ImportReport();

		$this->transfer()->restoreView(
			data: ['name' => 'Bezwaren', 'query' => ['registers' => ['bezwaar']]],
			target: new ImportTarget(userId: 'carol', report: $report)
		);

		$this->assertSame(['Not restored: view "Bezwaren": this instance has no register bezwaar'], array_values(array_filter($report->lines(), static fn (string $line): bool => str_starts_with($line, 'Not restored'))));
	}//end testAViewNamingAnAbsentRegisterIsNamedNotStored()
}//end class
