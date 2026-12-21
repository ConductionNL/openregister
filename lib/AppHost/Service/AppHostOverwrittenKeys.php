<?php

/**
 * OpenRegister AppHost — Overwritten-key count of a settings import
 *
 * Counts the managed keys a register configuration import replaced, for the
 * one audit-trail row {@see AppHostSettingsService::auditImport()} records.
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

/**
 * The managed keys an import overwrote.
 *
 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/specs/audit-trail-immutable/spec.md
 */
class AppHostOverwrittenKeys {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $configKeys The managed configuration keys.
	 */
	public function __construct(
		private readonly array $configKeys,
	) {
	}//end __construct()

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
	public function count(array $before, array $after): int {
		$count = 0;
		foreach ($this->configKeys as $key) {
			$old = ($before[$key] ?? null);
			if ($old === null || $old === '') {
				continue;
			}

			if ($this->settingText(value: $old) !== $this->settingText(value: ($after[$key] ?? null))) {
				$count++;
			}
		}

		return $count;
	}//end count()

	/**
	 * A setting value as the text it is stored as; non-scalars as JSON.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The text, or null when absent.
	 */
	private function settingText(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return (string)json_encode($value);
	}//end settingText()
}//end class
