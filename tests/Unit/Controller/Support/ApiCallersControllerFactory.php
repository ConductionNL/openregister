<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\ApiCallersController;

/**
 * Builds ApiCallersController from its services as separate arguments, wrapped into its constructor bundle.
 */
final class ApiCallersControllerFactory {
	/**
	 * The constructor arguments of ApiCallersController.
	 *
	 * @param string $appName Ignored: the controller uses Application::APP_ID.
	 * @param IRequest $request Constructor argument.
	 * @param ApiCallRecordMapper $records Constructor argument.
	 * @param ApiVersionCatalogue $catalogue The catalogue the versions port answers from.
	 * @param IAppConfig $appConfig Constructor argument.
	 * @param ControllerSession $session Constructor argument.
	 *
	 * @return array<int, mixed>
	 */
	public static function args(
		string $appName,
		\OCP\IRequest $request,
		\OCA\OpenRegister\Db\ApiCallRecordMapper $records,
		\OCA\OpenRegister\Service\ApiVersion\ApiVersionCatalogue $catalogue,
		\OCP\IAppConfig $appConfig,
		\OCA\OpenRegister\Controller\Support\ControllerSession $session,
	): array {
		return [
			$request,
			new \OCA\OpenRegister\Controller\Support\ApiCallersControllerServices(
				records: $records,
				catalogue: self::versions(catalogue: $catalogue),
				appConfig: $appConfig,
				session: $session,
				dates: new \OCA\OpenRegister\Service\DateTimeNormalizer(logger: new \Psr\Log\NullLogger()),
			),
		];
	}//end args()

	/**
	 * The versions port the controller asks, answered from the catalogue a test hands.
	 *
	 * Only the catalogue-backed methods are answered; negotiation and capabilities
	 * are never asked by this controller.
	 *
	 * @param ApiVersionCatalogue $catalogue The catalogue to answer from.
	 *
	 * @return \OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionsInterface
	 */
	private static function versions(
		\OCA\OpenRegister\Service\ApiVersion\ApiVersionCatalogue $catalogue
	): \OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionsInterface {
		return new class($catalogue) implements \OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionsInterface {
			public function __construct(private readonly \OCA\OpenRegister\Service\ApiVersion\ApiVersionCatalogue $catalogue) {
			}

			public function all(): array {
				return $this->catalogue->all();
			}

			public function current(): \OCA\OpenRegister\Service\ApiVersion\ApiVersionInterface {
				return $this->catalogue->current();
			}

			public function negotiate(\OCP\IRequest $request): \OCA\OpenRegister\Service\ApiVersion\ApiVersionNegotiationInterface {
				throw new \LogicException('ApiCallersController does not negotiate a version.');
			}

			public function publicCapabilities(): array {
				throw new \LogicException('ApiCallersController does not read capabilities.');
			}

			public function acceptableIdentifiers(): array {
				return $this->catalogue->servedIdentifiers();
			}

			public function rejections(): array {
				return $this->catalogue->rejections();
			}

			public function inspect(array $declarations): array {
				return $this->catalogue->inspect(declarations: $declarations);
			}
		};
	}//end versions()

	/**
	 * Build ApiCallersController; takes the same arguments as args().
	 *
	 * @param mixed ...$args Arguments for args(), positional or named.
	 *
	 * @return ApiCallersController
	 */
	public static function create(mixed ...$args): ApiCallersController {
		return new ApiCallersController(...self::args(...$args));
	}//end create()
}//end class
