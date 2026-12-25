<?php

/**
 * OpenRegister FlowRunSampledJson
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\FlowRun;

use OCA\OpenRegister\Db\FlowRun;

/**
 * One run as the API serves it by default: its items as an exact count plus a bounded sample.
 *
 * A large sync run carried thousands of items, and serving them whole made the
 * run page take a minute to open and crashed the browser. The page reads
 * neither `items` nor `placeItems`, so the read serves the first SAMPLE items
 * of each, the same shapes, with `itemCount` exact and `itemsTruncated` set
 * when items were left out. The stored row is unchanged. A finished top-level
 * run stores only its sample, and its exact count ({@see FlowRunTerminalItems}).
 *
 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-run-read-serves-its-items-as-a-count-and-a-bounded-sample
 */
final class FlowRunSampledJson {

	/**
	 * The run as plain data, with its items sampled.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return array<string, mixed> The run as plain data.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-run-read-serves-its-items-as-a-count-and-a-bounded-sample
	 */
	public function serialise(FlowRun $run): array {
		$json = $run->jsonSerialize();
		$items = array_values((array)($json['items'] ?? []));
		$keep  = (new FlowRunTerminalPlaceItems())->keepFor(run: $run);
		$json['items'] = array_slice($items, 0, $keep);
		$json['itemCount'] = ((new FlowRunTerminalItems())->countOf(run: $run) ?? count($items));
		$json['itemsTruncated'] = ($json['itemCount'] > $keep);
		if (is_array($json['placeItems'] ?? null) === true) {
			$json['placeItems'] = (new FlowRunTerminalPlaceItems())->sampled(placeItems: $json['placeItems'], keep: $keep);
		}

		return $json;
	}//end serialise()
}//end class
