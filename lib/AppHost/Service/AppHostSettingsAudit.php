<?php

/**
 * OpenRegister AppHost — hands settings changes and imports to the audit trail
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

use Closure;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Hands an AppHost app's settings changes and imports to OpenRegister's settings-change auditor.
 *
 * The auditor is resolved from the container and may be absent: the AppHost
 * base runs in apps that do not have OpenRegister's own container, and an
 * unresolvable auditor means the change is not recorded. Neither method
 * throws: the setting is already stored when they run, so a failure here
 * would deny a change that happened. It is logged as a warning instead.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AppHostSettingsAudit {

	/**
	 * The auditor's service id.
	 */
	private const AUDITOR = 'OCA\\OpenRegister\\Service\\Rbac\\SettingsChangeAuditor';

	/**
	 * The import value object's class.
	 */
	private const IMPORT = 'OCA\\OpenRegister\\Service\\Rbac\\SettingsImport';

	/**
	 * Constructor.
	 *
	 * @param string             $appId     The calling (leaf) app id.
	 * @param ContainerInterface $container The container the auditor is resolved from.
	 * @param LoggerInterface    $logger    Where a failed hand-off is reported.
	 */
	public function __construct(
		private readonly string $appId,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a settings update, or log why it could not be.
	 *
	 * @param array{before: array<string, mixed>, after: array<string, mixed>} $change     The settings before and after.
	 * @param Closure(object, array<int, string>): array<int, string>          $secretKeys The secret keys to mask, given the
	 *                                                                                     auditor and the changed keys.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function update(array $change, Closure $secretKeys): void {
		try {
			$auditor = $this->container->get(self::AUDITOR);
			if (method_exists($auditor, 'recordUpdate') === true) {
				$changedKeys = array_keys(array_merge($change['before'], $change['after']));
				$auditor->recordUpdate($this->appId, $change['before'], $change['after'], $secretKeys($auditor, $changedKeys));
			}
		} catch (Throwable $e) {
			$this->warn(what: 'Settings change', error: $e);
		}
	}//end update()

	/**
	 * Record a register configuration import, or log why it could not be.
	 *
	 * @param Closure(): int $keysOverwritten Counts the stored keys the import replaced; may throw.
	 * @param bool           $forced          Whether the import was forced.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/specs/audit-trail-immutable/spec.md
	 */
	public function import(Closure $keysOverwritten, bool $forced): void {
		try {
			$count   = $keysOverwritten();
			$auditor = $this->container->get(self::AUDITOR);
			$import  = self::IMPORT;
			if (method_exists($auditor, 'recordImport') === true && class_exists($import) === true) {
				$auditor->recordImport($this->appId, new $import($forced, $count));
			}
		} catch (Throwable $e) {
			$this->warn(what: 'Configuration import', error: $e);
		}
	}//end import()

	/**
	 * How many of the given keys held a value before and hold a different one after.
	 *
	 * A key set for the first time is not overwritten. Values compare as text,
	 * because `IAppConfig` stores strings: `"1"` over a stored `1` is no change.
	 *
	 * @param array<int, string>                                                   $keys   The managed keys.
	 * @param array{before: array<string, mixed>, after: array<string, mixed>} $change The settings before and after.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/specs/audit-trail-immutable/spec.md
	 */
	public function overwrittenKeyCount(array $keys, array $change): int {
		$count = 0;
		foreach ($keys as $key) {
			$old = ($change['before'][$key] ?? null);
			if ($old !== null && $old !== '' && self::settingText(value: $old) !== self::settingText(value: ($change['after'][$key] ?? null))) {
				$count++;
			}
		}

		return $count;
	}//end overwrittenKeyCount()

	/**
	 * A setting value as the text it is stored as; non-scalars as JSON.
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
	 * Log that a stored change could not be audited.
	 *
	 * @param string    $what  What was stored: `Settings change` or `Configuration import`.
	 * @param Throwable $error Why the hand-off failed.
	 *
	 * @return void
	 */
	private function warn(string $what, Throwable $error): void {
		$this->logger->warning(sprintf('[AppHost:%s] %s was stored but not audited: %s', $this->appId, $what, $error->getMessage()));
	}//end warn()
}//end class
