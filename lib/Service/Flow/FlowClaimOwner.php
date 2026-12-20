<?php

/**
 * OpenRegister FlowClaimOwner
 *
 * Mints the owner token a flow pass claims places under. Each pass takes a
 * fresh one, so a reaped claim names the pass that abandoned it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The per-pass claim owner token.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
 */
final class FlowClaimOwner {

	/**
	 * A per-pass owner token: instance, pid and a fresh uuid, so a reaped claim
	 * names the pass that abandoned it and two passes can never share a token.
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
