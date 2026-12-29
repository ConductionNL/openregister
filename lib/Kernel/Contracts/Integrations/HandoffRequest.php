<?php

/**
 * OpenRegister HandoffRequest
 *
 * One request to execute a declared handoff on a source object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * One request to execute a declared handoff on a source object.
 *
 * Built by {@see HandoffService::execute()} from its arguments; the
 * correlation id is already resolved (reused on a queue drain, minted
 * otherwise).
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffRequest {

	/**
	 * Name the request.
	 *
	 * @param HandoffSourceRef $source        The source object.
	 * @param string           $handoffId     The declared handoff entry id.
	 * @param bool             $deferred      True when draining a parked queue entry.
	 * @param string           $correlationId The correlation id of this execution.
	 * @param string|null      $appId         The declaring app of an unattended run, null when a user acts.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function __construct(
		public readonly HandoffSourceRef $source,
		public readonly string $handoffId,
		public readonly bool $deferred,
		public readonly string $correlationId,
		public readonly ?string $appId=null,
	) {
	}//end __construct()
}//end class
