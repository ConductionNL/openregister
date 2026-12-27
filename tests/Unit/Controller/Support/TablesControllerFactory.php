<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\TablesController;

/**
 * Builds TablesController from its services as separate arguments, wrapped into its constructor bundles.
 */
final class TablesControllerFactory {
	/**
	 * The constructor arguments of TablesController.
	 *
	 * @param mixed $appName Constructor argument.
	 * @param IRequest $request Constructor argument.
	 * @param MagicMapperInterface $magicMapper Constructor argument.
	 * @param RegisterMapperInterface $registerMapper Constructor argument.
	 * @param SchemaMapperInterface $schemaMapper Constructor argument.
	 * @param LoggerInterface $logger Constructor argument.
	 * @param IUserSession $userSession Constructor argument.
	 * @param IGroupManager $groupManager Constructor argument.
	 *
	 * @return array<int, mixed>
	 */
	public static function args(
		mixed $appName,
		\OCP\IRequest $request,
		\OCA\OpenRegister\Db\MagicMapperInterface $magicMapper,
		\OCA\OpenRegister\Db\RegisterMapperInterface $registerMapper,
		\OCA\OpenRegister\Db\SchemaMapperInterface $schemaMapper,
		\Psr\Log\LoggerInterface $logger,
		\OCP\IUserSession $userSession,
		\OCP\IGroupManager $groupManager,
	): array {
		return [
			$appName,
			$request,
			new \OCA\OpenRegister\Controller\Support\TablesControllerServices(
				catalog: new class($magicMapper, $registerMapper, $schemaMapper) implements \OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface {
					public function __construct(
						private readonly \OCA\OpenRegister\Db\MagicMapperInterface $tables,
						private readonly \OCA\OpenRegister\Db\RegisterMapperInterface $registers,
						private readonly \OCA\OpenRegister\Db\SchemaMapperInterface $schemas,
					) {
					}

					public function registers(): \OCA\OpenRegister\Db\RegisterMapperInterface {
						return $this->registers;
					}

					public function schemas(): \OCA\OpenRegister\Db\SchemaMapperInterface {
						return $this->schemas;
					}

					public function tables(): \OCA\OpenRegister\Db\MagicMapperInterface {
						return $this->tables;
					}
				},
				userSession: $userSession,
				groupManager: $groupManager,
			),
			$logger,
		];
	}

	/**
	 * Build TablesController; takes the same arguments as args().
	 *
	 * @param mixed ...$args Arguments for args(), positional or named.
	 *
	 * @return TablesController
	 */
	public static function create(mixed ...$args): TablesController {
		return new TablesController(...self::args(...$args));
	}
}
