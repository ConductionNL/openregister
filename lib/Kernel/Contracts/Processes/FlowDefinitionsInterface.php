<?php
/**
 * FlowDefinitionsInterface: installing, changing, publishing and removing a flow definition.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

/**
 * Flow definitions, for an area above Processes that ships or imports them.
 *
 * A definition is an array of the flow's declared fields: `name`, `description`,
 * `trigger`, `triggerRegister`, `triggerSchema`, `cron`, `executionMode`, `nodes`,
 * `edges`, `annotations`, `limits`, `applicationSlug`.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
interface FlowDefinitionsInterface {

	/**
	 * The execution mode a definition that names none runs in: queued for the background worker. The value of
	 * `Flow::MODE_ASYNC`, which a test pins to it.
	 *
	 * @var string
	 */
	public const MODE_ASYNC = 'async';

	/**
	 * The flow with this uuid as the caller's organisation may read it, null when there is none.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return array<string, mixed>|null The flow as it serialises, with `publishedVersion` (int|null).
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function find(string $uuid): ?array;

	/**
	 * Store a new, disabled flow from a definition.
	 *
	 * Only the declared fields the definition holds are set. An optional `uuid` is
	 * kept, otherwise one is minted. With `byCaller` true the flow is first refused
	 * when the caller may not author one of its steps, then belongs to the
	 * signed-in caller and their active organisation, and is refused when either is
	 * missing; without it the flow is shipped: no personal owner, and the
	 * active organisation, else the default one (what a new entity gets).
	 *
	 * @param array<string, mixed> $definition The declared fields.
	 * @param string               $owner      The app the flow belongs to.
	 *
	 * @return string The new flow's uuid.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function install(array $definition, string $owner): string;

	/**
	 * Change a stored flow's declared fields, and `enabled`; nothing is written when nothing changes.
	 *
	 * @param string               $uuid       The flow uuid.
	 * @param array<string, mixed> $definition The declared fields to set.
	 *
	 * @return bool Whether anything changed (and was written).
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such flow.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function update(string $uuid, array $definition): bool;

	/**
	 * Publish a flow's head: as its first version, or as a shipped update of the one published.
	 *
	 * @param string $uuid          The flow uuid.
	 * @param bool   $shippedUpdate Whether the head goes out as the next version of an already published flow.
	 *
	 * @return int|null The version number published; null when a shipped update found no published version to follow.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such flow.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function publish(string $uuid, bool $shippedUpdate): ?int;

	/**
	 * Whether a flow with this uuid is stored, whoever's it is: unlike find(), not scoped to the caller.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return bool
	 *
	 * @throws \Throwable When the read fails for another reason than that the flow is not there.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function isStored(string $uuid): bool;

	/**
	 * Delete a stored flow with its trigger rows.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return bool True when the flow is gone (also when it already was), false when the delete failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function remove(string $uuid): bool;
}//end interface
