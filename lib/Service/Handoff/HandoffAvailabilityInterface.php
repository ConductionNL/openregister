<?php

/**
 * HandoffAvailabilityInterface: Lists the handoffs available on an object and runs one on behalf of an app.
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

/**
 * Lists the handoffs available on an object and runs one on behalf of an app.
 *
 * One role of HandoffServiceInterface: a caller that needs only this role types against it.
 */
interface HandoffAvailabilityInterface {
	/**
	 * Report, per declared handoff on the object's schema, whether it can run.
	 *
	 * @param HandoffSourceRef $ref The register and schema (slug or id) and the object id/uuid.
	 *
	 * @return array<int, array<string, mixed>> One availability record per declared handoff.
	 *
	 * @throws \Exception When the object cannot be read by the caller.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function listAvailability(HandoffSourceRef $ref): array;

	/**
	 * Execute a declared handoff unattended, as the app that declared it.
	 *
	 * @param string $appId     The declaring app's id.
	 * @param string $register  The source register slug or id.
	 * @param string $schema    The source schema slug or id.
	 * @param string $id        The source object id/uuid.
	 * @param string $handoffId The declared handoff entry id.
	 *
	 * @return array<string, mixed> The executed result.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-an-unattended-handoff-runs-as-the-app-that-declared-it
	 */
	public function executeAsApp(string $appId, string $register, string $schema, string $id, string $handoffId): array;
}//end interface
