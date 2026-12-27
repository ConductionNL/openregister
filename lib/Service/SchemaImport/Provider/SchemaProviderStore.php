<?php

/**
 * OpenRegister Schema Import — SchemaProviderStore.
 *
 * Keeps the schema providers in app config: one JSON list under
 * schema_providers (lazy), each credential under its own sensitive key
 * schema_provider_secret_<id>. Presets come from SchemaProviderPresets and
 * are merged over the stored list at read time; for a preset only the
 * enabled state and the credential are stored. Nothing outside this class
 * reads a credential key (design.md section 3.1).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Provider
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Provider;

use InvalidArgumentException;
use OCA\OpenRegister\Service\SchemaImport\Check\SchemaSourceCheck;
use OCP\IAppConfig;

/**
 * App-config store of schema providers and their credentials.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
class SchemaProviderStore {

	/**
	 * The app id.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * The key of the provider list.
	 *
	 * @var string
	 */
	public const LIST_KEY = 'schema_providers';

	/**
	 * The prefix of a provider's credential key.
	 *
	 * @var string
	 */
	public const SECRET_PREFIX = 'schema_provider_secret_';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param SchemaProviderPresets $presets The preset declarations.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly SchemaProviderPresets $presets,
	) {
	}//end __construct()

	/**
	 * Every provider: presets first, then custom ones in stored order.
	 *
	 * @param bool $includeDisabled False to leave out disabled providers.
	 *
	 * @return array<int, SchemaProvider> The providers, without credentials.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An admin sees disabled providers, a user does not.
	 * @SuppressWarnings(PHPMD.StaticAccess) SchemaProvider::fromArray is the value object's validating constructor.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function list(bool $includeDisabled = true): array {
		$stored = $this->storedRecords();
		$out = array_merge($this->presetStates(stored: $stored), $this->customProviders(stored: $stored));
		if ($includeDisabled === true) {
			return $out;
		}

		return array_values(array_filter($out, static fn (SchemaProvider $provider): bool => $provider->enabled === true));
	}//end list()

	/**
	 * Every preset with its stored enabled state and credential flag.
	 *
	 * @param array<string, array<string, mixed>> $stored The stored records.
	 *
	 * @return array<int, SchemaProvider> The presets.
	 */
	private function presetStates(array $stored): array {
		$out = [];
		foreach ($this->presets->all() as $id => $preset) {
			$enabled = (bool)($stored[$id]['enabled'] ?? $preset->enabled);
			$out[] = $preset->withState(enabled: $enabled, hasSecret: $this->hasSecret(id: $id));
		}

		return $out;
	}//end presetStates()

	/**
	 * Every stored custom provider with its credential flag. A record a release no longer accepts is skipped, not fatal.
	 *
	 * @param array<string, array<string, mixed>> $stored The stored records.
	 *
	 * @return array<int, SchemaProvider> The custom providers.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchemaProvider::fromArray is the value object's validating constructor.
	 */
	private function customProviders(array $stored): array {
		$out = [];
		foreach (array_diff_key($stored, $this->presets->all()) as $record) {
			try {
				$provider = SchemaProvider::fromArray(data: $record);
			} catch (InvalidArgumentException) {
				continue;
			}

			$out[] = $provider->withState(enabled: $provider->enabled, hasSecret: $this->hasSecret(id: $provider->id));
		}

		return $out;
	}//end customProviders()

	/**
	 * The nightly check for the admin section: whether it is on, when it last ran and its counts per provider.
	 *
	 * @return array{enabled: bool, lastRun: string|null, providers: array<string, mixed>} The state.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function nightlyCheck(): array {
		$summary = json_decode($this->appConfig->getValueString('openregister', SchemaSourceCheck::SUMMARY, '{}'), true);
		if (is_array($summary) === false) {
			$summary = [];
		}

		$lastRun = null;
		if (is_string($summary['at'] ?? null) === true) {
			$lastRun = $summary['at'];
		}

		return [
			'enabled' => $this->appConfig->getValueString('openregister', SchemaSourceCheck::SETTING, 'true') !== 'false',
			'lastRun' => $lastRun,
			'providers' => (array) ($summary['providers'] ?? []),
		];
	}//end nightlyCheck()

	/**
	 * Switch the nightly check on or off and answer the new state.
	 *
	 * @param bool $enabled Whether the nightly check runs.
	 *
	 * @return array{enabled: bool, lastRun: string|null, providers: array<string, mixed>} The state.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The admin switch is a boolean setting.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function setNightlyCheck(bool $enabled): array {
		$value = 'false';
		if ($enabled === true) {
			$value = 'true';
		}

		$this->appConfig->setValueString('openregister', SchemaSourceCheck::SETTING, $value);

		return $this->nightlyCheck();
	}//end setNightlyCheck()

	/**
	 * One provider by id, disabled ones included, or null.
	 *
	 * @param string $id The provider id.
	 *
	 * @return SchemaProvider|null The provider.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function get(string $id): ?SchemaProvider {
		foreach ($this->list() as $provider) {
			if ($provider->id === $id) {
				return $provider;
			}
		}

		return null;
	}//end get()

	/**
	 * Create or update a provider. For a preset only 'enabled' may change:
	 * any other field that differs from the declaration is refused.
	 *
	 * @param array<string, mixed> $data The record (for a preset: at least id).
	 * @param string|null $secret Null keeps the credential, '' removes it, else it is stored.
	 *
	 * @return SchemaProvider The provider as now stored.
	 *
	 * @throws InvalidArgumentException When a field is invalid or a preset field would change; the message names the field.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function save(array $data, ?string $secret = null): SchemaProvider {
		$id = trim((string)($data['id'] ?? ''));
		$stored = $this->storedRecords();
		$preset = $this->presets->get($id);

		$record = $this->recordToStore(preset: $preset, data: $data);
		$id = (string)$record['id'];
		$stored[$id] = $record;

		$this->writeRecords(records: $stored);
		$this->writeSecret(id: $id, secret: $secret);

		return $this->get(id: $id) ?? throw new InvalidArgumentException('id: the provider could not be read back');
	}//end save()

	/**
	 * Remove a custom provider and its credential.
	 *
	 * @param string $id The provider id.
	 *
	 * @return bool True when a provider was removed, false when none existed.
	 *
	 * @throws InvalidArgumentException When the id is a preset.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function delete(string $id): bool {
		if ($this->presets->get($id) !== null) {
			throw new InvalidArgumentException('id: a preset provider cannot be removed, only turned off');
		}

		$stored = $this->storedRecords();
		if (isset($stored[$id]) === false) {
			return false;
		}

		unset($stored[$id]);
		$this->writeRecords(records: $stored);
		$this->appConfig->deleteKey(self::APP_ID, self::SECRET_PREFIX . $id);

		return true;
	}//end delete()

	/**
	 * The stored credential of a provider, or null. Only the fetcher calls this.
	 *
	 * @param string $id The provider id.
	 *
	 * @return string|null The credential.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function secretFor(string $id): ?string {
		$secret = $this->appConfig->getValueString(self::APP_ID, self::SECRET_PREFIX . $id, '');

		if ($secret === '') {
			return null;
		}

		return $secret;
	}//end secretFor()

	/**
	 * The record to store: for a preset only id and enabled, for a custom
	 * provider the validated whole record without the credential flag.
	 *
	 * @param SchemaProvider|null $preset The preset declaration, or null.
	 * @param array<string, mixed> $data The requested record.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @throws InvalidArgumentException When a field is invalid.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchemaProvider::fromArray is the value object's validating constructor.
	 */
	private function recordToStore(?SchemaProvider $preset, array $data): array {
		if ($preset !== null) {
			$this->assertPresetUnchanged(preset: $preset, data: $data);
			$enabled = (bool)($data['enabled'] ?? $this->storedRecords()[$preset->id]['enabled'] ?? $preset->enabled);

			return ['id' => $preset->id, 'enabled' => $enabled];
		}

		$record = SchemaProvider::fromArray(data: $data)->toArray();
		unset($record['hasSecret']);

		return $record;
	}//end recordToStore()

	/**
	 * Refuse a change to anything but 'enabled' on a preset.
	 *
	 * @param SchemaProvider $preset The declaration.
	 * @param array<string, mixed> $data The requested record.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException Naming the first changed field.
	 */
	private function assertPresetUnchanged(SchemaProvider $preset, array $data): void {
		$declared = $preset->toArray();
		foreach ($data as $field => $value) {
			if (in_array($field, ['id', 'enabled', 'hasSecret', 'secret'], true) === true) {
				continue;
			}

			if (array_key_exists($field, $declared) === false) {
				throw new InvalidArgumentException($field . ': not a provider field');
			}

			$changed = $this->changedField(field: (string)$field, pair: [$declared[$field], $value]);
			if ($changed !== '') {
				throw new InvalidArgumentException($changed . ': a preset provider cannot be changed, only turned on or off');
			}
		}
	}//end assertPresetUnchanged()

	/**
	 * The name of the first changed path of one preset field, or '' when it is unchanged.
	 * A config object is compared key by key, so a request may repeat part of it.
	 *
	 * @param string $field The field.
	 * @param array{0: mixed, 1: mixed} $pair The declared and the requested value.
	 *
	 * @return string The changed path (field or config.key), '' when unchanged.
	 */
	private function changedField(string $field, array $pair): string {
		[$declared, $value] = $pair;
		if ($field === 'config' && is_array($value) === true) {
			return $this->changedKey(pair: [(array)$declared, $value]);
		}

		if ($declared === $value) {
			return '';
		}

		return $field;
	}//end changedField()

	/**
	 * The first requested config key whose value differs from the declared map, as 'config.<key>', or ''.
	 *
	 * @param array{0: array<mixed>, 1: array<mixed>} $pair The declared and the requested map.
	 *
	 * @return string The path.
	 */
	private function changedKey(array $pair): string {
		[$declared, $value] = $pair;
		foreach ($value as $key => $item) {
			if (($declared[$key] ?? null) !== $item) {
				return 'config.' . $key;
			}
		}

		return '';
	}//end changedKey()

	/**
	 * The stored records keyed by id.
	 *
	 * @return array<string, array<string, mixed>> The records.
	 */
	private function storedRecords(): array {
		$raw = $this->appConfig->getValueString(self::APP_ID, self::LIST_KEY, '[]', lazy: true);
		$decoded = json_decode($raw, true);
		$out = [];
		if (is_array($decoded) === false) {
			return $out;
		}

		foreach ($decoded as $record) {
			if (is_array($record) === true && is_string($record['id'] ?? null) === true) {
				$out[$record['id']] = $record;
			}
		}

		return $out;
	}//end storedRecords()

	/**
	 * Write the records back as one JSON list.
	 *
	 * @param array<string, array<string, mixed>> $records The records.
	 *
	 * @return void
	 */
	private function writeRecords(array $records): void {
		$this->appConfig->setValueString(
			self::APP_ID,
			self::LIST_KEY,
			(string)json_encode(array_values($records), JSON_UNESCAPED_SLASHES),
			lazy: true
		);
	}//end writeRecords()

	/**
	 * Keep, remove or store a credential under its sensitive key.
	 *
	 * @param string $id The provider id.
	 * @param string|null $secret Null keeps it, '' removes it, else it is stored.
	 *
	 * @return void
	 */
	private function writeSecret(string $id, ?string $secret): void {
		if ($secret === null) {
			return;
		}

		if ($secret === '') {
			$this->appConfig->deleteKey(self::APP_ID, self::SECRET_PREFIX . $id);
			return;
		}

		$this->appConfig->setValueString(self::APP_ID, self::SECRET_PREFIX . $id, $secret, sensitive: true);
	}//end writeSecret()

	/**
	 * Whether a credential is stored, without reading it out.
	 *
	 * @param string $id The provider id.
	 *
	 * @return bool True when stored.
	 */
	private function hasSecret(string $id): bool {
		return $this->appConfig->hasKey(self::APP_ID, self::SECRET_PREFIX . $id);
	}//end hasSecret()

}//end class
