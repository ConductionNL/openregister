<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\FederationController;

/**
 * Builds FederationController from its services as separate arguments, wrapped into its constructor bundles.
 */
final class FederationControllerFactory {
	/**
	 * The constructor arguments of FederationController.
	 *
	 * @param string $appName Constructor argument.
	 * @param IRequest $request Constructor argument.
	 * @param FederatedShareMapper $shareMapper Constructor argument.
	 * @param ObjectService $objectService Constructor argument.
	 * @param FederationShareService $shareService Constructor argument.
	 * @param IThrottler $throttler Constructor argument.
	 * @param LoggerInterface $logger Constructor argument.
	 * @param \OCA\OpenRegister\Kernel\Contracts\Core\CreatorReadablePropertiesInterface|null $creatorProperties Defaults to one that serves every property.
	 * @param \OCA\OpenRegister\Service\Federation\RemoteRecipientGate|null $remoteRecipients Defaults to one that refuses nothing.
	 *
	 * @return array<int, mixed>
	 */
	public static function args(
		string $appName,
		\OCP\IRequest $request,
		\OCA\OpenRegister\Db\FederatedShareMapper $shareMapper,
		\OCA\OpenRegister\Service\ObjectService $objectService,
		\OCA\OpenRegister\Service\FederationShareService $shareService,
		\OCP\Security\Bruteforce\IThrottler $throttler,
		\Psr\Log\LoggerInterface $logger,
		?\OCA\OpenRegister\Kernel\Contracts\Core\CreatorReadablePropertiesInterface $creatorProperties = null,
		?\OCA\OpenRegister\Service\Federation\RemoteRecipientGate $remoteRecipients = null,
	): array {
		return [
			$appName,
			$request,
			new \OCA\OpenRegister\Controller\Support\FederationControllerServices(
				shareMapper: $shareMapper,
				objectService: $objectService,
				shareService: $shareService,
				throttler: $throttler,
				creatorProperties: ($creatorProperties ?? self::servingEveryProperty()),
				remoteRecipients: ($remoteRecipients ?? self::refusingNoRecipient()),
			),
			$logger,
		];
	}

	/**
	 * A property filter that serves the rendered object unchanged.
	 *
	 * @return \OCA\OpenRegister\Kernel\Contracts\Core\CreatorReadablePropertiesInterface
	 */
	private static function servingEveryProperty(): \OCA\OpenRegister\Kernel\Contracts\Core\CreatorReadablePropertiesInterface {
		return new class implements \OCA\OpenRegister\Kernel\Contracts\Core\CreatorReadablePropertiesInterface {
			public function readable(\OCA\OpenRegister\Kernel\Contracts\Core\FederatedShareInterface $share, \OCA\OpenRegister\Db\ObjectEntity $object, array $rendered): array {
				return $rendered;
			}
		};
	}

	/**
	 * A recipient gate that refuses nobody, for tests about something else.
	 *
	 * @return \OCA\OpenRegister\Service\Federation\RemoteRecipientGate
	 */
	private static function refusingNoRecipient(): \OCA\OpenRegister\Service\Federation\RemoteRecipientGate {
		return new class extends \OCA\OpenRegister\Service\Federation\RemoteRecipientGate {
			public function __construct() {
			}

			public function refuses(\OCA\OpenRegister\Db\FederatedShare $share, \OCA\OpenRegister\Db\ObjectEntity $object, string $verb): bool {
				return false;
			}
		};
	}

	/**
	 * Build FederationController; takes the same arguments as args().
	 *
	 * @param mixed ...$args Arguments for args(), positional or named.
	 *
	 * @return FederationController
	 */
	public static function create(mixed ...$args): FederationController {
		return new FederationController(...self::args(...$args));
	}
}
