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
use OCA\OpenRegister\Service\Object\FileWriteGuard;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\Object\TransitionGate;

/**
 * The object access port as a whole-table delete uses it: only the file write guard, the real one.
 *
 * PermissionHandler::assertFileWritable() delegates to FileWriteGuard unchanged, so a test of the
 * delete path that needs a frozen or archived row refused runs the same guard through this double.
 * Every other method of the port is out of that path and refuses to be called.
 */
final class FileGuardOnlyAccess implements ObjectAccessInterface {
	public function hasPermission(PermissionAsk $ask): bool {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function checkPermission(Schema $schema, string $action, PermissionCheckOptions $options=new PermissionCheckOptions()): void {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function resolveAuthorization(Schema $schema, ?ObjectEntity $object=null): ?array {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function resolveDeclaredAuthorization(Schema $schema, ?ObjectEntity $object=null): ?array {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function hasGroupPermission(GroupRuleRequest $request): bool {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function getReadableByUsers(ObjectEntity $object): array {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function readsAreOpen(ObjectEntity $object): bool {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function clearPermissionCache(): void {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function clearInheritFromPublicCache(?int $schemaId=null): void {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function isTransitionAuthorized(TransitionGate $gate, ?string $userId): bool {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function enforcedDenialFor(DenialQuestion $question, ?string $userId=null, array $context=[]): ?array {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function matrixWithAppRows(Schema $schema, array $matrix): array {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function admitsUnconditionally(?string $userId, array $userGroups, ?string $objectOwner, ?array $authorization=null): bool {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function getAuthorizedGroups(?array $authorization, string $action): array {
		throw new LogicException('Not used by the whole-table delete.');
	}

	public function assertFileWritable(ObjectEntity $object): void {
		(new FileWriteGuard())->assertWritable(object: $object);
	}

	public function hierarchyParentOf(Schema $schema): ?string {
		throw new LogicException('Not used by the whole-table delete.');
	}
}
