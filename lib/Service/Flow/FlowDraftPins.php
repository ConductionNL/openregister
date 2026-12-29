<?php

/**
 * FlowDraftPins: the shape of the pinned step output an author keeps on a draft.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use InvalidArgumentException;

/**
 * A pin map is `{<step id>: <item list or one record>}`.
 *
 * Every key names a step of the flow, and every value is stored as the
 * engine's item list, so the dry run hands it on unchanged.
 *
 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
 */
final class FlowDraftPins {

	/**
	 * The largest pin map stored, in bytes of JSON.
	 */
	public const MAX_BYTES = 262144;

	/**
	 * The pin map as stored, or null when it pins nothing.
	 *
	 * @param mixed                $pins  The map as sent.
	 * @param array<int|string, mixed> $nodes The flow's nodes.
	 *
	 * @return array<string, array<int, array<string, mixed>>>|null The normalised map.
	 *
	 * @throws InvalidArgumentException When the map or an entry is malformed.
	 *
	 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function normalise(mixed $pins, array $nodes): ?array {
		if (in_array($pins, [null, '', []], true) === true) {
			return null;
		}

		if (is_array($pins) === false || array_is_list($pins) === true) {
			throw new InvalidArgumentException('Pins must be a JSON object of step id to items.');
		}

		return self::withinLimit(stored: self::entries(pins: $pins, steps: self::stepIds(nodes: $nodes)));
	}//end normalise()

	/**
	 * Every pinned step's items, keyed by step id.
	 *
	 * @param array<int|string, mixed> $pins  The map as sent.
	 * @param array<int, string>       $steps The ids of the flow's steps.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The normalised map.
	 *
	 * @throws InvalidArgumentException When an entry is malformed.
	 */
	private static function entries(array $pins, array $steps): array {
		$stored = [];
		foreach ($pins as $stepId => $items) {
			self::refuseUnknownStep(stepId: (string)$stepId, steps: $steps);
			$stored[(string)$stepId] = self::entry(stepId: (string)$stepId, items: $items);
		}

		return $stored;
	}//end entries()

	/**
	 * Refuse a pin for a step the flow does not have.
	 *
	 * @param string             $stepId The pinned step.
	 * @param array<int, string> $steps  The ids of the flow's steps.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the step is unknown.
	 */
	private static function refuseUnknownStep(string $stepId, array $steps): void {
		if (in_array($stepId, $steps, true) === false) {
			throw new InvalidArgumentException('The flow has no step "'.$stepId.'" to pin.');
		}
	}//end refuseUnknownStep()

	/**
	 * One pinned step's items, as the engine's item list.
	 *
	 * @param string $stepId The pinned step, a known one.
	 * @param mixed  $items  Its pinned output as sent.
	 *
	 * @return array<int, array<string, mixed>> The item list.
	 *
	 * @throws InvalidArgumentException When the output is not a list or record.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function entry(string $stepId, mixed $items): array {
		if (is_array($items) === false) {
			throw new InvalidArgumentException('The pinned output of step "'.$stepId.'" must be a list of items or a record.');
		}

		return FlowItems::normalise(value: $items);
	}//end entry()

	/**
	 * The map, refused when its JSON is larger than MAX_BYTES.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $stored The normalised map.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The same map.
	 *
	 * @throws InvalidArgumentException When the map is too large.
	 */
	private static function withinLimit(array $stored): array {
		if (strlen((string)json_encode($stored)) > self::MAX_BYTES) {
			throw new InvalidArgumentException('Pins may hold at most '.self::MAX_BYTES.' bytes.');
		}

		return $stored;
	}//end withinLimit()

	/**
	 * The ids of the flow's steps.
	 *
	 * @param array<int|string, mixed> $nodes The flow's nodes.
	 *
	 * @return array<int, string> The ids.
	 */
	private static function stepIds(array $nodes): array {
		$ids = [];
		foreach ($nodes as $node) {
			if (is_array($node) === true && isset($node['id']) === true) {
				$ids[] = (string)$node['id'];
			}
		}

		return $ids;
	}//end stepIds()
}//end class
