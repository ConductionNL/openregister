<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\ObjectRelationGraphController;
use OCA\OpenRegister\Controller\ObjectRelationsController;

/**
 * Builds ObjectRelationsController and ObjectRelationGraphController from their services as separate arguments,
 * wrapped into their shared constructor bundles.
 */
final class ObjectRelationsControllerFactory {
	/**
	 * The constructor arguments of ObjectRelationsController.
	 *
	 * @param string $appName Constructor argument.
	 * @param IRequest $request Constructor argument.
	 * @param ObjectRelationService $relations Constructor argument.
	 * @param RelationGraphService $graphs Constructor argument.
	 * @param ObjectService $objectService Constructor argument.
	 * @param ExportGate $exportGate Constructor argument.
	 * @param ObjectReadAccess $access Constructor argument.
	 * @param ObjectTreeService $trees Constructor argument.
	 * @param PurposeGuard $purposeGuard Constructor argument.
	 * @param RegisterMapper $registerMapper Constructor argument.
	 * @param PermissionCheckInterface|null $permissions The update-right check; null grants every update.
	 *
	 * @return array<int, mixed>
	 */
	public static function args(
		string $appName,
		\OCP\IRequest $request,
		\OCA\OpenRegister\Service\Relation\ObjectRelationService $relations,
		\OCA\OpenRegister\Service\Relation\RelationGraphService $graphs,
		\OCA\OpenRegister\Service\ObjectService $objectService,
		\OCA\OpenRegister\Service\Export\ExportGate $exportGate,
		\OCA\OpenRegister\Service\Object\ObjectReadAccess $access,
		\OCA\OpenRegister\Service\Relation\ObjectTreeService $trees,
		\OCA\OpenRegister\Service\Audit\PurposeGuard $purposeGuard,
		\OCA\OpenRegister\Db\RegisterMapper $registerMapper,
		?\OCA\OpenRegister\Service\Object\PermissionCheckInterface $permissions = null,
	): array {
		$permissions ??= new class implements \OCA\OpenRegister\Service\Object\PermissionCheckInterface {
			/**
			 * Grant every ask.
			 *
			 * @param \OCA\OpenRegister\Service\Object\PermissionAsk $ask   The ask.
			 * @param bool                                          $_rbac Unused.
			 *
			 * @return bool Always true.
			 */
			public function hasPermission(\OCA\OpenRegister\Service\Object\PermissionAsk $ask, bool $_rbac = true): bool {
				return true;
			}

			/**
			 * No update crosses organisations here.
			 *
			 * @param \OCA\OpenRegister\Db\Schema       $schema The schema.
			 * @param \OCA\OpenRegister\Db\ObjectEntity $row    The row.
			 *
			 * @return bool Always false.
			 */
			public function updateCrossesOrganisations(\OCA\OpenRegister\Db\Schema $schema, \OCA\OpenRegister\Db\ObjectEntity $row): bool {
				return false;
			}
		};

		return [
			$request,
			new \OCA\OpenRegister\Controller\Support\ObjectRelationsControllerServices(
				graph: new \OCA\OpenRegister\Controller\Support\ObjectRelationsGraph(
					relations: $relations,
					objectService: $objectService,
				),
				guards: new \OCA\OpenRegister\Controller\Support\ObjectRelationsGuards(
					access: $access,
					permissions: $permissions,
				),
			),
		];
	}

	/**
	 * Build ObjectRelationsController; takes the same arguments as args().
	 *
	 * @param mixed ...$args Arguments for args(), positional or named.
	 *
	 * @return ObjectRelationsController
	 */
	public static function create(mixed ...$args): ObjectRelationsController {
		return new ObjectRelationsController(...self::args(...$args));
	}

	/**
	 * Build ObjectRelationGraphController; takes the same arguments as args().
	 *
	 * @param mixed ...$args Arguments for args(), positional or named.
	 *
	 * @return ObjectRelationGraphController
	 */
	public static function createGraph(mixed ...$args): ObjectRelationGraphController {
		return new ObjectRelationGraphController(...self::graphArgs(...$args));
	}

	/**
	 * The constructor arguments of ObjectRelationGraphController; takes the same arguments as args().
	 *
	 * @param string                                             $appName        Unused; kept so both controllers take one argument list.
	 * @param \OCP\IRequest                                      $request        Constructor argument.
	 * @param \OCA\OpenRegister\Service\Relation\ObjectRelationService $relations      Unused here.
	 * @param \OCA\OpenRegister\Service\Relation\RelationGraphService  $graphs         Constructor argument.
	 * @param \OCA\OpenRegister\Service\ObjectService                  $objectService  Unused here.
	 * @param \OCA\OpenRegister\Service\Export\ExportGate              $exportGate     Constructor argument.
	 * @param \OCA\OpenRegister\Service\Object\ObjectReadAccess        $access         Constructor argument.
	 * @param \OCA\OpenRegister\Service\Relation\ObjectTreeService     $trees          Constructor argument.
	 * @param \OCA\OpenRegister\Service\Audit\PurposeGuard             $purposeGuard   Constructor argument.
	 * @param \OCA\OpenRegister\Db\RegisterMapper                      $registerMapper Constructor argument.
	 * @param \OCA\OpenRegister\Service\Object\PermissionCheckInterface|null $permissions Unused here.
	 *
	 * @return array<int, mixed>
	 */
	public static function graphArgs(
		string $appName,
		\OCP\IRequest $request,
		\OCA\OpenRegister\Service\Relation\ObjectRelationService $relations,
		\OCA\OpenRegister\Service\Relation\RelationGraphService $graphs,
		\OCA\OpenRegister\Service\ObjectService $objectService,
		\OCA\OpenRegister\Service\Export\ExportGate $exportGate,
		\OCA\OpenRegister\Service\Object\ObjectReadAccess $access,
		\OCA\OpenRegister\Service\Relation\ObjectTreeService $trees,
		\OCA\OpenRegister\Service\Audit\PurposeGuard $purposeGuard,
		\OCA\OpenRegister\Db\RegisterMapper $registerMapper,
		?\OCA\OpenRegister\Service\Object\PermissionCheckInterface $permissions = null,
	): array {
		return [
			$request,
			new \OCA\OpenRegister\Controller\Support\ObjectRelationGraphServices(
				graphs: $graphs,
				exportGate: $exportGate,
				trees: $trees,
				purposeScope: new \OCA\OpenRegister\Controller\Support\ObjectRelationsPurposeScope(
					access: $access,
					purposeGuard: $purposeGuard,
					registerMapper: $registerMapper,
				),
			),
		];
	}
}
