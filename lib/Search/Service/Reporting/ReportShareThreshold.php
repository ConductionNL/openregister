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
			throw self::notReadable(name: $name, app: $threshold['app'], key: $threshold['key']);
		}
	}//end assertConfig()

	/**
	 * The refusal of a setting that is not readable for reports, naming it.
	 *
	 * @param string $name The section's key.
	 * @param string $app  The app id.
	 * @param string $key  The setting key.
	 *
	 * @return InvalidArgumentException
	 *
	 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
	 */
	private static function notReadable(string $name, string $app, string $key): InvalidArgumentException {
		return new InvalidArgumentException(sprintf('Section "%s": the setting %s.%s is not readable for reports', $name, $app, $key));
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
		if (is_array($threshold) === false) {
			return false;
		}

		foreach (['app', 'key'] as $part) {
			if (is_string($threshold[$part] ?? null) === false || $threshold[$part] === '') {
				return false;
			}
		}

		return is_numeric($threshold['default'] ?? null) === true && (float)$threshold['default'] >= 0.0 && (float)$threshold['default'] <= 1.0;
	}//end isWellFormed()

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
			throw self::notReadable(name: (string)($section['key'] ?? ''), app: $app, key: $key);
		}

		$value = (float)$threshold['default'];
		$set   = $this->appConfig->getValueString($app, $key, '');
		if (is_numeric($set) === true) {
			$value = (float)$set;
		}

		$flagged = array_map(
			static fn (array $group): array => $group + ['aboveThreshold' => ((float)($group['conditionalShare'] ?? 0.0) > $value)],
			$groups
		);

		return ['groups' => $flagged, 'threshold' => ['app' => $app, 'key' => $key, 'value' => $value]];
	}//end flag()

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
