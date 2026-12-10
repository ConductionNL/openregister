<?php

/**
 * The pinned output of a flow step, for a dry run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use UnexpectedValueException;

/**
 * Reads a step's `pinnedOutput`: example records an author pins on a step so a
 * dry run continues from them instead of running or describing the step.
 *
 * The pin lives on the step in the flow document, next to `config`:
 *
 *     { "id": "fetch", "type": "http", "config": {...},
 *       "pinnedOutput": [ { "status": "open" }, { "status": "closed" } ] }
 *
 * Each entry is the record of one output item. Only a dry run reads it; a real
 * run never does, so a pin cannot change what a published flow does.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */
final class PinnedStepOutput {
	/**
	 * The step's key carrying the pinned records.
	 */
	public const KEY = 'pinnedOutput';

	/**
	 * The items a pinned step hands on, or null when the step has no pin.
	 *
	 * @param array<string, mixed> $step The step (the node) of the flow document.
	 *
	 * @return array<int, array<string, mixed>>|null The items, one per pinned record.
	 *
	 * @throws UnexpectedValueException When the pin is not a list of records.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	public function itemsOf(array $step): ?array {
		if (array_key_exists(self::KEY, $step) === false || $step[self::KEY] === null) {
			return null;
		}

		$records = $step[self::KEY];
		if (is_array($records) === false || array_is_list($records) === false) {
			throw new UnexpectedValueException('A pinned output must be a list of records.');
		}

		$items = [];
		foreach ($records as $record) {
			if (is_array($record) === false || ($record !== [] && array_is_list($record) === true)) {
				throw new UnexpectedValueException('Each pinned output entry must be a record (an object).');
			}

			$items[] = [FlowItems::JSON => $record, FlowItems::BINARY => [], FlowItems::PAIRED_ITEM => null];
		}

		return $items;
	}//end itemsOf()
}//end class
