<?php

/**
 * OpenRegister Example Set Config Shape
 *
 * Checks the app config entries and per-user preferences of one fragment of an
 * example set: each for the fragment's own app, with a value it can write. The
 * set's own file (OpenRegister's) may also name a Nextcloud-shipped app and key
 * on the list of ExampleSetNextcloudSettings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-is-gathered-from-every-enabled-app-in-a-declared-order-req-exs-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * The app config and preferences of one fragment, for one app and file.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-config-entry-may-name-its-type
 */
class ExampleSetConfigShape {

	/**
	 * How a refusal names an integer or boolean entry.
	 *
	 * @var array<string, string>
	 */
	private const VALUE_NOUN = ['int' => 'an integer', 'bool' => 'a boolean'];

	/**
	 * Constructor.
	 *
	 * @param string $app  The app that ships the fragment.
	 * @param string $file The fragment file, for messages.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly string $app,
		private readonly string $file,
	) {
	}//end __construct()

	/**
	 * One app config entry, for the fragment's own app.
	 *
	 * @param int|string $index The entry's position, for messages.
	 * @param mixed      $entry The declared entry.
	 *
	 * @return array{key: string, value: mixed, generate: bool, type: string, atLeast: bool, app?: string} `app` only
	 *                                                                                             for a listed
	 *                                                                                             Nextcloud app.
	 *
	 * @throws ExampleSetException When the entry names another app, lacks a key, has no value to write, or a type it
	 *                             cannot write or whose value does not fit.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-config-entry-may-name-its-type
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public function appConfig(int|string $index, mixed $entry): array {
		$entry = (array) $entry;
		$this->refuseAppConfig(index: $index, entry: $entry);
		$type = $this->appConfigType(index: (int) $index, entry: $entry);

		return [
			'key'      => $entry['key'],
			'value'    => $this->appConfigValue(type: $type, value: ($entry['value'] ?? '')),
			'generate' => $this->generates(entry: $entry),
			'type'     => $type,
			'atLeast'  => $this->appConfigFloor(index: (int) $index, entry: $entry),
		] + $this->foreignApp(entry: $entry);
	}//end appConfig()

	/**
	 * A boolean entry's value as `true` or `false`; any other type's value as declared.
	 *
	 * @param string $type  The entry's type.
	 * @param mixed  $value The declared value.
	 *
	 * @return mixed
	 */
	private function appConfigValue(string $type, mixed $value): mixed {
		if ($type !== 'bool') {
			return $value;
		}

		return ['false', 'true'][(int) in_array($value, [true, 'true', '1'], true)];
	}//end appConfigValue()

	/**
	 * `app` => the app an entry names when it is not the fragment's own, else nothing.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return array<string, string>
	 */
	private function foreignApp(array $entry): array {
		if ($this->ownApp(entry: $entry) === true) {
			return [];
		}

		return ['app' => (string) $entry['app']];
	}//end foreignApp()

	/**
	 * Refuse an app config entry for another app, or one without a key and a value to write.
	 *
	 * @param int|string           $index The entry's position, for messages.
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return void
	 *
	 * @throws ExampleSetException When the entry names another app, or lacks a key or a value.
	 */
	private function refuseAppConfig(int|string $index, array $entry): void {
		if ($this->ownApp(entry: $entry) === false && $this->listedAppConfig(entry: $entry) === null) {
			throw new ExampleSetException($this->file.': app config '.$index.' is for "'.$entry['app'].'"; a fragment sets only its own app\'s config.');
		}

		if ($this->writable(entry: $entry) === false) {
			throw new ExampleSetException($this->file.': app config '.$index.' needs a key and a value, or generate: true.');
		}
	}//end refuseAppConfig()

	/**
	 * Whether an app config entry has a key and a value to write, or is generated.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool
	 */
	private function writable(array $entry): bool {
		return is_string($entry['key'] ?? null) === true && $entry['key'] !== ''
			&& ($this->generates(entry: $entry) === true || is_scalar($entry['value'] ?? null) === true);
	}//end writable()

	/**
	 * Whether the set generates an app config entry's value.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool
	 */
	private function generates(array $entry): bool {
		return ($entry['generate'] ?? false) === true;
	}//end generates()

	/**
	 * Whether an app config entry is a floor (`atLeast`): a running counter the set raises to its value but never
	 * lowers, which the app may move on after the install.
	 *
	 * @param int                  $index The entry's position, for messages.
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool
	 *
	 * @throws ExampleSetException When a floor is not a written integer.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-integer-app-config-entry-may-be-a-floor
	 */
	private function appConfigFloor(int $index, array $entry): bool {
		if (($entry['atLeast'] ?? false) !== true) {
			return false;
		}

		if ($this->generates(entry: $entry) === true || (string) ($entry['type'] ?? 'string') !== 'int') {
			throw new ExampleSetException($this->file.': app config '.$index.' ("'.(string) $entry['key'].'") is atLeast; only a written int can be a floor.');
		}

		return true;
	}//end appConfigFloor()

	/**
	 * The type an app config entry is written with: `string`, or `int` for a key its app reads as an integer.
	 *
	 * @param int                  $index The entry's position, for messages.
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return string
	 *
	 * @throws ExampleSetException When the type is not one a set writes, or an integer's value is no integer.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-config-entry-may-name-its-type
	 */
	private function appConfigType(int $index, array $entry): string {
		$listed = $this->listedAppConfig(entry: $entry);
		$type   = (string) ($entry['type'] ?? ($listed ?? 'string'));
		if (in_array($type, ['string', 'int', 'bool'], true) === false) {
			throw new ExampleSetException($this->file.': app config '.$index.' has type "'.$type.'"; a set writes string, int or bool.');
		}

		if ($listed !== null && $this->ownApp(entry: $entry) === false && $type !== $listed) {
			$where = $this->file.': app config '.$index.' ("'.(string) $entry['key'].'")';
			throw new ExampleSetException($where.' is kept as '.$listed.' by Nextcloud, not '.$type.'.');
		}

		$this->refuseValueOfType(index: $index, entry: $entry, type: $type);

		return $type;
	}//end appConfigType()

	/**
	 * Refuse an integer or boolean entry whose value is not of its type.
	 *
	 * @param int                  $index The entry's position, for messages.
	 * @param array<string, mixed> $entry The declared entry.
	 * @param string               $type  The entry's type.
	 *
	 * @return void
	 *
	 * @throws ExampleSetException When the value does not fit the type.
	 */
	private function refuseValueOfType(int $index, array $entry, string $type): void {
		$problem = $this->valueProblem(entry: $entry, type: $type);
		if ($problem !== '') {
			throw new ExampleSetException($this->file.': app config '.$index.' ("'.(string) $entry['key'].'") is '.$problem.'.');
		}
	}//end refuseValueOfType()

	/**
	 * What is wrong with an entry's value for its type, or an empty string when nothing is.
	 *
	 * A generated value is text, so only a boolean entry refuses it. A declared
	 * integer or boolean must hold a value of its type; a string takes anything.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 * @param string               $type  The entry's type.
	 *
	 * @return string The problem, read after "is", or an empty string.
	 */
	private function valueProblem(array $entry, string $type): string {
		$generated = $this->generates(entry: $entry);
		if ($generated === true && $type === 'bool') {
			return 'a boolean; a set generates only text';
		}

		$fits = ['int' => $this->integerValue(entry: $entry), 'bool' => $this->booleanValue(entry: $entry)];
		if ($generated === true || ($fits[$type] ?? true) === true) {
			return '';
		}

		return self::VALUE_NOUN[$type].'; its value is not';
	}//end valueProblem()

	/**
	 * Whether the entry's value is a boolean, written as one or as text.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool True when the value is a boolean.
	 */
	private function booleanValue(array $entry): bool {
		return in_array(($entry['value'] ?? null), [true, false, 'true', 'false', '1', '0'], true);
	}//end booleanValue()

	/**
	 * The type of a listed Nextcloud app config key the entry names, when this is the set's own file; else null.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return string|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExampleSetNextcloudSettings is a fixed list.
	 */
	private function listedAppConfig(array $entry): ?string {
		return ExampleSetNextcloudSettings::appConfigTypeIn(fragmentApp: $this->app, entry: $entry);
	}//end listedAppConfig()

	/**
	 * Whether an app config entry's value is an integer, or a placeholder that becomes one.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool
	 */
	private function integerValue(array $entry): bool {
		return preg_match('/^(-?\d+|\{\{[^{}]+\}\})$/', (string) ($entry['value'] ?? '')) === 1;
	}//end integerValue()

	/**
	 * One per-user preference, for the fragment's own app.
	 *
	 * @param int|string $index The entry's position, for messages.
	 * @param mixed      $entry The declared entry.
	 *
	 * @return array{user: string, key: string, value: string, everyone?: true, app?: string} `everyone` only when
	 *                                                                                      declared, `app` only for a
	 *                                                                                      listed Nextcloud app.
	 *
	 * @throws ExampleSetException When the entry names another app, or lacks a user, a key or a value.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-a-user-preference-may-be-for-every-account-of-the-set-req-exs-030
	 */
	public function userPreference(int|string $index, mixed $entry): array {
		$entry = (array) $entry;
		if ($this->ownApp(entry: $entry) === false && $this->listedPreference(entry: $entry) === false) {
			throw new ExampleSetException(
				$this->file.': user preference '.$index.' is for "'.$entry['app'].'"; a fragment sets only its own app\'s preferences.'
			);
		}

		if ($this->hasPreference(entry: $entry) === false) {
			throw new ExampleSetException($this->file.': user preference '.$index.' needs a user, a key and a value.');
		}

		if ($this->forEveryone(entry: $entry) === true) {
			return ['user' => '', 'key' => $entry['key'], 'value' => (string) $entry['value'], 'everyone' => true] + $this->foreignApp(entry: $entry);
		}

		return ['user' => $entry['user'], 'key' => $entry['key'], 'value' => (string) $entry['value']] + $this->foreignApp(entry: $entry);
	}//end userPreference()

	/**
	 * Whether a preference is for every account of the set rather than one named user.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool
	 */
	private function forEveryone(array $entry): bool {
		return ($entry['everyone'] ?? false) === true;
	}//end forEveryone()

	/**
	 * Whether a preference names a listed Nextcloud app and key, and this is the set's own file.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExampleSetNextcloudSettings is a fixed list.
	 */
	private function listedPreference(array $entry): bool {
		return ExampleSetNextcloudSettings::allowsPreferenceIn(fragmentApp: $this->app, entry: $entry);
	}//end listedPreference()

	/**
	 * Whether a preference names a user and a key, and has a value.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool
	 */
	private function hasPreference(array $entry): bool {
		return ($this->forEveryone(entry: $entry) === true || $this->isNonEmptyString(value: ($entry['user'] ?? null)) === true)
			&& $this->isNonEmptyString(value: ($entry['key'] ?? null)) === true
			&& is_scalar($entry['value'] ?? null) === true;
	}//end hasPreference()

	/**
	 * Whether a value is a string with something in it.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isNonEmptyString(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isNonEmptyString()

	/**
	 * Whether an entry is for the fragment's own app: it names none, or names that app.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool
	 */
	private function ownApp(array $entry): bool {
		return (string) ($entry['app'] ?? $this->app) === $this->app;
	}//end ownApp()
}//end class
