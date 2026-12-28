<?php

/**
 * OpenRegister Handoff Aggregate Port
 *
 * What an aggregate run needs from the outside: the candidate source objects,
 * a receiver for each group's payload and a writer for each member's status.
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
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

/**
 * The source objects, the receiver and the status writer of one aggregate run.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
interface HandoffAggregatePort {

	/**
	 * The candidate source objects; each carries an `id`.
	 *
	 * @return list<array<string, mixed>> The objects.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function candidates(): array;

	/**
	 * Hand one group's payload to the receiver.
	 *
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return bool True when the receiver accepts it.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function deliver(array $payload): bool;

	/**
	 * Write a status onto one member.
	 *
	 * @param string                $memberId The member's id.
	 * @param array<string, string> $set      `{statusField: status}`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function saveStatus(string $memberId, array $set): void;
}//end interface
