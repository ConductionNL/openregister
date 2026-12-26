<?php

/**
 * Reads the fields of a native event's payload, leaving out a field whose reader throws.
 *
 * Split out of {@see NativeFlowTriggerListener}, which fires these events into the flow engine.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-native-triggers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use Throwable;

/**
 * Reads the fields of a native event's payload defensively.
 *
 * @spec openspec/specs/flow-native-triggers/spec.md
 */
final class NativePayloadFields {

	/**
	 * Read each field of a payload, leaving out a field whose reader throws.
	 *
	 * Fields are read defensively: a node in mid-delete can throw on some
	 * accessors, and losing the whole trigger over one unreadable field would be
	 * worse than a payload with a gap.
	 *
	 * @param array<string, callable(): mixed> $readers The field readers, by key.
	 *
	 * @return array<string, mixed> The fields that could be read.
	 *
	 * @spec openspec/specs/flow-native-triggers/spec.md
	 */
	public static function read(array $readers): array {
		$payload = [];
		foreach ($readers as $key => $read) {
			try {
				$payload[$key] = $read();
			} catch (Throwable $e) {
				continue;
			}
		}

		return $payload;
	}//end read()
}//end class
