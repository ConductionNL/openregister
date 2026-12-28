<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\DeletedController;

/**
 * Builds DeletedController from its services as separate arguments, wrapped into its constructor bundles.
 */
final class DeletedControllerFactory {
	/**
	 * The constructor arguments of DeletedController.
	 *
	 * @param IRequest $request Constructor argument.
	 * @param MagicMapper $objectEntityMapper Constructor argument.
	 * @param RegisterMapper $registerMapper Constructor argument.
	 * @param IUserSession $userSession Constructor argument.
	 * @param AuditTrailMapper $auditTrailMapper Constructor argument.
	 * @param DeletionServiceBundle $deletion Constructor argument.
	 * @param DeletedObjectAuthorizer $authorizer Constructor argument.
	 * @param RenderObject $renderObject Constructor argument.
	 * @param LoggerInterface|null $logger Constructor argument.
	 *
	 * @return array<int, mixed>
	 */
	public static function args(
		\OCP\IRequest $request,
		\OCA\OpenRegister\Db\MagicMapper $objectEntityMapper,
		\OCA\OpenRegister\Db\RegisterMapper $registerMapper,
		\OCP\IUserSession $userSession,
		\OCA\OpenRegister\Db\AuditTrailMapper $auditTrailMapper,
		\OCA\OpenRegister\Service\Deletion\DeletionServiceBundle $deletion,
		\OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizer $authorizer,
		\OCA\OpenRegister\Service\Object\RenderObject $renderObject,
		?\Psr\Log\LoggerInterface $logger = null,
	): array {
		return [
			$request,
			new \OCA\OpenRegister\Controller\Support\DeletedControllerServices(
				store: new \OCA\OpenRegister\Controller\Support\DeletedStore(
					mappers: new \OCA\OpenRegister\Controller\Support\DeletedStoreMappers(
						objects: new \OCA\OpenRegister\Controller\Support\DeletedStoreObjects(
							objectEntityMapper: $objectEntityMapper,
							registerMapper: $registerMapper
						),
						trail: new \OCA\OpenRegister\Controller\Support\DeletedStoreTrail(
							auditTrailMapper: $auditTrailMapper
						)
					),
					deletion: $deletion
				),
				access: new \OCA\OpenRegister\Controller\Support\DeletedAccess(
					authorizer: $authorizer,
					renderObject: $renderObject,
					userSession: $userSession,
					logger: $logger,
				),
			),
		];
	}

	/**
	 * Build DeletedController; takes the same arguments as args().
	 *
	 * @param mixed ...$args Arguments for args(), positional or named.
	 *
	 * @return DeletedController
	 */
	public static function create(mixed ...$args): DeletedController {
		return new DeletedController(...self::args(...$args));
	}

	/**
	 * Build DeletedDestructionController; takes the same arguments as args().
	 *
	 * @param mixed ...$args Arguments for args(), positional or named.
	 *
	 * @return \OCA\OpenRegister\Controller\DeletedDestructionController
	 */
	public static function createDestruction(mixed ...$args): \OCA\OpenRegister\Controller\DeletedDestructionController {
		return new \OCA\OpenRegister\Controller\DeletedDestructionController(...self::args(...$args));
	}

	/**
	 * The DeletedDestructionController wired to the same request and services as a DeletedController.
	 *
	 * The destruction routes moved out of DeletedController; tests that build one
	 * controller and call both halves reach the destruction half through this.
	 *
	 * @param DeletedController $controller The controller whose wiring to share.
	 *
	 * @return \OCA\OpenRegister\Controller\DeletedDestructionController
	 */
	public static function destructionOf(DeletedController $controller): \OCA\OpenRegister\Controller\DeletedDestructionController {
		$read = static function (string $property) use ($controller): mixed {
			$reflection = new \ReflectionProperty($controller, $property);

			return $reflection->getValue($controller);
		};

		return new \OCA\OpenRegister\Controller\DeletedDestructionController($read('request'), $read('services'));
	}
}
