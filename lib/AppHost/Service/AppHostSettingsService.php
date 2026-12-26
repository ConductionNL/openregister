<?php

/**
 * OpenRegister AppHost — Generic Settings Service
 *
 * Engine-owned generalisation of the per-app `SettingsService`: resolves an
 * app's register/schema binding from IAppConfig, reports whether OpenRegister
 * is available, and (re)imports the app's register JSON / `register.d/`
 * fragments through OpenRegister's ConfigurationService.
 *
 * Parameterised by the CALLING (leaf) app id, supplied via the alias closure
 * in {@see \OCA\OpenRegister\AppHost\Bootstrap::register()}; one instance per
 * leaf app. App-specific config-key maps are overridable via the protected
 * {@see configKeys()} hook.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Generic settings service for AppHost-adopting apps.
 *
 * Behavioural parity with the bespoke per-app `SettingsService`:
 *   - `getSettings()`   → flat config map + `openregisters` + `isAdmin`.
 *   - `updateSettings()`→ writes configured keys, returns refreshed settings.
 *   - `loadConfiguration()` → imports register JSON via ConfigurationService.
 *
 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
 */
class AppHostSettingsService {
	/**
	 * Default configuration keys managed for an AppHost leaf app.
	 *
	 * @var array<int, string>
	 */
	protected const DEFAULT_CONFIG_KEYS = ['register'];

	/**
	 * The resolved feature declarations, for this request only.
	 *
	 * Resolving them reads the register JSON and its fragments off disk, and
	 * `isFeatureEnabled()` is meant to be callable inside a guard.
	 *
	 * @var array<int, mixed>|null
	 */
	private ?array $featureDeclarations = null;

	/**
	 * App config store.
	 *
	 * @var IAppConfig
	 */
	protected readonly IAppConfig $appConfig;

	/**
	 * App manager (OR availability).
	 *
	 * @var IAppManager
	 */
	protected readonly IAppManager $appManager;

	/**
	 * DI container (lazy OR service resolution).
	 *
	 * @var ContainerInterface
	 */
	protected readonly ContainerInterface $container;

	/**
	 * PSR logger.
	 *
	 * @var LoggerInterface
	 */
	protected readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * The group manager and user session decide the admin check, so they stay
	 * direct parameters rather than part of the platform bundle.
	 *
	 * @param string $appId The calling (leaf) app id.
	 * @param AppHostSettingsServices $services Config store, app manager, container and logger.
	 * @param IGroupManager $groupManager Group manager (admin check).
	 * @param IUserSession $userSession Current user session.
	 */
	public function __construct(
		protected readonly string $appId,
		AppHostSettingsServices $services,
		protected readonly IGroupManager $groupManager,
		protected readonly IUserSession $userSession,
	) {
		$this->appConfig = $services->appConfig;
		$this->appManager = $services->appManager;
		$this->container = $services->container;
		$this->logger = $services->logger;
	}//end __construct()

	/**
	 * Configuration keys this service manages.
	 *
	 * Overridable hook: an app with extra config keys subclasses this service
	 * and widens the list. Defaults to `['register']`, matching the fleet.
	 *
	 * @return array<int, string>
	 */
	protected function configKeys(): array {
		return static::DEFAULT_CONFIG_KEYS;
	}//end configKeys()

	/**
	 * Whether OpenRegister is installed and enabled.
	 *
	 * @return bool
	 */
	public function isOpenRegisterAvailable(): bool {
		return $this->appManager->isInstalled('openregister');
	}//end isOpenRegisterAvailable()

	/**
	 * Retrieve all current settings.
	 *
	 * Returns the configured keys plus `openregisters` (availability) and
	 * `isAdmin`. The controller strips admin-sensitive keys for non-admins;
	 * this method does not — it is the controller's gating responsibility.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
	 */
	public function getSettings(): array {
		$settings = [];
		foreach ($this->configKeys() as $key) {
			$settings[$key] = $this->appConfig->getValueString($this->appId, $key, '');
		}

		$user = $this->userSession->getUser();
		$isAdmin = ($user !== null && $this->groupManager->isAdmin($user->getUID()));

		return array_merge(
			$settings,
			[
				'openregisters' => $this->isOpenRegisterAvailable(),
				'isAdmin' => $isAdmin,
			]
		);
	}//end getSettings()

	/**
	 * Update the managed settings with the provided data.
	 *
	 * Only keys in {@see configKeys()} are written; unknown keys are ignored.
	 *
	 * @param array<string, mixed> $data Submitted data.
	 *
	 * @return array<string, mixed> Refreshed settings.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
	 */
	public function updateSettings(array $data): array {
		// Read BEFORE the write, because after it there is nothing to compare
		// against: `IAppConfig` has no history, so the old value exists only
		// in this variable and only for the next three lines (ledger row
		// Q10.13).
		$before = $this->getSettings();

		foreach ($this->configKeys() as $key) {
			if (isset($data[$key]) === true) {
				$this->appConfig->setValueString($this->appId, $key, (string)$data[$key]);
			}
		}

		$after = $this->getSettings();
		$this->auditSettingsChange(before: $before, after: $after);

		return $after;
	}//end updateSettings()

	/**
	 * Record who changed what, on the hash-chained audit trail.
	 *
	 * 🔑 THE AUDITOR IS RESOLVED FROM THE CONTAINER AND MAY BE ABSENT. This
	 * service is the AppHost base every fleet app extends, and it is
	 * constructed in apps that do not have OpenRegister's own container: a
	 * hard dependency here would be a fatal on settings pages across the
	 * fleet. An unresolvable auditor means the change is not recorded, which
	 * is the state every one of those apps was in before this existed.
	 *
	 * 🔴 IT NEVER THROWS. The setting has already been stored by the time this
	 * runs, so a failure here would report a failed save for a change that in
	 * fact happened: the value moved and the response denies it.
	 *
	 * @param array<string, mixed> $before The settings before the write.
	 * @param array<string, mixed> $after The settings after it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	private function auditSettingsChange(array $before, array $after): void {
		try {
			$this->recordSettingsChange(before: $before, after: $after);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf(
					'[AppHost:%s] Settings change was stored but not audited: %s',
					$this->appId,
					$e->getMessage()
				)
			);
		}
	}//end auditSettingsChange()

	/**
	 * Hand a settings change to OpenRegister's settings-change auditor, when it can record one.
	 *
	 * @param array<string, mixed> $before The values before the change.
	 * @param array<string, mixed> $after  The values after the change.
	 *
	 * @return void
	 */
	private function recordSettingsChange(array $before, array $after): void {
		$auditor = $this->container->get(
			'OCA\\OpenRegister\\Service\\Rbac\\SettingsChangeAuditor'
		);

		if (method_exists($auditor, 'recordUpdate') === false) {
			return;
		}

		$auditor->recordUpdate(
			$this->appId,
			$before,
			$after,
			$this->secretKeysFor(auditor: $auditor, changedKeys: array_keys(array_merge($before, $after)))
		);
	}//end recordSettingsChange()

	/**
	 * Record a register configuration import as one row on the audit trail.
	 *
	 * Runs after the import and before the version stamp, so the count is the
	 * managed keys the import itself overwrote. Like the update path it never
	 * throws: the import has happened, and a failure here would deny it.
	 *
	 * @param array<string, mixed> $before The settings before the import.
	 * @param bool                 $forced Whether the import was forced.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/specs/audit-trail-immutable/spec.md
	 */
	protected function auditImport(array $before, bool $forced): void {
		try {
			$this->recordImport(keysOverwritten: $this->overwrittenKeyCount(before: $before, after: $this->getSettings()), forced: $forced);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf(
					'[AppHost:%s] Configuration import was stored but not audited: %s',
					$this->appId,
					$e->getMessage()
				)
			);
		}
	}//end auditImport()

	/**
	 * Hand an import to OpenRegister's settings-change auditor, when it can record one.
	 *
	 * @param int  $keysOverwritten How many stored keys the import replaced.
	 * @param bool $forced          Whether the import was forced.
	 *
	 * @return void
	 */
	private function recordImport(int $keysOverwritten, bool $forced): void {
		$auditor = $this->container->get(
			'OCA\\OpenRegister\\Service\\Rbac\\SettingsChangeAuditor'
		);
		$import  = 'OCA\\OpenRegister\\Service\\Rbac\\SettingsImport';
		if (method_exists($auditor, 'recordImport') === false || class_exists($import) === false) {
			return;
		}

		$auditor->recordImport($this->appId, new $import($forced, $keysOverwritten));
	}//end recordImport()

	/**
	 * How many managed keys held a value before and hold a different one after.
	 *
	 * A key set for the first time is not overwritten. Values compare as text,
	 * because `IAppConfig` stores strings: `"1"` over a stored `1` is no change.
	 *
	 * @param array<string, mixed> $before The settings before.
	 * @param array<string, mixed> $after  The settings after.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/specs/audit-trail-immutable/spec.md
	 */
	protected function overwrittenKeyCount(array $before, array $after): int {
		$count = 0;
		foreach ($this->configKeys() as $key) {
			$old = ($before[$key] ?? null);
			if ($old === null || $old === '') {
				continue;
			}

			if (self::settingText(value: $old) !== self::settingText(value: ($after[$key] ?? null))) {
				$count++;
			}
		}

		return $count;
	}//end overwrittenKeyCount()

	/**
	 * A setting value as the text it is stored as; non-scalars as JSON.
	 *
	 * Settings arrive as decoded JSON or `IAppConfig` text, so a value is a
	 * scalar, a list or map, or absent.
	 *
	 * @param string|int|float|bool|array<array-key, mixed>|null $value The value.
	 *
	 * @return string|null The text, or null when absent.
	 */
	private static function settingText(string|int|float|bool|array|null $value): ?string {
		if ($value === null) {
			return null;
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return (string)json_encode($value);
	}//end settingText()

	/**
	 * The feature toggles this app declares.
	 *
	 * 🔑 THE DECLARATION HAS TO BE READABLE ON THE SERVER. The change names the
	 * manifest as where an app declares its toggles, and the manifest is a
	 * client artefact: PHP cannot ask it whether a guard is on. So the
	 * server-side declaration is the `features` block of the app's register
	 * configuration, which this service already resolves, and the manifest half
	 * (task 1.1, in nextcloud-vue) is the same list for the client. When the
	 * manifest schema lands, one loader feeds both and this hook is where it
	 * arrives; nothing that reads a toggle changes.
	 *
	 * Overridable, like {@see self::configKeys()}.
	 *
	 * @return array<int, mixed> The declared toggles.
	 *
	 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
	 */
	protected function featureDeclarations(): array {
		if ($this->featureDeclarations !== null) {
			return $this->featureDeclarations;
		}

		$this->featureDeclarations = $this->declaredFeatures();

		return $this->featureDeclarations;
	}//end featureDeclarations()

	/**
	 * The `features` block of the register configuration, as a list; none when it is unreadable.
	 *
	 * @return array<int, mixed>
	 */
	private function declaredFeatures(): array {
		$declarations = [];
		try {
			[$data]   = $this->resolveRegisterConfiguration();
			$declared = ($data[FeatureToggleService::DECLARATION_KEY] ?? null);
			if (is_array($declared) === true) {
				$declarations = array_values($declared);
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[AppHost:%s] feature declarations unreadable, no toggles offered: %s', $this->appId, $e->getMessage())
			);
		}

		return $declarations;
	}//end declaredFeatures()

	/**
	 * The effective feature toggles: declared defaults under instance overrides.
	 *
	 * @return array<string, bool> The toggles.
	 *
	 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
	 */
	public function getFeatures(): array {
		$toggles = $this->featureToggles();
		if ($toggles === null) {
			return [];
		}

		return $toggles->merged(app: $this->appId, declarations: $this->featureDeclarations());
	}//end getFeatures()

	/**
	 * The toggles and how to show them: the merged map and the declarations
	 * (`key`, `label`, `description`, `default`) the admin page draws its
	 * Features section from. Empty for an app that declares none.
	 *
	 * @return array{features: array<string, bool>, featureDeclarations: array<int, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
	 */
	public function featureSettings(): array {
		return ['features' => $this->getFeatures(), 'featureDeclarations' => $this->featureDeclarations()];
	}//end featureSettings()

	/**
	 * Set instance overrides for declared toggles.
	 *
	 * @param array<string, mixed> $overrides The submitted overrides.
	 *
	 * @return array<string, bool> The toggles after the write.
	 *
	 * @throws \OCA\OpenRegister\AppHost\Exception\FeatureToggleRefusedException When a key is not declared.
	 *
	 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
	 */
	public function updateFeatures(array $overrides): array {
		$toggles = $this->featureToggles();
		if ($toggles === null) {
			return [];
		}

		return $toggles->update(
			app: $this->appId,
			declarations: $this->featureDeclarations(),
			overrides: $overrides
		);
	}//end updateFeatures()

	/**
	 * Whether one declared feature is on.
	 *
	 * 🔴 AN ABSENT TOGGLE SERVICE READS FALSE, not true. This service is the
	 * base every fleet app extends and the toggle service is resolved from the
	 * container, so "I cannot tell" is a real answer here — and the safe
	 * reading of it is that the feature is off. Returning true would mean a
	 * container problem silently switches every guarded feature on.
	 *
	 * @param string $key The toggle.
	 *
	 * @return bool True when the feature is on.
	 *
	 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
	 */
	public function isFeatureEnabled(string $key): bool {
		$toggles = $this->featureToggles();
		if ($toggles === null) {
			return false;
		}

		return $toggles->isEnabled(app: $this->appId, key: $key, declarations: $this->featureDeclarations());
	}//end isFeatureEnabled()

	/**
	 * The toggle service, or null when it cannot be resolved.
	 *
	 * @return FeatureToggleService|null The service.
	 */
	private function featureToggles(): ?FeatureToggleService {
		try {
			$service = $this->container->get(FeatureToggleService::class);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[AppHost:%s] feature toggle service unavailable; every toggle reads off: %s', $this->appId, $e->getMessage())
			);
			return null;
		}

		if (($service instanceof FeatureToggleService) === false) {
			return null;
		}

		return $service;
	}//end featureToggles()

	/**
	 * The secret keys to mask: the hook's, plus those the register configuration declares.
	 *
	 * A declaration is an entry `"<key>": {"x-openregister-secret": true}` at
	 * the top level of the app's register document. When the document cannot be
	 * read in full, nobody can tell which keys it declares, so every changed key
	 * is masked: the trail is append-only and a value on it stays there.
	 *
	 * @param object             $auditor     The settings auditor.
	 * @param array<int, string> $changedKeys The keys of this save.
	 *
	 * @return array<int, string> The secret keys.
	 *
	 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/specs/apphost-settings-plane/spec.md
	 */
	private function secretKeysFor(object $auditor, array $changedKeys): array {
		$keys = $this->secretConfigKeys();
		if (method_exists($auditor, 'secretKeysIn') === false) {
			return $keys;
		}

		$data = $this->readableRegisterConfiguration();
		if ($data === null) {
			return array_values(array_unique(array_merge($keys, $changedKeys)));
		}

		return array_values(array_unique(array_merge($keys, $auditor->secretKeysIn($data))));
	}//end secretKeysFor()

	/**
	 * The register configuration, or null when it could not be read in full.
	 *
	 * @return array<string, mixed>|null The configuration.
	 *
	 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/specs/apphost-settings-plane/spec.md
	 */
	private function readableRegisterConfiguration(): ?array {
		try {
			$resolved = $this->resolveRegisterConfiguration();
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[AppHost:%s] Register configuration unreadable: %s', $this->appId, $e->getMessage())
			);
			return null;
		}

		if (is_array($resolved[0]) === false || ($resolved[2] ?? true) === false) {
			return null;
		}

		return $resolved[0];
	}//end readableRegisterConfiguration()

	/**
	 * Which of this app's config keys hold a secret.
	 *
	 * Overridable hook, like {@see self::configKeys()}. An app that stores a
	 * token or a password widens this list, and those keys are then recorded
	 * as CHANGED WITH BOTH VALUES MASKED rather than omitted: the credential
	 * somebody rotated is the row worth having most, and the trail is
	 * append-only, so the value itself must never reach it.
	 *
	 * @return array<int, string> The secret keys.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	protected function secretConfigKeys(): array {
		return [];
	}//end secretConfigKeys()

	/**
	 * Import the app's register JSON via OpenRegister's ConfigurationService.
	 *
	 * Repair-step-safe: when OR is unavailable this returns a failure result
	 * rather than throwing, so a disabled OR degrades instead of fataling.
	 *
	 * @param bool $force Force re-import even when already configured.
	 *
	 * @return array<string, mixed> Result with `success`, `message`, and `version`.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A published signature callers pass by name; splitting it breaks consumers.
	 */
	public function loadConfiguration(bool $force = false): array {
		if ($this->isOpenRegisterAvailable() === false) {
			return $this->openRegisterUnavailable();
		}

		try {
			return $this->importRegisterConfiguration(force: $force);
		} catch (Throwable $e) {
			return $this->registerImportFailed(error: $e);
		}
	}//end loadConfiguration()

	/**
	 * Log and report that OpenRegister is not there to import into.
	 *
	 * @return array{success: bool, message: string}
	 */
	private function openRegisterUnavailable(): array {
		$this->logger->warning(sprintf('[AppHost:%s] OpenRegister not available, skipping register initialization', $this->appId));
		return [
			'success' => false,
			'message' => 'OpenRegister is not installed or enabled.',
		];
	}//end openRegisterUnavailable()

	/**
	 * Read the app's register JSON and import it through the ConfigurationService.
	 *
	 * The service is reached through the Kernel import port it implements,
	 * AppConfigurationImportInterface, bound to the same ConfigurationService.
	 *
	 * @param bool $force Force re-import even when already configured.
	 *
	 * @return array<string, mixed> Result with `success`, `message`, and `version`.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegisterDocumentLoader::importOf() is the named constructor of the import.
	 */
	private function importRegisterConfiguration(bool $force): array {
		[$data, $version] = $this->resolveRegisterConfiguration();
		if ($data === null) {
			return $this->registerJsonNotFound();
		}

		$configurationService = $this->container->get('OCA\OpenRegister\Kernel\Contracts\Core\AppConfigurationImportInterface');
		$before = $this->getSettings();
		$import = RegisterDocumentLoader::importOf(appId: $this->appId, data: $data, version: $version, force: $force);
		$result = $configurationService->importApp(import: $import);

		if (empty($result) === false) {
			$this->auditImport(before: $before, forced: $force);
			return $this->registerImportSucceeded(result: $result);
		}

		return $this->registerImportEmpty();
	}//end importRegisterConfiguration()

	/**
	 * Log and report that the app ships no register JSON.
	 *
	 * @return array{success: bool, message: string}
	 */
	private function registerJsonNotFound(): array {
		$message = sprintf(
			'Configuration file %s_register.json not found under the %s app path.',
			$this->appId,
			$this->appId
		);
		$this->logger->warning(sprintf('[AppHost:%s] %s', $this->appId, $message));
		return [
			'success' => false,
			'message' => $message,
		];
	}//end registerJsonNotFound()

	/**
	 * Log and report a failed import.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return array{success: bool, message: string}
	 */
	private function registerImportFailed(Throwable $error): array {
		$this->logger->error(
			sprintf('[AppHost:%s] configuration import failed', $this->appId),
			['exception' => $error->getMessage()]
		);
		return [
			'success' => false,
			'message' => $error->getMessage(),
		];
	}//end registerImportFailed()

	/**
	 * Log a successful import, stamp the version it was imported for and report it.
	 *
	 * @param array<string, mixed> $result The non-empty import result.
	 *
	 * @return array{success: bool, message: string, version: mixed}
	 */
	protected function registerImportSucceeded(array $result): array {
		$this->logger->info(sprintf('[AppHost:%s] register configuration imported successfully', $this->appId));
		// Stamp the app version the config was imported for, so the admin
		// page can show a REAL up-to-date check (config_version === app version).
		$this->appConfig->setValueString($this->appId, 'config_version', $this->appManager->getAppVersion($this->appId));
		return [
			'success' => true,
			'message' => 'Configuration imported successfully.',
			'version' => ($result['version'] ?? 'unknown'),
		];
	}//end registerImportSucceeded()

	/**
	 * The report of an import that returned nothing: an explicit non-success.
	 *
	 * @return array{success: bool, message: string}
	 */
	protected function registerImportEmpty(): array {
		return [
			'success' => false,
			'message' => 'Import returned an empty result.',
		];
	}//end registerImportEmpty()

	/**
	 * Resolve the leaf app's register JSON + `register.d/` fragments.
	 *
	 * The reading lives in {@see RegisterDocumentLoader}. This stays as the
	 * hook a subclass overrides, which several leaf apps do.
	 *
	 * @return array{0: array<string, mixed>|null, 1: string} `[$data, $version]`;
	 *                                                        `$data` is `null` when
	 *                                                        no register JSON was found.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
	 */
	protected function resolveRegisterConfiguration(): array {
		return (new RegisterDocumentLoader(appManager: $this->appManager))->load(appId: $this->appId);
	}//end resolveRegisterConfiguration()

}//end class
