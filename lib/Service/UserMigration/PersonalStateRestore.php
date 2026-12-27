<?php

/**
 * The import side of the personal-state migrator: restores views, watches and notification preferences.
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

use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCP\IConfig;
use OCP\UserMigration\IImportSource;

/**
 * Restores one exported view, watch or notification preference for the user on this
 * instance, and adds what happened to the import report.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
final class PersonalStateRestore {
	use ExportValues;

	/**
	 * Constructor.
	 *
	 * @param PersonalStateStores $stores The register references and the watch store.
	 * @param ViewMapperInterface $views  Stores a restored view.
	 * @param IConfig|null        $config Stores a restored notification preference.
	 */
	public function __construct(
		private readonly PersonalStateStores $stores,
		private readonly ViewMapperInterface $views,
		private readonly ?IConfig $config = null,
	) {
	}//end __construct()

	/**
	 * Restore the views, watches and notification preferences the export holds.
	 *
	 * @param IImportSource $source The export.
	 * @param string        $userId The user on this instance.
	 * @param ImportReport  $report The report to add to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function restoreAll(IImportSource $source, string $userId, ImportReport $report): void {
		$target = new ImportTarget(userId: $userId, report: $report);
		foreach (self::listIn(source: $source, path: PersonalStateMigrator::VIEWS) as $view) {
			$this->restoreView(data: $view, target: $target);
		}

		foreach (self::listIn(source: $source, path: PersonalStateMigrator::WATCHES) as $watch) {
			$this->restoreWatch(data: $watch, target: $target);
		}

		foreach (self::listIn(source: $source, path: PersonalStateMigrator::NOTIFICATION_PREFERENCES) as $preference) {
			$this->restorePreference(data: $preference, target: $target);
		}
	}//end restoreAll()

	/**
	 * Restore one view, or report why not.
	 *
	 * @param array<string, mixed> $data   The view from the export.
	 * @param ImportTarget         $target The user on this instance and the report.
	 *
	 * @return void
	 */
	private function restoreView(array $data, ImportTarget $target): void {
		$what = 'view "' . (string)($data['name'] ?? '') . '"';
		[$query, $missing] = $this->localQuery(query: (self::arrayOrNull(value: ($data['query'] ?? null)) ?? []));
		if ($missing !== []) {
			$target->report->skipped(what: $what, reason: 'this instance has no ' . implode(', ', $missing));
			return;
		}

		$view = self::newView(data: (['query' => $query] + $data), owner: $target->userId);
		$target->store(what: $what, store: fn (): ?string => $this->insertView(view: $view));
	}//end restoreView()

	/**
	 * Store a restored view.
	 *
	 * @param View $view The view.
	 *
	 * @return null Stored; a failure throws.
	 */
	private function insertView(View $view): null {
		$this->views->insert($view);
		return null;
	}//end insertView()

	/**
	 * A view's query with its register and schema slugs resolved on this instance, and the references it has not.
	 *
	 * @param array<mixed> $query The view's query from the export.
	 *
	 * @return array{0: array<mixed>, 1: list<string>}
	 */
	private function localQuery(array $query): array {
		$missing = [];
		foreach (RegisterReferences::QUERY_KEYS as $kind => $key) {
			if (is_array($query[$key] ?? null) === true) {
				[$query[$key], $absent] = $this->localReferences(kind: $kind, references: array_values($query[$key]));
				$missing = array_merge($missing, $absent);
			}
		}

		return [$query, $missing];
	}//end localQuery()

	/**
	 * Register or schema slugs resolved on this instance, and those it has not, each named with its kind.
	 *
	 * @param string       $kind       RegisterReferences::REGISTER or RegisterReferences::SCHEMA.
	 * @param list<mixed>  $references The slugs from the export.
	 *
	 * @return array{0: list<mixed>, 1: list<string>}
	 */
	private function localReferences(string $kind, array $references): array {
		$local = [];
		$missing = [];
		foreach ($references as $reference) {
			$id = $this->stores->references->local(kind: $kind, reference: self::reference(value: $reference));
			if ($id === null) {
				$missing[] = $kind . ' ' . self::reference(value: $reference);
				continue;
			}

			$local[] = $id;
		}

		return [$local, $missing];
	}//end localReferences()

	/**
	 * A private view for the user, built from the export's view.
	 *
	 * @param array<string, mixed> $data  The view from the export, its query already resolved here.
	 * @param string               $owner The user on this instance.
	 *
	 * @return View
	 */
	private static function newView(array $data, string $owner): View {
		$view = new View();
		$view->setName((string)($data['name'] ?? ''));
		$view->setDescription(self::stringOrNull(value: ($data['description'] ?? null)));
		$view->setOwner($owner);
		$view->setIsPublic(false);
		$view->setIsDefault(($data['isDefault'] ?? false) === true);
		$view->setQuery($data['query']);
		$view->setPresentation(self::arrayOrNull(value: ($data['presentation'] ?? null)));
		return $view;
	}//end newView()

	/**
	 * Restore one watch, or report why not.
	 *
	 * @param array<string, mixed> $data   The watch from the export.
	 * @param ImportTarget         $target The user on this instance and the report.
	 *
	 * @return void
	 */
	private function restoreWatch(array $data, ImportTarget $target): void {
		$what = 'watch on object ' . (string)($data['objectUuid'] ?? '');
		$watch = $this->localWatch(data: $data);
		if ($watch === null) {
			$where = 'register "' . ($data['register'] ?? '') . '" with schema "' . ($data['schema'] ?? '') . '"';
			$target->report->skipped(what: $what, reason: 'this instance has no ' . $where);
			return;
		}

		$target->store(what: $what, store: fn (): ?string => $this->restoreFollow(userId: $target->userId, watch: $watch));
	}//end restoreWatch()

	/**
	 * Store a restored watch.
	 *
	 * @param string                                                                 $userId The user on this instance.
	 * @param array{objectUuid: string, register: string, schema: string, notify: bool} $watch  The watch, resolved here.
	 *
	 * @return null Stored; a failure throws.
	 */
	private function restoreFollow(string $userId, array $watch): null {
		$this->stores->follows->restoreFollow(userId: $userId, follow: $watch);
		return null;
	}//end restoreFollow()

	/**
	 * A watch from the export with its register and schema resolved on this instance, or null when it cannot be.
	 *
	 * @param array<string, mixed> $data The watch from the export.
	 *
	 * @return array{objectUuid: string, register: string, schema: string, notify: bool}|null
	 */
	private function localWatch(array $data): ?array {
		$objectUuid = (string)($data['objectUuid'] ?? '');
		$register = $this->stores->references->local(kind: RegisterReferences::REGISTER, reference: (string)($data['register'] ?? ''));
		$schema = $this->stores->references->local(kind: RegisterReferences::SCHEMA, reference: (string)($data['schema'] ?? ''));
		if ($objectUuid === '' || $register === null || $schema === null) {
			return null;
		}

		return [
			'objectUuid' => $objectUuid,
			'register' => $register,
			'schema' => $schema,
			'notify' => (($data['notify'] ?? true) !== false),
		];
	}//end localWatch()

	/**
	 * Restore one of the user's own notification preferences, or report why not.
	 *
	 * Only a key of a user's own preference is written, and never over a value
	 * this account already holds: a setting made here is the user's newer choice.
	 *
	 * @param array<string, mixed> $data   The preference from the export.
	 * @param ImportTarget         $target The user on this instance and the report.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-user-migrator/tasks.md#task-1.2
	 */
	private function restorePreference(array $data, ImportTarget $target): void {
		[$key, $value] = self::preferenceIn(data: $data);
		$what = 'notification preference "' . $key . '"';
		if (PreferenceKey::matches(key: $key) === false || $value === null) {
			$target->report->skipped(what: $what, reason: 'it is not a notification preference this instance reads');
			return;
		}

		$target->store(what: $what, store: fn (): ?string => $this->storePreference(userId: $target->userId, data: $data));
	}//end restorePreference()

	/**
	 * Store one of the user's own notification preferences unless this account already set it.
	 *
	 * @param string               $userId The user on this instance.
	 * @param array<string, mixed> $data   The preference from the export, its key and value already checked.
	 *
	 * @return string|null Null when stored, or why it was not.
	 */
	private function storePreference(string $userId, array $data): ?string {
		$config = $this->config;
		if ($config === null) {
			return 'preferences cannot be stored on this instance';
		}

		[$key, $value] = self::preferenceIn(data: $data);
		if ($config->getUserValue($userId, PersonalStateReader::PREFERENCES_APP, $key, '') !== '') {
			return 'this account already has its own setting for it, which is kept';
		}

		$stored = json_encode(self::cleanPreference(value: ($value ?? [])), JSON_THROW_ON_ERROR);
		$config->setUserValue($userId, PersonalStateReader::PREFERENCES_APP, $key, $stored);
		return null;
	}//end storePreference()

	/**
	 * The key and value of a preference from the export.
	 *
	 * @param array<string, mixed> $data The preference from the export.
	 *
	 * @return array{0: string, 1: array<mixed>|null}
	 */
	private static function preferenceIn(array $data): array {
		return [self::reference(value: ($data['key'] ?? '')), self::arrayOrNull(value: ($data['value'] ?? null))];
	}//end preferenceIn()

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

}//end class
