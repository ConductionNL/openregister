<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Service\UserMigration\PersonalStateMigrator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The texts and files PersonalStateMigrator reads from personal-state-export.json:
 * each kind's file is the migrator's own path constant, in write order, and the
 * notice and manifest notes say what the export holds and leaves out.
 */
#[CoversClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateMigrator::class)]
class PersonalStateExportFileTest extends TestCase {

	/**
	 * @return array{exportNotice: string, files: array<string, string>, manifestNotes: list<string>}
	 */
	private static function tables(): array {
		return (new ReflectionMethod(PersonalStateMigrator::class, 'exportTables'))->invoke(null);
	}

	public function testEachKindIsWrittenToItsPathConstantInOrder(): void {
		$this->assertSame(
			[
				'views'                   => PersonalStateMigrator::VIEWS,
				'watches'                 => PersonalStateMigrator::WATCHES,
				'feedTokens'              => PersonalStateMigrator::FEED_TOKENS,
				'notes'                   => PersonalStateMigrator::NOTES,
				'timelineEntries'         => PersonalStateMigrator::TIMELINE,
				'recents'                 => PersonalStateMigrator::RECENTS,
				'notificationPreferences' => PersonalStateMigrator::NOTIFICATION_PREFERENCES,
			],
			self::tables()['files']
		);
	}

	public function testTheNoticeNamesEveryKindTheExportWrites(): void {
		$this->assertSame(
			'Exporting OpenRegister saved views, watches, recently opened objects, notification preferences, '
			. 'feed token details, notes and timeline entries…',
			self::tables()['exportNotice']
		);
	}

	public function testTheManifestNotesSayWhatTheExportLeavesOut(): void {
		$notes = self::tables()['manifestNotes'];

		$this->assertCount(8, $notes);
		$this->assertSame('Objects are not exported: they belong to the organisation that holds them.', $notes[0]);
		$this->assertSame('Views are restored private.', $notes[3]);
		$this->assertSame(
			'Your own notification preferences are exported by key; an import restores each one this account has not set itself. '
			. 'Group defaults are not exported.',
			$notes[7]
		);
	}
}
