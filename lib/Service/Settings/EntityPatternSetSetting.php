<?php

/**
 * OpenRegister EntityPatternSetSetting
 *
 * The `entityPatternSets` file setting: its default and its validation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Exception\UnknownPatternSetException;
use OCA\OpenRegister\Kernel\Contracts\Files\FileSettingRulesInterface;
use OCP\IConfig;
use LogicException;

/**
 * Which jurisdiction pattern sets detection runs.
 *
 * Never saved, the setting follows the instance's `default_phone_region`: the
 * set of that country when one exists (`NL` gives `["nl"]`), none otherwise,
 * so an instance outside the Netherlands never matches a Dutch plate by
 * accident. A saved list of codes is kept as saved; an unknown code is refused
 * naming it. The codes that exist are Files' rule
 * (FileSettingRulesInterface::patternSetCodes()).
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
class EntityPatternSetSetting {

	/**
	 * The key in the file settings.
	 *
	 * @var string
	 */
	public const SETTINGS_KEY = 'entityPatternSets';

	/**
	 * Constructor.
	 *
	 * @param IConfig|null                   $config The system config, for `default_phone_region`; none gives no default set.
	 * @param FileSettingRulesInterface|null $rules  Files' rules naming the pattern sets that exist; the container always gives them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function __construct(
		private readonly ?IConfig $config=null,
		private readonly ?FileSettingRulesInterface $rules=null,
	) {
	}//end __construct()

	/**
	 * Files' rules naming the pattern sets that exist.
	 *
	 * @return FileSettingRulesInterface
	 *
	 * @throws LogicException When the setting was built without them.
	 */
	private function rules(): FileSettingRulesInterface {
		if ($this->rules === null) {
			throw new LogicException('EntityPatternSetSetting needs the file setting rules (FileSettingRulesInterface).');
		}

		return $this->rules;
	}//end rules()

	/**
	 * The codes when none were ever saved: the phone region's set, if one exists.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function defaultCodes(): array {
		$region = strtolower(trim((string) ($this->config?->getSystemValueString('default_phone_region', '') ?? '')));
		if ($region !== '' && in_array($region, $this->rules()->patternSetCodes(), true) === true) {
			return [$region];
		}

		return [];
	}//end defaultCodes()

	/**
	 * The codes stored in the settings, or the default when none were saved.
	 *
	 * @param array<string, mixed> $stored The stored file settings.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function read(array $stored): array {
		if (array_key_exists(self::SETTINGS_KEY, $stored) === false || is_array($stored[self::SETTINGS_KEY]) === false) {
			return $this->defaultCodes();
		}

		return array_values(array_filter($stored[self::SETTINGS_KEY], 'is_string'));
	}//end read()

	/**
	 * A submitted list of codes, validated.
	 *
	 * @param mixed $codes The submitted value.
	 *
	 * @return array<int, string> The codes, lower case and without duplicates.
	 *
	 * @throws UnknownPatternSetException When the value is not a list, or names a code no set has.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function submitted(mixed $codes): array {
		if (is_array($codes) === false) {
			throw new UnknownPatternSetException(message: self::SETTINGS_KEY.' must be a list of pattern set codes.');
		}

		$codes   = array_map(self::normalised(...), array_values($codes));
		$unknown = $this->rules()->unknownPatternSets(codes: $codes);
		if ($unknown !== []) {
			$known = implode(separator: ', ', array: $this->rules()->patternSetCodes());
			throw new UnknownPatternSetException(
				message: 'Unknown pattern set: '.implode(separator: ', ', array: $unknown).'. Known: '.$known.'.'
			);
		}

		return array_values(array_unique($codes));
	}//end submitted()

	/**
	 * The enabled pattern sets to store from a save: the submitted list validated,
	 * else the list already saved, else null so the setting keeps following the
	 * phone region.
	 *
	 * @param array<string, mixed> $fileData The settings being saved.
	 * @param array<string, mixed> $stored   The file settings stored before the save.
	 *
	 * @return array<int, string>|null
	 *
	 * @throws UnknownPatternSetException When the submitted list names a code no set has.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function toStore(array $fileData, array $stored): ?array {
		if (array_key_exists(self::SETTINGS_KEY, $fileData) === true) {
			return $this->submitted(codes: $fileData[self::SETTINGS_KEY]);
		}

		if (is_array($stored[self::SETTINGS_KEY] ?? null) === true) {
			return $stored[self::SETTINGS_KEY];
		}

		return null;
	}//end toStore()

	/**
	 * A submitted code lower-cased and trimmed; anything but a string as given.
	 *
	 * @param mixed $code The submitted code.
	 *
	 * @return mixed
	 */
	private static function normalised(mixed $code): mixed {
		if (is_string($code) === false) {
			return $code;
		}

		return strtolower(trim($code));
	}//end normalised()
}//end class
