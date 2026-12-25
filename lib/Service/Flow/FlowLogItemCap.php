<?php

/**
 * FlowLogItemCap: bounds the bytes of each item a run's step trace keeps.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The step trace samples at most five items per step, but kept each of them
 * whole: one item holding a fetched page of a thousand records was stored three
 * times (trigger in, trigger out, next step in). An item larger than MAX_BYTES
 * is replaced in the trace by a marker with its size and a short preview. The
 * run itself still hands the whole item on; only the trace is bounded.
 */
final class FlowLogItemCap {
	/**
	 * The most JSON bytes one traced item may take before it is replaced.
	 */
	public const MAX_BYTES = 16384;

	/**
	 * How many bytes of the item's JSON the marker keeps as a preview.
	 */
	public const PREVIEW_BYTES = 1024;

	/**
	 * The marker key that says the traced item was cut.
	 */
	public const MARKER = '_logTruncated';

	/**
	 * A bounded sample of an item list for the trace: the true `count`, whether
	 * `items` is all of them, and at most FlowEngine::LOG_ITEM_SAMPLE items,
	 * each under the byte cap.
	 *
	 * @param array $items The item list.
	 *
	 * @return array{count: int, truncated: bool, items: array<int, mixed>} The sample.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-step-trace-keeps-each-sampled-item-under-a-byte-cap
	 */
	public function sample(array $items): array {
		$total = count($items);

		return [
			'count'     => $total,
			'truncated' => ($total > FlowEngine::LOG_ITEM_SAMPLE),
			'items'     => $this->capAll(items: array_slice($items, 0, FlowEngine::LOG_ITEM_SAMPLE)),
		];
	}//end sample()

	/**
	 * Each item of a sampled list, bounded.
	 *
	 * @param array<int, mixed> $items The sampled items.
	 *
	 * @return array<int, mixed> The same items, an oversize one replaced by its marker.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-step-trace-keeps-each-sampled-item-under-a-byte-cap
	 */
	public function capAll(array $items): array {
		return array_map(fn (mixed $item): mixed => $this->cap(item: $item), $items);
	}//end capAll()

	/**
	 * One item, or its marker when its JSON is larger than MAX_BYTES.
	 *
	 * @param mixed $item The traced item.
	 *
	 * @return mixed The item, or `{json: {_logTruncated: true, bytes, preview}}`.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-step-trace-keeps-each-sampled-item-under-a-byte-cap
	 */
	public function cap(mixed $item): mixed {
		$encoded = json_encode($item, (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
		if ($encoded === false || strlen($encoded) <= self::MAX_BYTES) {
			return $item;
		}

		return [
			FlowItems::JSON => [
				self::MARKER => true,
				'bytes'      => strlen($encoded),
				'preview'    => mb_strcut($encoded, 0, self::PREVIEW_BYTES, 'UTF-8'),
			],
		];
	}//end cap()
}//end class
