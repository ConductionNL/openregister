<?php
/**
 * ObjectHandoffInterface: hand an object over through one of its schema's declared handoffs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * Run one declared handoff on a source object.
 *
 * Integrations owns the handoff engine and binds it in its own wiring; the
 * Processes "Create or link an object" flow node reaches it through this port.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
interface ObjectHandoffInterface {

	/**
	 * Execute one declared handoff on a source object, or park it in queue mode.
	 *
	 * @param string $register  The source register slug or id.
	 * @param string $schema    The source schema slug or id.
	 * @param string $id        The source object id/uuid.
	 * @param string $handoffId The declared handoff entry id.
	 *
	 * @return array<string, mixed> `{status: executed, ...}` or `{status: parked, ...}`.
	 *
	 * @throws \OCA\OpenRegister\Exception\HandoffException       For not-declared / provider-unavailable (hide mode).
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller lacks write-on-source or create-on-target.
	 * @throws \Exception                                          Underlying write-path errors (surfaced after rollback).
	 *
	 * @deprecated Use handoff() with a HandoffRequest; execute() leaves in the next major release.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function execute(string $register, string $schema, string $id, string $handoffId): array;

	/**
	 * Execute one declared handoff: the typed form of execute().
	 *
	 * Without an app it runs for the current user; with an app it is an unattended run,
	 * refused unless the caller acts as that app for an organisation.
	 *
	 * @param HandoffRequest $request The source, the handoff entry, the queue flag, the correlation id and the app.
	 *
	 * @return array<string, mixed> `{status: executed, ...}` or `{status: parked, ...}`.
	 *
	 * @throws \OCA\OpenRegister\Exception\HandoffException       For not-declared / provider-unavailable (hide mode).
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not run it.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function handoff(HandoffRequest $request): array;
}//end interface
