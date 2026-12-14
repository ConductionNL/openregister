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
use OCA\OpenRegister\Service\Object\DenialQuestion;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\Object\TransitionGate;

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
	 * The authorization-block key that holds a department matrix
	 * (`DepartmentMatrixCompiler::KEY`, asserted equal by a unit test).
	 *
	 * @var string
	 */
	public const MATRIX_KEY = 'matrix';

	/**
	 * The matrix key naming the provider its rows come from
	 * (`DepartmentMatrixValidator::ROWS_FROM_KEY`, asserted equal by a unit test).
	 *
	 * @var string
	 */
	public const MATRIX_ROWS_FROM_KEY = 'rowsFrom';

	/**
	 * The authorization-block key that names an object's owning group
	 * (`ObjectScopeResolverInterface::OWNER_GROUP_KEY`, asserted equal by a unit test).
	 *
	 * @var string
	 */
	public const OWNER_GROUP_KEY = 'ownerGroup';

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
	 * The options name the user, the object owner, the object and the register
	 * the question is about; the default asks it of the session user alone.
	 *
	 * @param Schema                 $schema  The schema.
	 * @param string                 $action  The action (read, create, update, delete, ...).
	 * @param PermissionCheckOptions $options Who asks, and about which object.
	 *
	 * @return void
	 *
	 * @throws \Exception When the action is not permitted.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function checkPermission(Schema $schema, string $action, PermissionCheckOptions $options=new PermissionCheckOptions()): void;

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
	 * The authorization block as declared, before the matrix is compiled, expiries applied or a token narrows it.
	 *
	 * @param Schema        $schema The schema.
	 * @param ?ObjectEntity $object The object, whose own block layers on top.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws \Exception When the register cascade cannot be resolved; callers deny.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function resolveDeclaredAuthorization(Schema $schema, ?ObjectEntity $object=null): ?array;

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
	 * True when the object's schema names no reader groups, so the object may be announced to anybody.
	 *
	 * An empty getReadableByUsers() answer also comes from an unresolvable schema or authorization; this tells the open case apart.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function readsAreOpen(ObjectEntity $object): bool;

	/**
	 * Forget the permission verdicts cached for this request.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function clearPermissionCache(): void;

	/**
	 * A schema's declared department matrix with the rows its providing apps contribute.
	 *
	 * @param Schema               $schema The schema whose matrix this is.
	 * @param array<string, mixed> $matrix The declared matrix.
	 *
	 * @return array<string, mixed> The matrix as the checks compile it.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function matrixWithAppRows(Schema $schema, array $matrix): array;

	/**
	 * Whether a caller is admitted to an object without any rule: its owner, its owning group, or an administrator.
	 *
	 * @param string|null               $userId        The caller, or null when anonymous.
	 * @param array<int, string>        $userGroups    The caller's group ids.
	 * @param string|null               $objectOwner   The object's owner.
	 * @param array<string, mixed>|null $authorization The object's authorization block.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function admitsUnconditionally(?string $userId, array $userGroups, ?string $objectOwner, ?array $authorization=null): bool;

	/**
	 * The enforced denial that decides a verb for a caller, or null when none reaches them.
	 *
	 * @param DenialQuestion       $question The cascaded authorization block, the verb and the row, when there is one.
	 * @param string|null          $userId   The caller, or null to resolve from the session.
	 * @param array<string, mixed> $context  Where this happened, for the staging record.
	 *
	 * @return array{rule: mixed, principal: string, action: string, conditional: bool}|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function enforcedDenialFor(DenialQuestion $question, ?string $userId = null, array $context = []): ?array;

	/**
	 * The group entries an authorization block grants an action to; empty means every group.
	 *
	 * @param array<string, mixed>|null $authorization The schema's authorization block.
	 * @param string                    $action        The action.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getAuthorizedGroups(?array $authorization, string $action): array;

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

	/**
	 * Forget the inherit-from-public verdicts cached for one schema, or for every schema when null.
	 *
	 * @param int|null $schemaId The schema whose verdicts are forgotten; null for all.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function clearInheritFromPublicCache(?int $schemaId=null): void;

	/**
	 * The parent property of the hierarchy a schema declares, the one access inheritance travels along; null without one.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string|null The parent property, or null without a hierarchy.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function hierarchyParentOf(Schema $schema): ?string;

	/**
	 * Whether a user may perform a lifecycle transition that declares an `authorization` list (fail-closed).
	 *
	 * @param TransitionGate $gate   The permitted group ids / `{role}` entries and the schema they belong to.
	 * @param string|null    $userId Caller uid, or null for an anonymous principal.
	 *
	 * @return bool True when the caller is authorised.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	public function isTransitionAuthorized(TransitionGate $gate, ?string $userId): bool;
}//end interface
