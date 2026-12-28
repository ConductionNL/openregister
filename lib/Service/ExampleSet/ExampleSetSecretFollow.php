<?php

/**
 * OpenRegister Example Set Secret Follow
 *
 * A recorded app config entry that quotes the run password (`{{set:password}}`)
 * follows a changed password: a later run with another password rewrites the
 * key, as long as it still holds what the set wrote (its fingerprint matches).
 * A key an administrator changed since stays as it is.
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
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-an-app-config-value-may-name-the-run-password
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * Rewrites a recorded secret app config entry when the run password changed.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-an-app-config-value-may-name-the-run-password
 */
final class ExampleSetSecretFollow {
	/**
	 * Constructor.
	 *
	 * @param ExampleSetConfigStore $store Reads and writes the key.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExampleSetConfigStore $store,
	) {
	}//end __construct()

	/**
	 * Rewrite the key when the password changed and nobody changed the key since the set wrote it.
	 *
	 * @param array<string, mixed>  $entry  A record entry of ExampleSetAppConfig::apply().
	 * @param ExampleSetConfigValue $target The key and what it should hold now, filled with this run's password.
	 *
	 * @return array{entry: array<string, mixed>|null, written: bool} The updated entry (null when nothing was written)
	 *                                                                and whether the key was written.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-an-app-config-value-may-name-the-run-password
	 */
	public function follow(array $entry, ExampleSetConfigValue $target): array {
		$unchanged = ['entry' => null, 'written' => false];
		if (self::isSecretEntry(entry: $entry, target: $target) === false) {
			return $unchanged;
		}

		$recorded    = (string) ($entry['fingerprint'] ?? '');
		$fingerprint = hash('sha256', $target->value);
		$current     = hash('sha256', $this->store->read(target: $target));
		if (hash_equals($recorded, $fingerprint) === true || hash_equals($recorded, $current) === false) {
			return $unchanged;
		}

		if ($this->store->tryWrite(target: $target) === false) {
			return $unchanged;
		}

		return ['entry' => array_merge($entry, ['fingerprint' => $fingerprint]), 'written' => true];
	}//end follow()

	/**
	 * Whether both the target and the recorded entry are a secret.
	 *
	 * @param array<string, mixed>  $entry  The recorded entry.
	 * @param ExampleSetConfigValue $target The target value.
	 *
	 * @return bool
	 */
	private static function isSecretEntry(array $entry, ExampleSetConfigValue $target): bool {
		return $target->kind === ExampleSetConfigValue::KIND_SECRET && ($entry['secret'] ?? false) === true;
	}//end isSecretEntry()
}//end class
