<?php

/**
 * Mints the owner token of one flow pass.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * A per-pass owner token: host, pid and a fresh random part, so a reaped claim
 * names the pass that abandoned it and two passes can never share a token.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
 */
final class FlowPassOwnerToken {

	/**
	 * A fresh owner token, at most 128 characters.
	 *
	 * @return string The owner token.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
	 */
	public function mint(): string {
		$host = gethostname();
		if (is_string($host) === false || $host === '') {
			$host = 'host';
		}

		$pid = getmypid();
		if (is_int($pid) === false) {
			$pid = 0;
		}

		return substr(sprintf('%s:%d:%s', $host, $pid, bin2hex(random_bytes(8))), 0, 128);
	}//end mint()
}//end class
