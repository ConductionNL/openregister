<?php

/**
 * Which settings are security relevant, and which of them hold a secret.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCP\IAppConfig;
use Throwable;

/**
 * The security-relevant marker (D-6), and the snapshot it is compared on.
 *
 * The marker is a list rather than an attribute scattered through the settings
 * code, for the reason Redmine's `security_notifications: 1` is one file: the
 * question "which settings will page the beheerteam" must have one answer an
 * administrator can read, not thirty to find.
 *
 * Each entry names where the value lives, its default, whether it is a secret,
 * and the label the announcement shows. The default matters more than it
 * looks: a setting that was never stored and is then saved with its default
 * value has not changed, and treating "unset" as different from "the default"
 * would page the administrators every time somebody first opens a settings
 * page and clicks save.
 *
 * ⚠️ A SECRET IS DECIDED HERE, NOT GUESSED FROM THE VALUE. {@see isSecret()}
 * also treats any path naming a password, secret, token or key as one, so a
 * credential added to this list without the flag still is not quoted. The
 * fallback exists because the cost of the two mistakes is not symmetric: a
 * non-secret announced as "changed" costs a click, a secret quoted in a
 * notification is a credential stored in somebody's inbox.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
class SecuritySettingRegistry {
	/**
	 * The app the settings live under.
	 *
	 * @var string
	 */
	private const APP = 'openregister';

	/**
	 * Path fragments that make a setting a secret whatever the flag says.
	 *
	 * @var string[]
	 */
	private const SECRET_FRAGMENTS = ['password', 'secret', 'token', 'apikey', 'api_key', 'privatekey'];

	/**
	 * The marked settings.
	 *
	 * Key: `<blob>.<field>` for a value stored inside a JSON configuration
	 * blob, or `@<appconfig key>` for a value stored under its own key.
	 *
	 * @var array<string, array{label: string, default: mixed, secret: bool, type: string}>
	 */
	public const SETTINGS = [
		'rbac.enabled' => ['label' => 'Access control', 'default' => true, 'secret' => false, 'type' => 'json'],
		'rbac.adminOverride' => ['label' => 'Administrators bypass access control', 'default' => true, 'secret' => false, 'type' => 'json'],
		'rbac.anonymousGroup' => ['label' => 'Group for anonymous visitors', 'default' => 'public', 'secret' => false, 'type' => 'json'],
		'rbac.defaultNewUserGroup' => ['label' => 'Group for new users', 'default' => 'viewer', 'secret' => false, 'type' => 'json'],
		'multitenancy.enabled' => ['label' => 'Separation between organisations', 'default' => true, 'secret' => false, 'type' => 'json'],
		'multitenancy.adminOverride' => ['label' => 'Administrators see every organisation', 'default' => true, 'secret' => false, 'type' => 'json'],
		'multitenancy.publishedObjectsBypassMultiTenancy' => [
			'label' => 'Published records visible to every organisation',
			'default' => false,
			'secret' => false,
			'type' => 'json',
		],
		'retention.auditTrailsEnabled' => ['label' => 'Audit trail', 'default' => true, 'secret' => false, 'type' => 'json'],
		'retention.searchTrailsEnabled' => ['label' => 'Search trail', 'default' => true, 'secret' => false, 'type' => 'json'],
		'@flow_audit_enabled' => ['label' => 'Audit trail for automated flows', 'default' => false, 'secret' => false, 'type' => 'bool'],
		'@flow_kill_switch' => ['label' => 'Emergency stop for automated flows', 'default' => false, 'secret' => false, 'type' => 'bool'],
		'@' . AuditSink::CONFIG_PATH => ['label' => 'Audit trail file location', 'default' => '', 'secret' => false, 'type' => 'string'],
		'@' . ReadEventVisibility::CONFIG_KEY => ['label' => 'Who sees who read a record', 'default' => '[]', 'secret' => false, 'type' => 'string'],
		// The credentials the app still stores. A secret is announced as changed
		// and never quoted (enhanced-audit-trail, a secret is announced without
		// being shown).
		'llm.openaiConfig.apiKey' => ['label' => 'OpenAI API key', 'default' => '', 'secret' => true, 'type' => 'json'],
		'llm.fireworksConfig.apiKey' => ['label' => 'Fireworks API key', 'default' => '', 'secret' => true, 'type' => 'json'],
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Where the settings are stored.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether a setting carries the security-relevant marker.
	 *
	 * @param string $path The setting path.
	 *
	 * @return bool True when a change to it is announced.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function isSecurityRelevant(string $path): bool {
		return array_key_exists($path, self::SETTINGS);
	}//end isSecurityRelevant()

	/**
	 * Whether a setting holds a secret that must never be quoted.
	 *
	 * @param string $path The setting path.
	 *
	 * @return bool True when the flag says so, or the path names a credential.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function isSecret(string $path): bool {
		if (($this->definition(path: $path)['secret'] ?? false) === true) {
			return true;
		}

		$normalised = strtolower($path);
		foreach (self::SECRET_FRAGMENTS as $fragment) {
			if (str_contains($normalised, $fragment) === true) {
				return true;
			}
		}

		return false;
	}//end isSecret()

	/**
	 * The registry entry of a setting.
	 *
	 * @param string $path The setting path.
	 *
	 * @return array{label: string, default: mixed, secret: bool, type: string}|null The entry, or null when unregistered.
	 */
	private function definition(string $path): ?array {
		return (self::SETTINGS[$path] ?? null);
	}//end definition()

	/**
	 * The label an announcement shows for a setting.
	 *
	 * @param string $path The setting path.
	 *
	 * @return string The label, or the path itself when none is registered.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function label(string $path): string {
		return (self::SETTINGS[$path]['label'] ?? $path);
	}//end label()

	/**
	 * The current value of every marked setting, defaults filled in.
	 *
	 * Read straight from the stored configuration rather than through the
	 * settings handler's getSettings(), which also lists every group, user and
	 * organisation on the instance. A snapshot taken twice per save should not
	 * cost two directory listings.
	 *
	 * @return array<string, mixed> Path to value.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function snapshot(): array {
		$blobs = [];
		$values = [];
		foreach (array_keys(self::SETTINGS) as $path) {
			$values[$path] = $this->read(path: $path, blobs: $blobs);
		}

		return $values;
	}//end snapshot()

	/**
	 * Read one marked setting.
	 *
	 * @param string                      $path  The setting path, a key of SETTINGS.
	 * @param array<string, array<mixed>> $blobs Decoded blobs, cached per snapshot. `json_decode`
	 *                                           answers an array whose keys it read from the
	 *                                           document, so the inner shape is not narrower
	 *                                           than this and claiming it was is what the
	 *                                           by-ref check caught.
	 *
	 * @return mixed The stored value, or the default.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function read(string $path, array &$blobs): mixed {
		$default = self::SETTINGS[$path]['default'];

		try {
			if (str_starts_with($path, '@') === true) {
				return $this->readKey(path: $path);
			}

			[$blob, $field] = explode('.', $path, 2);
			$this->loadBlob(blob: $blob, blobs: $blobs);

			return self::fieldOf(values: $blobs[$blob], field: $field, default: $default);
		} catch (Throwable $unreadable) {
			return $default;
		}
	}//end read()

	/**
	 * A field of a decoded blob, following a dotted path into nested sections.
	 *
	 * @param array<mixed> $values  The decoded blob.
	 * @param string       $field   The field, `apiKey` or `openaiConfig.apiKey`.
	 * @param mixed        $default The value when the field is absent.
	 *
	 * @return mixed The stored value.
	 */
	private static function fieldOf(array $values, string $field, mixed $default): mixed {
		$value = $values;
		foreach (explode('.', $field) as $step) {
			if (is_array($value) === false || array_key_exists($step, $value) === false) {
				return $default;
			}

			$value = $value[$step];
		}

		return ($value ?? $default);
	}//end fieldOf()

	/**
	 * Decode one JSON settings blob into the per-call cache, once.
	 *
	 * @param string                              $blob  The app-config key holding the blob.
	 * @param array<string, array<mixed>> $blobs The decoded blobs read so far; a blob that is no JSON object caches as [].
	 *
	 * @return void
	 */
	private function loadBlob(string $blob, array &$blobs): void {
		if (array_key_exists($blob, $blobs) === true) {
			return;
		}

		$decoded = json_decode($this->appConfig->getValueString(self::APP, $blob, ''), true);
		$blobs[$blob] = [];
		if (is_array($decoded) === true) {
			$blobs[$blob] = $decoded;
		}
	}//end loadBlob()

	/**
	 * Read a setting stored under its own key.
	 *
	 * @param string $path The setting path: `@` and the app config key, a key of SETTINGS.
	 *
	 * @return mixed The stored value.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function readKey(string $path): mixed {
		$key = substr($path, 1);
		$default = self::SETTINGS[$path]['default'];
		if (self::SETTINGS[$path]['type'] === 'bool') {
			return $this->appConfig->getValueBool(self::APP, $key, (bool)$default);
		}

		return $this->appConfig->getValueString(self::APP, $key, (string)$default);
	}//end readKey()
}//end class
