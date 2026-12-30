<?php

/**
 * EnabledAnnotation: whether a schema's configuration switches a feature on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\Schema;

/**
 * Reads the two shapes a schema uses to switch a feature on: a block with
 * `enabled: true` (`x-openregister-archive`, `x-openregister-preserve`) and a bare
 * `true` (`x-openregister-contextchat`). Anything else, a truthy string included,
 * leaves the feature off.
 *
 * No strict_types: moved out of Schema, which declares none, so every value
 * keeps the coercion it had there.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class EnabledAnnotation {

	/**
	 * True when `$key` holds an array whose `enabled` is exactly true.
	 *
	 * @param array|null $configuration The schema's configuration.
	 * @param string     $key           The annotation key.
	 *
	 * @return bool Whether the block switches the feature on.
	 */
	public function blockEnabled(?array $configuration, string $key): bool {
		$annotation = ($configuration[$key] ?? null);
		if (is_array($annotation) === false) {
			return false;
		}

		return ($annotation['enabled'] ?? false) === true;
	}//end blockEnabled()

	/**
	 * True when `$key` is exactly true.
	 *
	 * @param array|null $configuration The schema's configuration.
	 * @param string     $key           The annotation key.
	 *
	 * @return bool Whether the flag switches the feature on.
	 */
	public function flagEnabled(?array $configuration, string $key): bool {
		return ($configuration[$key] ?? false) === true;
	}//end flagEnabled()
}//end class
