<?php

/**
 * Unit tests for PersonalStateRestore.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\PersonalViewsInterface;
use OCA\OpenRegister\Service\UserMigration\ImportReport;
use OCA\OpenRegister\Service\UserMigration\PersonalStateReader;
use OCA\OpenRegister\Service\UserMigration\PersonalStateRestore;
use OCA\OpenRegister\Service\UserMigration\PersonalStateStores;
use OCA\OpenRegister\Service\UserMigration\RegisterReferences;
use OCP\UserMigration\IImportSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Watches are restored against this instance's registers and schemas, or reported as skipped.
 */
#[CoversClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateRestore::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\ImportReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\ImportTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateMigrator::class)]
final class PersonalStateRestoreTest extends TestCase {

	/**
	 * A known watch is restored with local ids; one on an unknown register is skipped.
	 *
	 * @return void
	 */
	public function testAWatchIsRestoredOnlyWhereThisInstanceHasItsRegister(): void {
		$references = $this->createMock(RegisterReferences::class);
		$references->method('local')->willReturnCallback(
			static fn (string $kind, string $reference): ?string => ([RegisterReferences::REGISTER => ['zaken' => '3'], RegisterReferences::SCHEMA => ['zaak' => '9']][$kind][$reference] ?? null)
		);
		$watchers = $this->createMock(ObjectFollowsInterface::class);
		$watchers->expects($this->once())->method('restoreFollow')
			->with('bob', ['objectUuid' => 'o-1', 'register' => '3', 'schema' => '9', 'notify' => true]);
		$restore = new PersonalStateRestore(
			stores: new PersonalStateStores(
				reader: $this->createMock(PersonalStateReader::class),
				references: $references,
				follows: $watchers,
				views: $this->createMock(PersonalViewsInterface::class)
			)
		);
		$watches = [
			['objectUuid' => 'o-1', 'register' => 'zaken', 'schema' => 'zaak'],
			['objectUuid' => 'o-2', 'register' => 'elders', 'schema' => 'zaak'],
		];
		$source = $this->createMock(IImportSource::class);
		$source->method('pathExists')->willReturnCallback(static fn (string $path): bool => str_ends_with($path, 'watches.json'));
		$source->method('getFileContents')->willReturn(json_encode($watches, JSON_THROW_ON_ERROR));

		$report = new ImportReport();
		$restore->restoreAll(source: $source, userId: 'bob', report: $report);

		$this->assertCount(1, $report->notRestored());
		$this->assertStringContainsString('o-2', $report->notRestored()[0]);
		$this->assertStringContainsString('elders', $report->notRestored()[0]);
	}//end testAWatchIsRestoredOnlyWhereThisInstanceHasItsRegister()
}//end class
