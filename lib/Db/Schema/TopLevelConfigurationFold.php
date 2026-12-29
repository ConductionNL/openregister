<?php

/**
 * OpenRegister TopLevelConfigurationFold
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\Schema;

/**
 * Folds the top-level `exportable`, `linkRoles` and `partyKinds` of a schema body into `configuration`.
 *
 * No strict_types: moved out of Schema, which declares none, so every value
 * keeps the coercion it had there.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class TopLevelConfigurationFold {

	/**
	 * Build the fold for a schema.
	 *
	 * @param mixed $stored The schema's stored configuration (array, JSON string or null), the base when the body carries none.
	 */
	public function __construct(
		private readonly mixed $stored
	) {
	}//end __construct()

	/**
	 * Fold the top-level `exportable`, then the top-level vocabularies.
	 *
	 * @param array<string, mixed> $object The hydrate input.
	 *
	 * @return array<string, mixed> The input with those keys in its configuration.
	 */
	public function folded(array $object): array {
		return $this->foldVocabularies(object: $this->foldExportable(object: $object));
	}//end folded()

	/**
	 * Fold a top-level `exportable` into `configuration.exportable`.
	 *
	 * The entity has no `exportable` field, so a top-level flag used to fall
	 * through to a `setExportable()` that does not exist and be swallowed by
	 * hydrate()'s silent catch (or#4103). It is folded into the configuration
	 * instead, the same way `x-schema-org` is: an explicit
	 * `configuration.exportable` wins. A top-level `false` with no
	 * configuration value is not written, because absent already means not
	 * exportable and the serialised schema carries the mirror on every read,
	 * so a read-and-save round trip would otherwise add the key to every
	 * schema. When the payload carries no configuration the stored one is
	 * the base, so a partial write of the flag keeps the rest.
	 *
	 * @param array $object The hydrate payload.
	 *
	 * @return array The payload without a top-level `exportable`.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function foldExportable(array $object): array {
		if (array_key_exists('exportable', $object) === false) {
			return $object;
		}

		$exportable = $object['exportable'];
		unset($object['exportable']);
		$config = $this->foldBaseConfiguration(object: $object);
		if ($this->mirrorsExportable(config: $config, exportable: $exportable) === true) {
			$object['configuration'] = ($config + ['exportable' => $exportable]);
		}

		return $object;
	}//end foldExportable()

	/**
	 * Whether the top-level `exportable` is written into the configuration.
	 *
	 * Not when the configuration is no array, already holds an explicit `exportable`, or the flag is `false`.
	 *
	 * @param mixed $config     The base configuration.
	 * @param mixed $exportable The top-level flag.
	 *
	 * @return bool
	 */
	private function mirrorsExportable(mixed $config, mixed $exportable): bool {
		return is_array($config) === true && array_key_exists('exportable', $config) === false && $exportable !== false;
	}//end mirrorsExportable()

	/**
	 * Fold a top-level `linkRoles` and `partyKinds` into the configuration.
	 *
	 * Both are read from `configuration` only, and the entity has no field for
	 * either, so a schema body declaring them at the top level, as
	 * docs/Features/parties.md shows, saved with neither and in silence: every
	 * role was then accepted and no kind was declared. They are folded the way
	 * `exportable` is; an explicit `configuration` entry wins (`+` keeps the keys the
	 * configuration already has). The configuration
	 * validator then checks them as if they had been written there.
	 *
	 * @param array<string, mixed> $object The hydrate input.
	 *
	 * @return array<string, mixed> The input with the vocabularies in its configuration.
	 *
	 * @spec openspec/specs/party-model/spec.md
	 */
	public function foldVocabularies(array $object): array {
		$present = array_values(array_filter(['linkRoles', 'partyKinds'], static fn (string $key): bool => array_key_exists($key, $object) === true));
		if ($present === []) {
			return $object;
		}

		$config = $this->foldBaseConfiguration(object: $object);
		[$object, $vocabularies] = self::splitVocabularies(object: $object, present: $present);
		if (is_array($config) === true) {
			$object['configuration'] = ($config + $vocabularies);
		}

		return $object;
	}//end foldVocabularies()

	/**
	 * Take the top-level vocabularies out of the object.
	 *
	 * @param array<string, mixed> $object  The object.
	 * @param list<string>         $present The vocabulary keys it carries.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The object without them, and the vocabularies.
	 */
	private static function splitVocabularies(array $object, array $present): array {
		$vocabularies = [];
		foreach ($present as $key) {
			$vocabularies[$key] = $object[$key];
			unset($object[$key]);
		}

		return [$object, $vocabularies];
	}//end splitVocabularies()

	/**
	 * The configuration a top-level fold writes into: the payload's, else the stored one, JSON decoded.
	 *
	 * @param array<string, mixed> $object The hydrate input.
	 *
	 * @return mixed The configuration; not an array when it cannot be folded into.
	 */
	private function foldBaseConfiguration(array $object): mixed {
		$config = ($object['configuration'] ?? $this->stored ?? []);
		if (is_string($config) === true) {
			$config = json_decode($config, true);
		}

		return $config;
	}//end foldBaseConfiguration()
}//end class
