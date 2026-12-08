<?php

/**
 * Core port: whether a caller may act on a schema or object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;

/**
 * What a caller outside Core asks of the access checks (core.md section 3.2).
 *
 * Implemented by Service/Object/PermissionHandler; the methods are its own, so the
 * order and outcome of every check are the ones the handler has today.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectAccessInterface {

	/**
	 * Whether the asked action is permitted.
	 *
	 * @param PermissionAsk $ask The schema, action and subject asked about.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function hasPermission(PermissionAsk $ask): bool;

	/**
	 * Refuse the action on a schema when the caller may not take it.
	 *
	 * @param Schema $schema The schema.
	 * @param string $action The action (read, create, update, delete, ...).
	 *
	 * @return void
	 *
	 * @throws \Exception When the action is not permitted.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function checkPermission(Schema $schema, string $action): void;

	/**
	 * The effective authorization block of a schema, for one object when given.
	 *
	 * @param Schema        $schema The schema.
	 * @param ?ObjectEntity $object The object, when the rules depend on it.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function resolveAuthorization(Schema $schema, ?ObjectEntity $object=null): ?array;

	/**
	 * Whether a group rule lets the caller take an action.
	 *
	 * @param GroupRuleRequest $request The authorization, action and subject.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function hasGroupPermission(GroupRuleRequest $request): bool;

	/**
	 * The users who may read an object, or none when it is open or unresolvable.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getReadableByUsers(ObjectEntity $object): array;

	/**
	 * Forget the permission verdicts cached for this request.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function clearPermissionCache(): void;

	/**
	 * Refuse a file write on an archived or frozen object.
	 *
	 * @param ObjectEntity $object The object that owns the files.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\ObjectStateWriteException When the object is archived or frozen.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function assertFileWritable(ObjectEntity $object): void;
}//end interface
