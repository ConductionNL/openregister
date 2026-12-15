<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Support;

use LogicException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\DenialQuestion;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\Object\TransitionGate;
use OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators;

/**
 * The object access port as the saved views use it: only the hierarchy reader, the real one.
 *
 * PermissionHandler::hierarchyParentOf() delegates to AccessDeclarationValidators unchanged, so a
 * tree view test runs the same reader through this double. Every other method of the port is out
 * of that path and refuses to be called.
 */
final class HierarchyOnlyAccess implements ObjectAccessInterface {
	public function hasPermission(PermissionAsk $ask): bool {
		throw new LogicException('Not used by the saved views.');
	}

	public function checkPermission(Schema $schema, string $action, PermissionCheckOptions $options=new PermissionCheckOptions()): void {
		throw new LogicException('Not used by the saved views.');
	}

	public function resolveAuthorization(Schema $schema, ?ObjectEntity $object=null): ?array {
		throw new LogicException('Not used by the saved views.');
	}

	public function resolveDeclaredAuthorization(Schema $schema, ?ObjectEntity $object=null): ?array {
		throw new LogicException('Not used by the saved views.');
	}

	public function hasGroupPermission(GroupRuleRequest $request): bool {
		throw new LogicException('Not used by the saved views.');
	}

	public function getReadableByUsers(ObjectEntity $object): array {
		throw new LogicException('Not used by the saved views.');
	}

	public function readsAreOpen(ObjectEntity $object): bool {
		throw new LogicException('Not used by the saved views.');
	}

	public function clearPermissionCache(): void {
		throw new LogicException('Not used by the saved views.');
	}

	public function clearInheritFromPublicCache(?int $schemaId=null): void {
		throw new LogicException('Not used by the saved views.');
	}

	public function assertFileWritable(ObjectEntity $object): void {
		throw new LogicException('Not used by the saved views.');
	}

	public function isTransitionAuthorized(TransitionGate $gate, ?string $userId): bool {
		throw new LogicException('Not used by the saved views.');
	}

	public function enforcedDenialFor(DenialQuestion $question, ?string $userId=null, array $context=[]): ?array {
		throw new LogicException('Not used by the saved views.');
	}

	public function getAuthorizedGroups(?array $authorization, string $action): array {
		throw new LogicException('Not used by the saved views.');
	}

	public function matrixWithAppRows(Schema $schema, array $matrix): array {
		throw new LogicException('Not used by the saved views.');
	}

	public function admitsUnconditionally(?string $userId, array $userGroups, ?string $objectOwner, ?array $authorization=null): bool {
		throw new LogicException('Not used by the saved views.');
	}

	public function hierarchyParentOf(Schema $schema): ?string {
		return AccessDeclarationValidators::hierarchyParentOf(schema: $schema);
	}

	public function matrixWithAppRows(Schema $schema, array $matrix): array {
		throw new LogicException('Not used by the saved views.');
	}

	public function admitsUnconditionally(?string $userId, array $userGroups, ?string $objectOwner, ?array $authorization=null): bool {
		throw new LogicException('Not used by the saved views.');
	}
}
