<?php

/**
 * Who a queued flow run is attributed to, and which published version it runs.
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
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The attribution and pinned version a queued run is stamped with. Both are
 * settled before the row is built: the attribution by the admission, the
 * version by the version pin.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunStamp {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $attribution The resolved attribution (user, organisation, ...).
	 * @param int|null             $version     The pinned published version, or null.
	 */
	public function __construct(
		public readonly array $attribution,
		public readonly ?int $version,
	) {
	}//end __construct()

	/**
	 * The user the run is attributed to, or null when there is none.
	 *
	 * @return mixed The attribution's user.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function user(): mixed {
		return ($this->attribution['user'] ?? null);
	}//end user()

	/**
	 * The row builder for a run with this stamp and the given credential identity.
	 *
	 * @param string|null $credentialIdentity The user whose credentials the run lends.
	 *
	 * @return FlowRunRow The row builder.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function row(?string $credentialIdentity): FlowRunRow {
		return new FlowRunRow(attribution: $this->attribution, version: $this->version, credentialIdentity: $credentialIdentity);
	}//end row()
}//end class
