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
	public static function normalise(mixed $pins, array $nodes): ?array {
		if ($pins === null || $pins === '' || $pins === []) {
			return null;
		}

		if (is_array($pins) === false || array_is_list($pins) === true) {
			throw new InvalidArgumentException('Pins must be a JSON object of step id to items.');
		}

		$steps = self::stepIds(nodes: $nodes);
		$stored = [];
		foreach ($pins as $stepId => $items) {
			$stepId = (string)$stepId;
			if (in_array($stepId, $steps, true) === false) {
				throw new InvalidArgumentException('The flow has no step "'.$stepId.'" to pin.');
			}

			if (is_array($items) === false) {
				throw new InvalidArgumentException('The pinned output of step "'.$stepId.'" must be a list of items or a record.');
			}

			$stored[$stepId] = FlowItems::normalise(value: $items);
		}

		if (strlen((string)json_encode($stored)) > self::MAX_BYTES) {
			throw new InvalidArgumentException('Pins may hold at most '.self::MAX_BYTES.' bytes.');
		}

		return $stored;
	}//end normalise()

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
