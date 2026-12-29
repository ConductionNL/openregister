<?php

/**
 * Unit tests for the refusals and notes of the prune-retired-schemas command.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-a-schema-teardown-refuses-kept-rows-unless-forced-on-the-command-line
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\RetiredSchemaNotes;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaTeardownInterface;
use OCA\OpenRegister\Service\SchemaTeardownOverride;
use PHPUnit\Framework\TestCase;

/**
 * Says why a schema is refused and marks the protected records it holds.
 */
final class RetiredSchemaNotesTest extends TestCase {

	/**
	 * Notes over a teardown that reports the given number of kept rows.
	 *
	 * @param int $keptRows The kept rows the teardown reports.
	 *
	 * @return RetiredSchemaNotes The notes.
	 */
	private function notes(int $keptRows): RetiredSchemaNotes {
		$deletion = $this->createMock(originalClassName: SchemaTeardownInterface::class);
		$deletion->method('countKeptRows')->willReturn($keptRows);

		return new RetiredSchemaNotes(deletion: $deletion);
	}//end notes()

	/**
	 * An archival schema.
	 *
	 * @return Schema The schema.
	 */
	private function archivalSchema(): Schema {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-archival' => ['retention' => ['default' => 'P10Y']]]);

		return $schema;
	}//end archivalSchema()

	/**
	 * An archival schema is refused until the operator lifts it, then the kept rows are asked.
	 *
	 * @return void
	 */
	public function testAnArchivalSchemaIsRefusedUntilLifted(): void {
		$notes = $this->notes(keptRows: 0);

		$refused = $notes->refusalOf(schema: $this->archivalSchema(), override: new SchemaTeardownOverride());
		$lifted = $notes->refusalOf(schema: $this->archivalSchema(), override: new SchemaTeardownOverride(archivalSchema: true));

		$this->assertStringContainsString(needle: '--force-archival', haystack: (string)$refused);
		$this->assertNull(actual: $lifted);
	}//end testAnArchivalSchemaIsRefusedUntilLifted()

	/**
	 * Kept rows are refused unless lifted, and no kept rows is never a refusal.
	 *
	 * @return void
	 */
	public function testKeptRowsAreRefusedUnlessLifted(): void {
		$notes = $this->notes(keptRows: 3);
		$refused = $notes->refusalOf(schema: new Schema(), override: new SchemaTeardownOverride());
		$lifted = $notes->refusalOf(schema: new Schema(), override: new SchemaTeardownOverride(keptRows: true));
		$none = $this->notes(keptRows: 0)->refusalOf(schema: new Schema(), override: new SchemaTeardownOverride());

		$this->assertStringContainsString(needle: 'holds 3 frozen, archived, locked or unreadable row(s)', haystack: (string)$refused);
		$this->assertNull(actual: $lifted);
		$this->assertNull(actual: $none);
	}//end testKeptRowsAreRefusedUnlessLifted()

	/**
	 * The note marks archival records and kept rows, and is empty when nothing is protected.
	 *
	 * @return void
	 */
	public function testTheNoteMarksWhatIsProtected(): void {
		$plain = $this->notes(keptRows: 0)->forcedNote(schema: new Schema());
		$marked = $this->notes(keptRows: 2)->forcedNote(schema: $this->archivalSchema());

		$this->assertSame(expected: '', actual: $plain);
		$this->assertSame(expected: ' <comment>(ARCHIVAL RECORDS)</comment> <comment>(2 KEPT ROWS)</comment>', actual: $marked);
	}//end testTheNoteMarksWhatIsProtected()
}//end class
