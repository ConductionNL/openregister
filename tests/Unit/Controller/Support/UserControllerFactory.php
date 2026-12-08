<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\UserController;

/**
 * Builds UserController from its services as separate arguments, wrapped into its constructor bundles.
 */
final class UserControllerFactory {
	/**
	 * The constructor arguments of UserController.
	 *
	 * @param string $appName Unused; kept so existing calls still fit.
	 * @param IRequest $request Constructor argument.
	 * @param UserService $userService Constructor argument.
	 * @param SecurityService $securityService Constructor argument.
	 * @param IUserManager $userManager Constructor argument.
	 * @param IUserSession $userSession Constructor argument.
	 * @param LoggerInterface $logger Constructor argument.
	 * @param IL10N $l10n Unused; kept so existing calls still fit.
	 * @param \OCP\Authentication\TwoFactorAuth\IRegistry|null $twoFactor Which factors users have; nobody has one when null.
	 * @param \OCP\IConfig|null $config System config for two-factor enforcement; enforcement is off when null.
	 * @param \OCP\IGroupManager|null $groupManager Group membership for enforced and excluded groups; nobody is in a group when null.
	 * @param \OCP\ISession|null $session The session the login regenerates; an inert session when null.
	 *
	 * @return array<int, mixed>
	 */
	public static function args(
		string $appName,
		\OCP\IRequest $request,
		\OCA\OpenRegister\Service\UserService $userService,
		\OCA\OpenRegister\Service\SecurityService $securityService,
		\OCP\IUserManager $userManager,
		\OCP\IUserSession $userSession,
		\Psr\Log\LoggerInterface $logger,
		\OCP\IL10N $l10n,
		?\OCP\Authentication\TwoFactorAuth\IRegistry $twoFactor = null,
		?\OCP\IConfig $config = null,
		?\OCP\IGroupManager $groupManager = null,
		?\OCP\ISession $session = null,
	): array {
		$test = new class('stubs') extends \PHPUnit\Framework\TestCase {
			/**
			 * A stub of the interface, for the collaborators a test leaves out.
			 *
			 * @param class-string $type The interface.
			 *
			 * @return object The stub.
			 */
			public function stubOf(string $type): object {
				return $this->createStub($type);
			}
		};

		return [
			$request,
			new \OCA\OpenRegister\Controller\Support\UserControllerServices(
				domain: new \OCA\OpenRegister\Controller\Support\UserDomain(
					userService: $userService,
					securityService: $securityService,
					userManager: $userManager,
					userSession: $userSession,
					secondFactor: new \OCA\OpenRegister\Controller\Support\LoginSecondFactorGate(
						registry: ($twoFactor ?? self::noSecondFactor()),
						config: ($config ?? $test->stubOf(\OCP\IConfig::class)),
						groupManager: ($groupManager ?? $test->stubOf(\OCP\IGroupManager::class)),
						logger: $logger,
					),
				),
				platform: new \OCA\OpenRegister\Controller\Support\UserPlatform(
					logger: $logger,
					session: ($session ?? $test->stubOf(\OCP\ISession::class)),
				),
			),
		];
	}

	/**
	 * A registry in which nobody has a second factor enabled.
	 *
	 * @return \OCP\Authentication\TwoFactorAuth\IRegistry
	 */
	public static function noSecondFactor(): \OCP\Authentication\TwoFactorAuth\IRegistry {
		return new class implements \OCP\Authentication\TwoFactorAuth\IRegistry {
			public function getProviderStates(\OCP\IUser $user): array {
				return [];
			}

			public function enableProviderFor(\OCP\Authentication\TwoFactorAuth\IProvider $provider, \OCP\IUser $user) {
			}

			public function disableProviderFor(\OCP\Authentication\TwoFactorAuth\IProvider $provider, \OCP\IUser $user) {
			}

			public function cleanUp(string $providerId) {
			}
		};
	}

	/**
	 * Build UserController; takes the same arguments as args().
	 *
	 * @param mixed ...$args Arguments for args(), positional or named.
	 *
	 * @return UserController
	 */
	public static function create(mixed ...$args): UserController {
		return new UserController(...self::args(...$args));
	}
}
