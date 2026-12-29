<?php

/**
 * PersonalStateImport: one import run restores the views and names what the export keeps but does not restore.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PersonalStateSectionInterface;
use OCA\OpenRegister\Service\UserMigration\PersonalStateImport;
use OCA\OpenRegister\Service\UserMigration\PersonalStateMigrator;
use OCA\OpenRegister\Service\UserMigration\PersonalStateReader;
use OCA\OpenRegister\Service\UserMigration\PersonalStateStores;
use OCA\OpenRegister\Service\UserMigration\PersonalStateViewTransfer;
use OCA\OpenRegister\Service\UserMigration\RegisterReferences;
use OCP\UserMigration\IImportSource;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\UserMigration\PersonalStateImport
 * @uses   \OCA\OpenRegister\Service\UserMigration\ImportReport
 * @uses   \OCA\OpenRegister\Service\UserMigration\ImportTarget
 * @uses   \OCA\OpenRegister\Service\UserMigration\PersonalStateStores
 * @uses   \OCA\OpenRegister\Service\UserMigration\PersonalStateViewTransfer
 */
final class PersonalStateImportTest extends TestCase {

	/**
	 * An import source holding these files.
	 *
	 * @param array<string, string> $files Path => contents.
	 */
	private function source(array $files): IImportSource {
		$source = $this->createMock(IImportSource::class);
		$source->method('pathExists')->willReturnCallback(static fn (string $path): bool => isset($files[$path]));
		$source->method('getFileContents')->willReturnCallback(static fn (string $path): string => $files[$path]);
		return $source;
	}//end source()

	private function import(PersonalStateSectionInterface $views): PersonalStateImport {
		$references = $this->createMock(RegisterReferences::class);
		$stores = new PersonalStateStores(
			reader: $this->createMock(PersonalStateReader::class),
			references: $references,
			follows: $this->createMock(ObjectFollowsInterface::class)
		);

		return new PersonalStateImport(views: new PersonalStateViewTransfer(views: $views, references: $references), stores: $stores);
	}//end import()

	/**
	 * A view without register or schema references is restored; recents, tokens, notes and timeline entries are named.
	 */
	public function testARunRestoresTheViewAndNamesWhatStaysInTheExport(): void {
		$views = $this->createMock(PersonalStateSectionInterface::class);
		$views->expects($this->once())->method('restore')->with('carol', $this->anything())->willReturn(true);

		$lines = $this->import(views: $views)->run(
			source: $this->source(
				files: [
					PersonalStateMigrator::VIEWS => '[{"name":"Alles","query":{"terms":"x"}}]',
					PersonalStateMigrator::RECENTS => '[{"uuid":"a"},{"uuid":"b"}]',
					PersonalStateMigrator::FEED_TOKENS => '[{"label":"Agenda"}]',
					PersonalStateMigrator::NOTES => '[{"id":1}]',
					PersonalStateMigrator::TIMELINE => '[{"id":2}]',
				]
			),
			userId: 'carol'
		);

		$this->assertSame('OpenRegister: restored 1, not restored 3.', $lines[0]);
		$this->assertCount(4, $lines);
		$this->assertStringContainsString('2 recently opened objects', $lines[1]);
		$this->assertStringContainsString('calendar feed token "Agenda"', $lines[2]);
		$this->assertStringContainsString('2 notes and timeline entries', $lines[3]);
	}//end testARunRestoresTheViewAndNamesWhatStaysInTheExport()

	/**
	 * An empty or unreadable export restores nothing and reports nothing missing.
	 */
	public function testAnEmptyExportRestoresNothing(): void {
		$views = $this->createMock(PersonalStateSectionInterface::class);
		$views->expects($this->never())->method('restore');

		$lines = $this->import(views: $views)->run(source: $this->source(files: [PersonalStateMigrator::VIEWS => 'not json']), userId: 'carol');

		$this->assertSame(['OpenRegister: restored 0, not restored 0.'], $lines);
	}//end testAnEmptyExportRestoresNothing()
}//end class
