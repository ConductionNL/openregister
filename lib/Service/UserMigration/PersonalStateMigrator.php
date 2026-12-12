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

use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCP\IConfig;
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
	 * Constructor.
	 *
	 * @param PersonalStateReader    $reader     Reads what the user holds.
	 * @param RegisterReferences     $references Translates register and schema references.
	 * @param ViewMapperInterface    $views      Stores a restored view.
	 * @param ObjectFollowsInterface $follows    Reads and stores the watches.
	 * @param IL10N                  $l10n       The display name and description.
	 * @param IConfig|null           $config     Stores a restored notification preference.
	 */
	public function __construct(
		private readonly PersonalStateReader $reader,
		private readonly RegisterReferences $references,
		private readonly ViewMapperInterface $views,
		private readonly ObjectFollowsInterface $follows,
		private readonly IL10N $l10n,
		private readonly ?IConfig $config = null,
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
	public function export(IUser $user, IExportDestination $exportDestination, OutputInterface $output): void {
		$output->writeln(
			'Exporting OpenRegister saved views, watches, recently opened objects, notification preferences, '
			. 'feed token details, notes and timeline entries…'
		);
		$uid = $user->getUID();

		$views = array_map(fn (View $view): array => $this->portableView(view: $view), $this->reader->ownedViews(userId: $user->getUID()));
		$watches = array_map(fn (array $watch): array => $this->portableWatch(watch: $watch), $this->follows->followsOf(userId: $user->getUID()));
		$tokens = array_map(fn (array $token): array => $this->portableFeedToken(token: $token), $this->reader->feedTokens(userId: $uid));
		$notes = $this->reader->notes(userId: $uid);
		$timeline = array_map(fn (array $entry): array => $this->archivedEntry(entry: $entry), $this->reader->timelineEntries(userId: $uid));
		$recents = $this->reader->recents(userId: $uid);
		$preferences = $this->reader->notificationPreferences(userId: $uid);

		try {
			$exportDestination->addFileContents(self::VIEWS, self::json(data: $views));
			$exportDestination->addFileContents(self::WATCHES, self::json(data: $watches));
			$exportDestination->addFileContents(self::FEED_TOKENS, self::json(data: $tokens));
			$exportDestination->addFileContents(self::NOTES, self::json(data: $notes));
			$exportDestination->addFileContents(self::TIMELINE, self::json(data: $timeline));
			$exportDestination->addFileContents(self::RECENTS, self::json(data: $recents));
			$exportDestination->addFileContents(self::NOTIFICATION_PREFERENCES, self::json(data: $preferences));
			$manifest = self::manifest(
				views: count($views),
				watches: count($watches),
				feedTokens: count($tokens),
				notes: count($notes),
				timelineEntries: count($timeline),
				recents: count($recents),
				preferenceCount: count($preferences)
			);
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
	public function import(IUser $user, IImportSource $importSource, OutputInterface $output): void {
		if ($importSource->getMigratorVersion($this->getId()) === null) {
			$output->writeln('No OpenRegister personal state in this export.');
			return;
		}

		$report = new ImportReport();
		$this->restoreAll(source: $importSource, userId: $user->getUID(), report: $report);
		self::reportSkipped(source: $importSource, report: $report);

		foreach ($report->lines() as $line) {
			$output->writeln($line);
		}
	}//end import()

	/**
	 * Restore the views, watches and notification preferences the export holds.
	 *
	 * @param IImportSource $source The export.
	 * @param string        $userId The user on this instance.
	 * @param ImportReport  $report The report to add to.
	 *
	 * @return void
	 */
	private function restoreAll(IImportSource $source, string $userId, ImportReport $report): void {
		foreach (self::listIn(source: $source, path: self::VIEWS) as $view) {
			$this->restoreView(data: $view, userId: $userId, report: $report);
		}

		foreach (self::listIn(source: $source, path: self::WATCHES) as $watch) {
			$this->restoreWatch(data: $watch, userId: $userId, report: $report);
		}

		foreach (self::listIn(source: $source, path: self::NOTIFICATION_PREFERENCES) as $preference) {
			$this->restorePreference(data: $preference, userId: $userId, report: $report);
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
		$recents = count(self::listIn(source: $source, path: self::RECENTS));
		if ($recents > 0) {
			$report->skipped(
				what: $recents . ' recently opened objects',
				reason: 'recently opened is read from this instance\'s audit trail and starts afresh here; the list stays in the export'
			);
		}

		foreach (self::listIn(source: $source, path: self::FEED_TOKENS) as $token) {
			$report->skipped(
				what: 'calendar feed token "' . self::reference(value: ($token['label'] ?? '')) . '"',
				reason: 'a token is not migrated; create a new one on this instance'
			);
		}

		$archived = (count(self::listIn(source: $source, path: self::NOTES)) + count(self::listIn(source: $source, path: self::TIMELINE)));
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
	public function getDescription(): string {
		return $this->l10n->t('Your saved views and the objects you watch. The objects themselves stay with your organisation.');
	}//end getDescription()

	/**
	 * The manifest of an export.
	 *
	 * @param int $views           The number of views exported.
	 * @param int $watches         The number of watches exported.
	 * @param int $feedTokens      The number of calendar feed tokens whose details were exported.
	 * @param int $notes           The number of the user's notes in the archive.
	 * @param int $timelineEntries The number of the user's timeline entries in the archive.
	 * @param int $recents         The number of recently opened objects listed.
	 * @param int $preferenceCount The number of the user's own notification preferences exported.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
	 * @spec openspec/changes/archive/2026-12-05-platform-user-migrator/tasks.md#task-1.2
	 */
	public static function manifest(
		int $views,
		int $watches,
		int $feedTokens=0,
		int $notes=0,
		int $timelineEntries=0,
		int $recents=0,
		int $preferenceCount=0,
	): array {
		return [
			'contains' => [
				'views' => $views,
				'watches' => $watches,
				'feedTokens' => $feedTokens,
				'notes' => $notes,
				'timelineEntries' => $timelineEntries,
				'recents' => $recents,
				'notificationPreferences' => $preferenceCount,
			],
			'objectsIncluded' => false,
			'secretsIncluded' => false,
			'notes' => [
				'Objects are not exported: they belong to the organisation that holds them.',
				'A watch names an object by its uuid; the object itself is not in this export.',
				'Register and schema references are slugs; an import resolves them on the target and creates none.',
				'Views are restored private.',
				'Calendar feed tokens are listed by label, scope and dates; their values are not exported and an import creates none.',
				'Your own notes and timeline entries are an archive to read; an import does not restore them.',
				'Recently opened objects are listed by uuid and moment; an import does not restore them, the target reads its own audit trail.',
				'Your own notification preferences are exported by key; an import restores each one this account has not set itself. '
					. 'Group defaults are not exported.',
			],
		];
	}//end manifest()

	/**
	 * A view as the export holds it.
	 *
	 * @param View $view The view.
	 *
	 * @return array<string, mixed>
	 */
	private function portableView(View $view): array {
		$query = ($view->getQuery() ?? []);
		foreach ([RegisterReferences::REGISTER => 'registers', RegisterReferences::SCHEMA => 'schemas'] as $kind => $key) {
			if (is_array($query[$key] ?? null) === true) {
				$query[$key] = array_map(
					fn (mixed $reference): string => $this->references->portable(kind: $kind, reference: self::reference(value: $reference)),
					array_values($query[$key])
				);
			}
		}

		return [
			'name' => $view->getName(),
			'description' => $view->getDescription(),
			'isDefault' => $view->getIsDefault(),
			'query' => $query,
			'presentation' => $view->getPresentation(),
		];
	}//end portableView()

	/**
	 * A watch as the export holds it: the object's uuid and where it lives, never the object.
	 *
	 * @param array{objectUuid: string, register: string|null, schema: string|null, notify: bool|null} $watch The watch, as the follows port gives it.
	 *
	 * @return array<string, mixed>
	 */
	private function portableWatch(array $watch): array {
		return [
			'objectUuid' => $watch['objectUuid'],
			'register' => $this->references->portable(kind: RegisterReferences::REGISTER, reference: (string)$watch['register']),
			'schema' => $this->references->portable(kind: RegisterReferences::SCHEMA, reference: (string)$watch['schema']),
			'notify' => $watch['notify'],
		];
	}//end portableWatch()

	/**
	 * A calendar feed token's details, without its value (D-4): what it was
	 * called, what it showed and when it was made, used, expires or was revoked.
	 *
	 * @param array $token The token's details, as the reader gives them.
	 *
	 * @psalm-param array{
	 *     label: string|null,
	 *     scopeType: string|null,
	 *     scopeId: string|null,
	 *     createdAt: DateTimeInterface|null,
	 *     expiresAt: DateTimeInterface|null,
	 *     revokedAt: DateTimeInterface|null,
	 *     lastReadAt: DateTimeInterface|null
	 * } $token
	 * @phpstan-param array{
	 *     label: string|null,
	 *     scopeType: string|null,
	 *     scopeId: string|null,
	 *     createdAt: DateTimeInterface|null,
	 *     expiresAt: DateTimeInterface|null,
	 *     revokedAt: DateTimeInterface|null,
	 *     lastReadAt: DateTimeInterface|null
	 * } $token
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-user-migrator/tasks.md#task-1.3
	 */
	private function portableFeedToken(array $token): array {
		$scopeId = $token['scopeId'];
		if ($token['scopeType'] === self::FEED_SCOPE_SCHEMA && $scopeId !== null) {
			$scopeId = $this->references->portable(kind: RegisterReferences::SCHEMA, reference: $scopeId);
		}

		return [
			'label' => $token['label'],
			'scopeType' => $token['scopeType'],
			'scopeId' => $scopeId,
			'createdAt' => self::moment(value: $token['createdAt']),
			'expiresAt' => self::moment(value: $token['expiresAt']),
			'revokedAt' => self::moment(value: $token['revokedAt']),
			'lastReadAt' => self::moment(value: $token['lastReadAt']),
		];
	}//end portableFeedToken()

	/**
	 * A timeline entry the user wrote, as an archive line: what, where and when.
	 *
	 * @param array $entry The entry, as the reader gives it.
	 *
	 * @psalm-param array{
	 *     objectUuid: string|null,
	 *     register: string|null,
	 *     schema: string|null,
	 *     kind: string|null,
	 *     visibility: string,
	 *     message: string|null,
	 *     created: DateTimeInterface|null
	 * } $entry
	 * @phpstan-param array{
	 *     objectUuid: string|null,
	 *     register: string|null,
	 *     schema: string|null,
	 *     kind: string|null,
	 *     visibility: string,
	 *     message: string|null,
	 *     created: DateTimeInterface|null
	 * } $entry
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-user-migrator/tasks.md#task-1.4
	 */
	private function archivedEntry(array $entry): array {
		return [
			'objectUuid' => $entry['objectUuid'],
			'register' => $this->references->portable(kind: RegisterReferences::REGISTER, reference: (string)$entry['register']),
			'schema' => $this->references->portable(kind: RegisterReferences::SCHEMA, reference: (string)$entry['schema']),
			'kind' => $entry['kind'],
			'visibility' => $entry['visibility'],
			'message' => $entry['message'],
			'createdAt' => self::moment(value: $entry['created']),
		];
	}//end archivedEntry()

	/**
	 * A moment as an ISO 8601 string, or null.
	 *
	 * @param DateTimeInterface|null $value The moment.
	 *
	 * @return string|null
	 */
	private static function moment(?DateTimeInterface $value): ?string {
		return $value?->format(DateTimeInterface::ATOM);
	}//end moment()

	/**
	 * Restore one view, or report why not.
	 *
	 * @param array<string, mixed> $data   The view from the export.
	 * @param string               $userId The owner on this instance.
	 * @param ImportReport         $report The report.
	 *
	 * @return void
	 */
	private function restoreView(array $data, string $userId, ImportReport $report): void {
		$name = (string)($data['name'] ?? '');
		$query = self::arrayOrNull(value: ($data['query'] ?? null)) ?? [];
		$missing = [];
		foreach ([RegisterReferences::REGISTER => 'registers', RegisterReferences::SCHEMA => 'schemas'] as $kind => $key) {
			if (is_array($query[$key] ?? null) === false) {
				continue;
			}

			$local = [];
			foreach (array_values($query[$key]) as $reference) {
				$id = $this->references->local(kind: $kind, reference: self::reference(value: $reference));
				if ($id === null) {
					$missing[] = $kind . ' ' . self::reference(value: $reference);
					continue;
				}

				$local[] = $id;
			}

			$query[$key] = $local;
		}

		if ($missing !== []) {
			$report->skipped(what: 'view "' . $name . '"', reason: 'this instance has no ' . implode(', ', $missing));
			return;
		}

		$view = new View();
		$view->setName($name);
		$view->setDescription(self::stringOrNull(value: ($data['description'] ?? null)));
		$view->setOwner($userId);
		$view->setIsPublic(false);
		$view->setIsDefault(($data['isDefault'] ?? false) === true);
		$view->setQuery($query);
		$view->setPresentation(self::arrayOrNull(value: ($data['presentation'] ?? null)));

		try {
			$this->views->insert($view);
			$report->restored(what: 'view "' . $name . '"');
		} catch (Throwable $e) {
			$report->skipped(what: 'view "' . $name . '"', reason: 'it could not be stored: ' . $e->getMessage());
		}
	}//end restoreView()

	/**
	 * Restore one watch, or report why not.
	 *
	 * @param array<string, mixed> $data   The watch from the export.
	 * @param string               $userId The watcher on this instance.
	 * @param ImportReport         $report The report.
	 *
	 * @return void
	 */
	private function restoreWatch(array $data, string $userId, ImportReport $report): void {
		$objectUuid = (string)($data['objectUuid'] ?? '');
		$what = 'watch on object ' . $objectUuid;
		$register = $this->references->local(kind: RegisterReferences::REGISTER, reference: (string)($data['register'] ?? ''));
		$schema = $this->references->local(kind: RegisterReferences::SCHEMA, reference: (string)($data['schema'] ?? ''));
		if ($objectUuid === '' || $register === null || $schema === null) {
			$where = 'register "' . ($data['register'] ?? '') . '" with schema "' . ($data['schema'] ?? '') . '"';
			$report->skipped(what: $what, reason: 'this instance has no ' . $where);
			return;
		}

		$watch = [
			'objectUuid' => $objectUuid,
			'register' => $register,
			'schema' => $schema,
			'notify' => (($data['notify'] ?? true) !== false),
		];

		try {
			$this->follows->restoreFollow(userId: $userId, follow: $watch);
			$report->restored(what: $what);
		} catch (Throwable $e) {
			$report->skipped(what: $what, reason: 'it could not be stored: ' . $e->getMessage());
		}
	}//end restoreWatch()

	/**
	 * Restore one of the user's own notification preferences, or report why not.
	 *
	 * Only a key of a user's own preference is written, and never over a value
	 * this account already holds: a setting made here is the user's newer choice.
	 *
	 * @param array<string, mixed> $data   The preference from the export.
	 * @param string               $userId The user on this instance.
	 * @param ImportReport         $report The report.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-user-migrator/tasks.md#task-1.2
	 */
	private function restorePreference(array $data, string $userId, ImportReport $report): void {
		$key = self::reference(value: ($data['key'] ?? ''));
		$value = self::arrayOrNull(value: ($data['value'] ?? null));
		$what = 'notification preference "' . $key . '"';
		if (PreferenceKey::matches(key: $key) === false || $value === null) {
			$report->skipped(what: $what, reason: 'it is not a notification preference this instance reads');
			return;
		}

		if ($this->config === null) {
			$report->skipped(what: $what, reason: 'preferences cannot be stored on this instance');
			return;
		}

		try {
			if ($this->config->getUserValue($userId, PersonalStateReader::PREFERENCES_APP, $key, '') !== '') {
				$report->skipped(what: $what, reason: 'this account already has its own setting for it, which is kept');
				return;
			}

			$this->config->setUserValue(
				$userId,
				PersonalStateReader::PREFERENCES_APP,
				$key,
				json_encode(self::cleanPreference(value: $value), JSON_THROW_ON_ERROR)
			);
			$report->restored(what: $what);
		} catch (Throwable $e) {
			$report->skipped(what: $what, reason: 'it could not be stored: ' . $e->getMessage());
		}
	}//end restorePreference()

	/**
	 * A preference as the notification engine stores it: on or off, and the channels named.
	 *
	 * @param array<mixed> $value The preference from the export.
	 *
	 * @return array{enabled: bool, channels?: list<string>}
	 */
	private static function cleanPreference(array $value): array {
		$clean = ['enabled' => (bool)($value['enabled'] ?? true)];
		if (is_array($value['channels'] ?? null) === true) {
			$clean['channels'] = array_values(
				array_filter($value['channels'], static fn (mixed $channel): bool => is_string($channel) === true && $channel !== '')
			);
		}

		return $clean;
	}//end cleanPreference()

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

	/**
	 * A register or schema reference as a string; a non-scalar is no reference.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string
	 */
	private static function reference(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end reference()

	/**
	 * An array, or null for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>|null
	 */
	private static function arrayOrNull(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end arrayOrNull()

	/**
	 * A string, or null for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function stringOrNull(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end stringOrNull()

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
