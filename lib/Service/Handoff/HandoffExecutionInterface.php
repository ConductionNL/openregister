<?php

/**
 * HandoffExecutionInterface: Runs a declared handoff on an object, now or deferred.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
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

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Kernel\Contracts\Integrations\LifecycleHandoffsInterface;

/**
 * Runs a declared handoff on an object, now or deferred.
 *
 * One role of HandoffServiceInterface: a caller that needs only this role types against it.
 */
interface HandoffExecutionInterface extends LifecycleHandoffsInterface {
	/**
	 * Execute one declared handoff on a source object, or park it in queue mode.
	 *
	 * @param string      $register      The source register slug or id.
	 * @param string      $schema        The source schema slug or id.
	 * @param string      $id            The source object id/uuid.
	 * @param string      $handoffId     The declared handoff entry id.
	 * @param bool        $deferred      True when draining a parked queue entry.
	 * @param string|null $correlationId Correlation id to reuse (queue drain); minted when null.
	 *
	 * @return array<string, mixed> `{status: executed, ...}` or `{status: parked, ...}`.
	 *
	 * @throws \OCA\OpenRegister\Exception\HandoffException       For not-declared / provider-unavailable (hide mode).
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller lacks write-on-source or create-on-target.
	 * @throws \Exception             Underlying write-path errors (surfaced after rollback).
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A published signature consumer apps pass by name; splitting it breaks them.
	 */
	#[\Override]
	public function execute(
		string $register,
		string $schema,
		string $id,
		string $handoffId,
		bool $deferred = false,
		?string $correlationId = null,
	): array;
}//end interface
