<?php

/**
 * OpenRegister review default setting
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Service\Settings;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Processes\ProcessSettingKeysInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ReviewPolicySettingsInterface;
use Psr\Container\ContainerInterface;

/**
 * The review default a file settings save stores: the submitted declaration,
 * checked by the review policy, or the stored one when the save names none.
 *
 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
 */
final class ReviewDefaultSetting
{

	/**
	 * The file settings key the review default is stored under.
	 *
	 * @var string
	 */
	public const KEY = ProcessSettingKeysInterface::REVIEW_POLICY_SETTINGS_KEY;

	/**
	 * Build the setting.
	 *
	 * @param ContainerInterface|null $container The container the review policy is read from.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The instance review default from a settings save, refused when unsound.
	 *
	 * A save without the key keeps the stored declaration; an explicit null clears it.
	 *
	 * @param array<string, mixed> $fileData The settings being saved.
	 * @param array<string, mixed> $stored   The stored file management settings.
	 *
	 * @return array<string, mixed>|null The declaration to store, or null when there is none.
	 *
	 * @throws InvalidArgumentException When the declaration names an ownership nobody can honour.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function toStore(array $fileData, array $stored): ?array {
		if (array_key_exists(ProcessSettingKeysInterface::REVIEW_POLICY_SETTINGS_KEY, $fileData) === false) {
			return $this->storedDefault(stored: $stored);
		}

		$declaration = $fileData[ProcessSettingKeysInterface::REVIEW_POLICY_SETTINGS_KEY];
		if ($declaration === null) {
			return null;
		}

		if ($this->container === null) {
			throw new InvalidArgumentException('A review default cannot be checked without the review policy.');
		}

		$reviewPolicy = $this->container->get(ReviewPolicySettingsInterface::class);

		return $reviewPolicy->normalise(declaration: $declaration);
	}//end toStore()

	/**
	 * The review default already stored, kept when a save does not name one.
	 *
	 * @param array<string, mixed> $stored The stored file management settings.
	 *
	 * @return array<string, mixed>|null The stored policy, or null when none is stored.
	 */
	private function storedDefault(array $stored): ?array {
		$default = ($stored[ProcessSettingKeysInterface::REVIEW_POLICY_SETTINGS_KEY] ?? null);
		if (is_array($default) === true) {
			return $default;
		}

		return null;
	}//end storedDefault()
}//end class
