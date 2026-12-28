<?php

/**
 * One run of a user migration import: what the export holds restored, and the rest named.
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

use OCP\IConfig;
use OCP\UserMigration\IImportSource;

/**
 * Restores the views, watches and notification preferences of an export and reports what it does not restore.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
 */
final class PersonalStateImport {

	/**
	 * Stores a restored notification preference; without it a preference is reported as not restored.
	 *
	 * @var IConfig|null
	 */
	private ?IConfig $config = null;

	/**
	 * Constructor.
	 *
	 * @param PersonalStateViewTransfer $views  Restores the views.
	 * @param PersonalStateStores       $stores The readers of the personal state and the watch store.
	 */
	public function __construct(
		private readonly PersonalStateViewTransfer $views,
		private readonly PersonalStateStores $stores,
	) {
	}//end __construct()

	/**
	 * Restore notification preferences into this config.
	 *
	 * @param IConfig|null $config The config, or null when this instance has none to give.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function storingPreferencesIn(?IConfig $config): self {
		$this->config = $config;
		return $this;
	}//end storingPreferencesIn()

	/**
	 * Restore what this instance can hold for the user and report the rest.
	 *
	 * @param IImportSource $source The export.
	 * @param string        $userId The user on this instance.
	 *
	 * @return list<string> The report's lines.
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
	 */
	public function run(IImportSource $source, string $userId): array {
		$report = new ImportReport();
		$this->restoreAll(source: $source, target: new ImportTarget(userId: $userId, report: $report));
		self::reportSkipped(source: $source, report: $report);

		return $report->lines();
	}//end run()

	/**
	 * Restore the views, watches and notification preferences the export holds.
	 *
	 * @param IImportSource $source The export.
	 * @param ImportTarget  $target The user on this instance and the report to add to.
	 *
	 * @return void
	 */
	private function restoreAll(IImportSource $source, ImportTarget $target): void {
		foreach (self::listIn(source: $source, path: PersonalStateMigrator::VIEWS) as $view) {
			$this->views->restoreView(data: $view, target: $target);
		}

		foreach (self::listIn(source: $source, path: PersonalStateMigrator::WATCHES) as $watch) {
			(new PersonalStateWatchImport(stores: $this->stores))->restoreWatch(data: $watch, target: $target);
		}

		foreach (self::listIn(source: $source, path: PersonalStateMigrator::NOTIFICATION_PREFERENCES) as $preference) {
			(new PersonalStatePreferenceImport(config: $this->config))->restorePreference(data: $preference, target: $target);
		}
	}//end restoreAll()

	/**
	 * Report what the export holds that is not restored: recents, feed tokens, notes and timeline entries.
	 *
	 * @param IImportSource $source The export.
	 * @param ImportReport  $report The report to add to.
	 *
	 * @return void
	 */
	private static function reportSkipped(IImportSource $source, ImportReport $report): void {
		self::reportRecents(recents: count(self::listIn(source: $source, path: PersonalStateMigrator::RECENTS)), report: $report);

		self::reportFeedTokens(tokens: self::listIn(source: $source, path: PersonalStateMigrator::FEED_TOKENS), report: $report);

		$notes = count(self::listIn(source: $source, path: PersonalStateMigrator::NOTES));
		$archived = ($notes + count(self::listIn(source: $source, path: PersonalStateMigrator::TIMELINE)));
		self::reportArchived(archived: $archived, report: $report);
	}//end reportSkipped()

	/**
	 * Report the calendar feed tokens the export lists, which are never migrated.
	 *
	 * @param list<array<string, mixed>> $tokens The tokens from the export.
	 * @param ImportReport               $report The report to add to.
	 *
	 * @return void
	 */
	private static function reportFeedTokens(array $tokens, ImportReport $report): void {
		foreach ($tokens as $token) {
			$label = ($token['label'] ?? '');
			if (is_scalar($label) === false) {
				$label = '';
			}

			$report->skipped(
				what: 'calendar feed token "' . (string)$label . '"',
				reason: 'a token is not migrated; create a new one on this instance'
			);
		}
	}//end reportFeedTokens()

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
	}//end reportArchived()

	/**
	 * The list a JSON file of the export holds; an absent or unreadable file holds none.
	 *
	 * @param IImportSource $source The export.
	 * @param string        $path   The file.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function listIn(IImportSource $source, string $path): array {
		if ($source->pathExists($path) === false) {
			return [];
		}

		$decoded = json_decode($source->getFileContents($path), true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_filter($decoded, 'is_array'));
	}//end listIn()
}//end class
