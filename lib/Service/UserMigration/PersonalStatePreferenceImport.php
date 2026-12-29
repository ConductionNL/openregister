<?php

/**
 * The notification preferences a user migration brings in.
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

use OCP\IConfig;

/**
 * Restores the notification preferences of an imported personal state; a
 * preference the account already set here is kept.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
final class PersonalStatePreferenceImport
{

	/**
	 * Build the preference import.
	 *
	 * @param IConfig|null $config The user config the preferences are stored in; none can be stored without it.
	 */
	public function __construct(
		private readonly ?IConfig $config,
	) {
	}//end __construct()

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
	public function restorePreference(array $data, ImportTarget $target): void {
		[$key, $value] = $this->preferenceIn(data: $data);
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

		[$key, $value] = $this->preferenceIn(data: $data);
		if ($config->getUserValue($userId, PersonalStateReader::PREFERENCES_APP, $key, '') !== '') {
			return 'this account already has its own setting for it, which is kept';
		}

		$stored = json_encode($this->cleanPreference(value: ($value ?? [])), JSON_THROW_ON_ERROR);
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
	private function preferenceIn(array $data): array {
		return [$this->reference(value: ($data['key'] ?? '')), $this->arrayOrNull(value: ($data['value'] ?? null))];
	}//end preferenceIn()

	/**
	 * A preference as the notification engine stores it: on or off, and the channels named.
	 *
	 * @param array<mixed> $value The preference from the export.
	 *
	 * @return array{enabled: bool, channels?: list<string>}
	 */
	private function cleanPreference(array $value): array {
		$clean = ['enabled' => (bool)($value['enabled'] ?? true)];
		if (is_array($value['channels'] ?? null) === true) {
			$clean['channels'] = array_values(
				array_filter($value['channels'], static fn (mixed $channel): bool => is_string($channel) === true && $channel !== '')
			);
		}

		return $clean;
	}//end cleanPreference()

	/**
	 * A stored reference as a string; anything but a scalar reads as empty.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string
	 */
	private function reference(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end reference()

	/**
	 * A value when it is an array, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array|null
	 */
	private function arrayOrNull(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end arrayOrNull()
}//end class
