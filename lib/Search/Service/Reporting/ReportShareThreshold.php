<?php

/**
 * OpenRegister ReportShareThreshold
 *
 * Flags the groups of a grouped report section whose conditional share crosses a threshold taken from an app setting.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;

/**
 * A section with `conditionalShare: true` may carry `threshold: {app, key, default}`.
 *
 * The threshold is read from the named app setting at render time; the declared default applies
 * when the setting is missing or is not a number. Only settings an administrator listed in the
 * OpenRegister setting `report_readable_settings` (a JSON list of `app.key` entries) can be read,
 * so a template cannot read another app's secret.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
 */
class ReportShareThreshold {

	/**
	 * The OpenRegister setting that lists the app settings a report may read, as `app.key` entries.
	 */
	public const READABLE_SETTING = 'report_readable_settings';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig|null $appConfig Reads the allow list and the threshold; without it a threshold is refused.
	 */
	public function __construct(
		private readonly ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * Refuse a malformed threshold, or one that names a setting reports may not read.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $name    The section's key, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the threshold is malformed or names a setting that is not readable for reports.
	 *
	 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
	 */
	public function assertConfig(array $section, string $name): void {
		if (array_key_exists('threshold', $section) === false) {
			return;
		}

		$threshold = $section['threshold'];
		if (($section['conditionalShare'] ?? false) !== true) {
			throw new InvalidArgumentException(sprintf('Section "%s": threshold needs conditionalShare', $name));
		}

		if (self::isWellFormed(threshold: $threshold) === false) {
			throw new InvalidArgumentException(sprintf('Section "%s": threshold is {app, key, default} with a default between 0 and 1', $name));
		}

		if ($this->isReadable(app: $threshold['app'], key: $threshold['key']) === false) {
			throw self::notReadable(name: $name, setting: $threshold['app'] . '.' . $threshold['key']);
		}
	}//end assertConfig()

	/**
	 * The refusal of a setting that is not readable for reports, naming it.
	 *
	 * @param string $name    The section's key.
	 * @param string $setting The setting as `app.key`.
	 *
	 * @return InvalidArgumentException
	 *
	 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
	 */
	private static function notReadable(string $name, string $setting): InvalidArgumentException {
		return new InvalidArgumentException(sprintf('Section "%s": the setting %s is not readable for reports', $name, $setting));
	}//end notReadable()

	/**
	 * Whether a threshold is `{app, key, default}` with a default between 0 and 1.
	 *
	 * @param mixed $threshold The declared threshold.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
	 */
	private static function isWellFormed(mixed $threshold): bool {
		return is_array($threshold) === true
			&& self::isName(value: $threshold['app'] ?? null) === true
			&& self::isName(value: $threshold['key'] ?? null) === true
			&& self::isRatio(value: $threshold['default'] ?? null) === true;
	}//end isWellFormed()

	/**
	 * Whether a value is a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
	 */
	private static function isName(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isName()

	/**
	 * Whether a value is a number between 0 and 1.
	 *
	 * @param mixed $value The value.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
	 */
	private static function isRatio(mixed $value): bool {
		return is_numeric($value) === true && (float)$value >= 0.0 && (float)$value <= 1.0;
	}//end isRatio()

	/**
	 * Flag each group and name the threshold used.
	 *
	 * @param array<int, array<string, mixed>> $groups  The groups, each with its `conditionalShare`.
	 * @param array<string, mixed>              $section The section.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, threshold: array{app: string, key: string, value: float}}
	 *
	 * @throws InvalidArgumentException When the setting is not readable for reports.
	 *
	 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
	 */
	public function flag(array $groups, array $section): array {
		$threshold = $section['threshold'];
		$app       = (string)$threshold['app'];
		$key       = (string)$threshold['key'];
		if ($this->isReadable(app: $app, key: $key) === false) {
			throw self::notReadable(name: (string)($section['key'] ?? ''), setting: $app . '.' . $key);
		}

		$value   = $this->valueOf(threshold: $threshold);
		$flagged = array_map(
			static fn (array $group): array => $group + ['aboveThreshold' => ((float)($group['conditionalShare'] ?? 0.0) > $value)],
			$groups
		);

		return ['groups' => $flagged, 'threshold' => ['app' => $app, 'key' => $key, 'value' => $value]];
	}//end flag()

	/**
	 * The threshold's value: the app setting when it is a number from 0 to 1, else the declared default.
	 *
	 * @param array<string, mixed> $threshold The declared threshold.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
	 */
	private function valueOf(array $threshold): float {
		try {
			$set = $this->appConfig->getValueString((string)$threshold['app'], (string)$threshold['key'], '');
		} catch (AppConfigTypeConflictException) {
			$set = '';
		}

		if (self::isRatio(value: $set) === true) {
			return (float)$set;
		}

		return (float)$threshold['default'];
	}//end valueOf()

	/**
	 * Whether the administrator listed the setting as readable for reports.
	 *
	 * @param string $app The app id.
	 * @param string $key The setting key.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
	 */
	private function isReadable(string $app, string $key): bool {
		if ($this->appConfig === null) {
			return false;
		}

		$list = json_decode($this->appConfig->getValueString('openregister', self::READABLE_SETTING, '[]'), true);

		return is_array($list) === true && in_array($app . '.' . $key, $list, true);
	}//end isReadable()
}//end class
