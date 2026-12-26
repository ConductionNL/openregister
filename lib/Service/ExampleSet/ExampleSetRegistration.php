<?php

/**
 * OpenRegister Example Set Registration
 *
 * Routes accounts that sign themselves up (the registration app) into the
 * group an example set names. OpenRegister writes the registration app's
 * three keys only when that app is enabled, records the old values, and puts
 * them back when the set is removed.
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
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-set-may-route-self-registered-accounts-to-its-own-group
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * Writes and restores the registration app's group and checks for one set.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-set-may-route-self-registered-accounts-to-its-own-group
 */
class ExampleSetRegistration {
	/**
	 * The app whose config this writes.
	 *
	 * @var string
	 */
	private const APP = 'registration';

	/**
	 * App config key prefix (OpenRegister's) of the old values per set.
	 *
	 * @var string
	 */
	public const RECORD_PREFIX = 'example_set_registration_';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig    $appConfig Reads and writes both apps' config.
	 * @param IAppManager   $apps      Says whether the registration app is enabled.
	 * @param IGroupManager $groups    Creates the visitor group.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IAppManager $apps,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * The declared block of a gathered plan, from OpenRegister's fragment, or [].
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-set-may-route-self-registered-accounts-to-its-own-group
	 */
	public function declared(array $plan): array {
		foreach ((array) ($plan['fragments'] ?? []) as $fragment) {
			if (is_array($fragment) === true && (array) ($fragment['registration'] ?? []) !== []) {
				return (array) $fragment['registration'];
			}
		}

		return [];
	}//end declared()

	/**
	 * Apply a declared block for a set.
	 *
	 * @param string               $set   The set id.
	 * @param array<string, mixed> $block `group`, `displayName`, `emailVerification`, `adminApproval`.
	 *
	 * @return string `written`, `skipped` (app not enabled) or `none` (nothing declared).
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-set-may-route-self-registered-accounts-to-its-own-group
	 */
	public function apply(string $set, array $block): string {
		if ($block === []) {
			return 'none';
		}

		if ($this->apps->isEnabledForAnyone(self::APP) === false) {
			return 'skipped';
		}

		$this->ensureGroup(block: $block);
		$this->write(set: $set, values: $this->values(block: $block));
		return 'written';
	}//end apply()

	/**
	 * Create the block's registration group when it does not exist yet.
	 *
	 * @param array<string, mixed> $block The registration block.
	 *
	 * @return void
	 */
	private function ensureGroup(array $block): void {
		$group = (string) $block['group'];
		if ($this->groups->groupExists($group) === false) {
			$this->groups->createGroup($group)?->setDisplayName((string) ($block['displayName'] ?? $group));
		}
	}//end ensureGroup()

	/**
	 * The registration app's config values the block asks for.
	 *
	 * @param array<string, mixed> $block The registration block.
	 *
	 * @return array<string, string>
	 */
	private function values(array $block): array {
		return [
			'registered_user_group'      => (string) $block['group'],
			'disable_email_verification' => $this->yesNo(yes: (($block['emailVerification'] ?? true) === false)),
			'admin_approval_required'    => $this->yesNo(yes: (($block['adminApproval'] ?? false) === true)),
		];
	}//end values()

	/**
	 * Write the values, recording each key's value from before the first install so a removal can put it back.
	 *
	 * @param string                $set    The set id.
	 * @param array<string, string> $values The registration app's config values.
	 *
	 * @return void
	 */
	private function write(string $set, array $values): void {
		$record = $this->record(set: $set);
		foreach ($values as $key => $value) {
			if (array_key_exists($key, $record) === false) {
				$record[$key] = ['had' => $this->appConfig->hasKey(self::APP, $key), 'old' => $this->appConfig->getValueString(self::APP, $key, '')];
			}

			$this->appConfig->setValueString(self::APP, $key, $value);
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, self::RECORD_PREFIX.$set, json_encode($record, JSON_THROW_ON_ERROR));
	}//end write()

	/**
	 * Put the registration app's keys back as they were before the set wrote them.
	 *
	 * @param string $set The set id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-set-may-route-self-registered-accounts-to-its-own-group
	 */
	public function revert(string $set): void {
		foreach ($this->record(set: $set) as $key => $prior) {
			if (($prior['had'] ?? false) === true) {
				$this->appConfig->setValueString(self::APP, (string) $key, (string) ($prior['old'] ?? ''));
				continue;
			}

			$this->appConfig->deleteKey(self::APP, (string) $key);
		}

		$this->appConfig->deleteKey(AppIdentity::APP_ID, self::RECORD_PREFIX.$set);
	}//end revert()

	/**
	 * The old values recorded for a set.
	 *
	 * @param string $set The set id.
	 *
	 * @return array<string, array{had: bool, old: string}>
	 */
	private function record(string $set): array {
		$decoded = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::RECORD_PREFIX.$set, '{}'), true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_filter($decoded, 'is_array');
	}//end record()

	/**
	 * The registration app's spelling of a flag.
	 *
	 * @param bool $yes The flag.
	 *
	 * @return string `yes` or `no`.
	 */
	private function yesNo(bool $yes): string {
		if ($yes === true) {
			return 'yes';
		}

		return 'no';
	}//end yesNo()
}//end class
