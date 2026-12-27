<?php

/**
 * The user migrator: what a user personally holds in OpenRegister leaves and arrives with them.
 *
 * Exports, for one user, the saved views they own and the objects they watch
 * (a favourite is a watch). Objects are not exported: a record belongs to the
 * organisation, and a migrator that carried it would be a bulk extraction with
 * an export button (D-1). The export carries a manifest that says what it holds
 * and that objects were not taken (D-2). The import restores what the target
 * can hold and names the rest; it creates no register or schema (D-3).
 *
 * Register and schema references travel as slugs, because ids are local to an
 * instance. A view arrives private: publishing it on the target is the user's
 * own act there.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\UserMigration;

use OCP\IL10N;
use OCP\IUser;
use OCP\UserMigration\IExportDestination;
use OCP\UserMigration\IImportSource;
use OCP\UserMigration\IMigrator;
use OCP\UserMigration\TMigratorBasicVersionHandling;
use OCP\UserMigration\UserMigrationException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Exports and imports a user's saved views and watches, never objects.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
 */
class PersonalStateMigrator implements IMigrator {
	use TMigratorBasicVersionHandling;

	/**
	 * The folder of this migrator inside the export.
	 *
	 * @var string
	 */
	public const PATH = 'openregister/';

	/**
	 * The manifest: what the export holds and what it does not.
	 *
	 * @var string
	 */
	public const MANIFEST = self::PATH . 'manifest.json';

	/**
	 * The saved views.
	 *
	 * @var string
	 */
	public const VIEWS = self::PATH . 'views.json';

	/**
	 * The watches.
	 *
	 * @var string
	 */
	public const WATCHES = self::PATH . 'watches.json';

	/**
	 * The calendar feed tokens' metadata in an export; never their values.
	 *
	 * @var string
	 */
	public const FEED_TOKENS = self::PATH . 'feed-tokens.json';

	/**
	 * The user's own notes, as a readable archive.
	 *
	 * @var string
	 */
	public const NOTES = self::PATH . 'notes.json';

	/**
	 * The user's own timeline entries, as a readable archive.
	 *
	 * @var string
	 */
	public const TIMELINE = self::PATH . 'timeline.json';

	/**
	 * The objects the user opened most recently, as a list to read.
	 *
	 * @var string
	 */
	public const RECENTS = self::PATH . 'recents.json';

	/**
	 * The user's own notification preferences, global and scoped.
	 *
	 * @var string
	 */
	public const NOTIFICATION_PREFERENCES = self::PATH . 'notification-preferences.json';

	/**
	 * The scope type of a feed token that shows one schema, whose id travels as a portable reference.
	 * The calendar feed's own value (CalendarFeedToken::SCOPE_SCHEMA), restated so this Platform
	 * class names no Processes entity; a test pins the two equal.
	 *
	 * @var string
	 */
	public const FEED_SCOPE_SCHEMA = 'schema';

	/**
	 * The kinds the manifest counts under `contains`, in the order it lists them.
	 *
	 * @var list<string>
	 */
	private const MANIFEST_COUNTS = [
		'views',
		'watches',
		'feedTokens',
		'notes',
		'timelineEntries',
		'recents',
		'notificationPreferences',
	];

	/**
	 * What the export command says it writes.
	 *
	 * @var string
	 */
	private const EXPORT_NOTICE = 'Exporting OpenRegister saved views, watches, recently opened objects, notification preferences, '
		. 'feed token details, notes and timeline entries…';

	/**
	 * The export file of each kind of item, in the order they are written.
	 *
	 * @var array<string, string>
	 */
	private const FILES = [
		'views' => self::VIEWS,
		'watches' => self::WATCHES,
		'feedTokens' => self::FEED_TOKENS,
		'notes' => self::NOTES,
		'timelineEntries' => self::TIMELINE,
		'recents' => self::RECENTS,
		'notificationPreferences' => self::NOTIFICATION_PREFERENCES,
	];

	/**
	 * The notes the manifest carries for whoever reads the export.
	 *
	 * @var list<string>
	 */
	private const MANIFEST_NOTES = [
		'Objects are not exported: they belong to the organisation that holds them.',
		'A watch names an object by its uuid; the object itself is not in this export.',
		'Register and schema references are slugs; an import resolves them on the target and creates none.',
		'Views are restored private.',
		'Calendar feed tokens are listed by label, scope and dates; their values are not exported and an import creates none.',
		'Your own notes and timeline entries are an archive to read; an import does not restore them.',
		'Recently opened objects are listed by uuid and moment; an import does not restore them, the target reads its own audit trail.',
		'Your own notification preferences are exported by key; an import restores each one this account has not set itself. '
			. 'Group defaults are not exported.',
	];

	/**
	 * Constructor.
	 *
	 * @param PersonalStateStores $stores The readers of the personal state and the watch store.
	 * @param PersonalStateRestore $restore Restores the views, watches and notification preferences.
	 * @param IL10N               $l10n   The display name and description.
	 */
	public function __construct(
		private readonly PersonalStateStores $stores,
		private readonly PersonalStateRestore $restore,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Write the user's views, watches and the manifest into the export.
	 *
	 * @param IUser              $user              The user.
	 * @param IExportDestination $exportDestination The export.
	 * @param OutputInterface    $output            The command's output.
	 *
	 * @return void
	 *
	 * @throws UserMigrationException When the export cannot be written.
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
	 */
	#[\Override]
	public function export(IUser $user, IExportDestination $exportDestination, OutputInterface $output): void {
		$output->writeln(self::EXPORT_NOTICE);
		$items = (new PersonalStateExport(stores: $this->stores))->collect(uid: $user->getUID());

		try {
			foreach (self::FILES as $kind => $path) {
				$exportDestination->addFileContents($path, self::json(data: $items[$kind]));
			}

			$manifest = self::manifest(counts: array_map('count', $items));
			$exportDestination->addFileContents(self::MANIFEST, self::json(data: $manifest));
		} catch (Throwable $e) {
			throw new UserMigrationException('Could not export the OpenRegister personal state', 0, $e);
		}
	}//end export()


	/**
	 * Restore what the target can hold and report the rest.
	 *
	 * @param IUser           $user         The user on this instance.
	 * @param IImportSource   $importSource The export.
	 * @param OutputInterface $output       The command's output; the report is written here.
	 *
	 * @return void
	 *
	 * @throws UserMigrationException When the export's version is newer than this migrator reads.
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
	 */
	#[\Override]
	public function import(IUser $user, IImportSource $importSource, OutputInterface $output): void {
		if ($importSource->getMigratorVersion($this->getId()) === null) {
			$output->writeln('No OpenRegister personal state in this export.');
			return;
		}

		$report = new ImportReport();
		$this->restore->restoreAll(source: $importSource, userId: $user->getUID(), report: $report);
		self::reportSkipped(source: $importSource, report: $report);

		foreach ($report->lines() as $line) {
			$output->writeln($line);
		}
	}//end import()

	/**
	 * Report what the export holds that is not restored: recents, feed tokens, notes and timeline entries.
	 *
	 * @param IImportSource $source The export.
	 * @param ImportReport  $report The report to add to.
	 *
	 * @return void
	 */
	private static function reportSkipped(IImportSource $source, ImportReport $report): void {
		self::reportRecents(recents: count(self::listIn(source: $source, path: self::RECENTS)), report: $report);

		foreach (self::listIn(source: $source, path: self::FEED_TOKENS) as $token) {
			$report->skipped(
				what: 'calendar feed token "' . self::reference(value: ($token['label'] ?? '')) . '"',
				reason: 'a token is not migrated; create a new one on this instance'
			);
		}

		$archived = (count(self::listIn(source: $source, path: self::NOTES)) + count(self::listIn(source: $source, path: self::TIMELINE)));
		self::reportArchived(archived: $archived, report: $report);
	}//end reportSkipped()

	/**
	 * Report the recently opened objects the export lists, which are not restored.
	 *
	 * @param int          $recents How many the export lists.
	 * @param ImportReport $report  The report to add to.
	 *
	 * @return void
	 */
	private static function reportRecents(int $recents, ImportReport $report): void {
		if ($recents > 0) {
			$report->skipped(
				what: $recents . ' recently opened objects',
				reason: 'recently opened is read from this instance\'s audit trail and starts afresh here; the list stays in the export'
			);
		}
	}//end reportRecents()

	/**
	 * Report the notes and timeline entries the export archives, which are not restored.
	 *
	 * @param int          $archived How many the export archives.
	 * @param ImportReport $report   The report to add to.
	 *
	 * @return void
	 */
	private static function reportArchived(int $archived, ImportReport $report): void {
		if ($archived > 0) {
			$report->skipped(
				what: $archived . ' notes and timeline entries',
				reason: 'they are kept in the export as an archive; the objects they were written on are not in it'
			);
		}
	}//end reportSkipped()

	/**
	 * The migrator's id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister';
	}//end getId()

	/**
	 * The migrator's name, shown to the user.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('OpenRegister');
	}//end getDisplayName()

	/**
	 * What the migrator carries, shown to the user.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Your saved views and the objects you watch. The objects themselves stay with your organisation.');
	}//end getDescription()

	/**
	 * The manifest of an export.
	 *
	 * The counts are keyed as the manifest's `contains` lists them: views and watches exported,
	 * calendar feed tokens whose details were exported, the user's notes and timeline entries in
	 * the archive, recently opened objects listed and the user's own notification preferences
	 * exported. A count left out is zero.
	 *
	 * @param array<string, int> $counts The number of each kind of item the export holds.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
	 * @spec openspec/changes/archive/2026-12-05-platform-user-migrator/tasks.md#task-1.2
	 */
	public static function manifest(array $counts): array {
		$contains = [];
		foreach (self::MANIFEST_COUNTS as $kind) {
			$contains[$kind] = (int)($counts[$kind] ?? 0);
		}

		return [
			'contains' => $contains,
			'objectsIncluded' => false,
			'secretsIncluded' => false,
			'notes' => self::MANIFEST_NOTES,
		];
	}//end manifest()


	/**
	 * The list a JSON file of the export holds; an absent or unreadable file holds none.
	 *
	 * @param IImportSource $source The export.
	 * @param string        $path   The file.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function listIn(IImportSource $source, string $path): array {
		if ($source->pathExists($path) === false) {
			return [];
		}

		$decoded = json_decode($source->getFileContents($path), true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_filter($decoded, 'is_array'));
	}//end listIn()

	/**
	 * A register or schema reference as a string; a non-scalar is no reference.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string
	 */
	public static function reference(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end reference()

	/**
	 * Encode for the export.
	 *
	 * @param array<mixed> $data The data.
	 *
	 * @return string
	 */
	private static function json(array $data): string {
		return json_encode($data, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
	}//end json()
}//end class
