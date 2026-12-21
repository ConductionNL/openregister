<?php

/**
 * Stacks the found preference layers over the schema default and records each one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;


/**
 * The effective preference: each found layer applied over the one below it, with the record of every layer that applied.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
 */
class PreferenceLayerStack {

	/**
	 * Constructor.
	 *
	 * @param PreferenceLookup $lookup The rule, its scopes and the channels it allows.
	 */
	public function __construct(
		private readonly PreferenceLookup $lookup,
	) {
	}//end __construct()

	/**
	 * Lay each found value over the schema default, in order, recording every layer.
	 *
	 * @param array<int, array<string, mixed>|null> $layers The schema default, then the group value, then the user's own; null where absent.
	 *
	 * @return array<string, mixed> The effective preference with its `layers`.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	public function stackLayers(array $layers): array {
		$winner = array_shift($layers);
		$found  = $layers;
		$layers = [self::layerRecord(winner: $winner, found: ['layer' => 'schema-default', 'scope' => 'global'])];
		foreach ($found as $value) {
			if ($value !== null) {
				$winner = $this->lookup->applyLayer(base: $winner, found: $value);
				$layers[] = self::layerRecord(winner: $winner, found: $value);
			}
		}

		$winner['layers'] = $layers;

		return $winner;
	}//end stackLayers()

	/**
	 * The entry a layer leaves in the resolution's `layers` trail.
	 *
	 * @param array<string, mixed> $winner The answer after this layer.
	 * @param array<string, mixed> $found  The layer's name, scope and, for a group, its id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private static function layerRecord(array $winner, array $found): array {
		$record = ['layer' => $found['layer']];
		if (isset($found['group']) === true) {
			$record['group'] = $found['group'];
		}

		return $record + [
			'scope' => $found['scope'],
			'enabled' => $winner['enabled'],
			'channels' => $winner['channels'],
		];
	}//end layerRecord()
}//end class
