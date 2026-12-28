<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\LinkedEntityController;

/**
 * Builds LinkedEntityController from its services as separate arguments, wrapped into its constructor bundle.
 */
final class LinkedEntityControllerFactory {
	/**
	 * The constructor arguments of LinkedEntityController.
	 *
	 * @param string $appName Ignored: the controller uses Application::APP_ID.
	 * @param IRequest $request Constructor argument.
	 * @param LinkedEntityServiceInterface $linkedEntityService Constructor argument.
	 * @param LoggerInterface $logger Constructor argument.
	 * @param IUserSession $userSession Constructor argument.
	 * @param IGroupManager $groupManager Constructor argument.
	 * @param EmailLinkServiceInterface|null $emailLinks Mail account ownership; null owns no account for anybody.
	 * @param \OCA\OpenRegister\Kernel\Contracts\ObjectReadCheckInterface|null $readAccess Object read check; null reads nothing.
	 *
	 * @return array<int, mixed>
	 */
	public static function args(
		string $appName,
		\OCP\IRequest $request,
		\OCA\OpenRegister\Service\LinkedEntityServiceInterface $linkedEntityService,
		\Psr\Log\LoggerInterface $logger,
		\OCP\IUserSession $userSession,
		\OCP\IGroupManager $groupManager,
		?\OCA\OpenRegister\Service\EmailLinkServiceInterface $emailLinks = null,
		?\OCA\OpenRegister\Kernel\Contracts\ObjectReadCheckInterface $readAccess = null,
		?\OCA\OpenRegister\Db\EmailLink\EmailLinkMessageIdsInterface $messageIdLinks = null,
		?\OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface $objects = null,
	): array {
		return [
			$request,
			new \OCA\OpenRegister\Controller\Support\LinkedEntityControllerServices(
				linkedEntityService: $linkedEntityService,
				session: new \OCA\OpenRegister\Controller\Support\ControllerSession(
					userSession: $userSession,
					groupManager: $groupManager,
					logger: $logger,
				),
				ownMail: new \OCA\OpenRegister\Controller\Support\OwnMailReverseLookup(
					linkedEntityService: $linkedEntityService,
					emailLinks: $emailLinks ?? new RefusingEmailLinks(),
					readAccess: $readAccess ?? new UnreadableObjects(),
					logger: $logger,
				),
				byMessageId: self::byMessageId(links: $messageIdLinks, objects: $objects, logger: $logger),
			),
		];
	}//end args()

	/**
	 * The Message-ID lookup; without its collaborators, one whose collaborators are never
	 * reached: it only answers for an id carrying an `@`, which those tests do not send.
	 *
	 * @param \OCA\OpenRegister\Db\EmailLink\EmailLinkMessageIdsInterface|null           $links   The email links.
	 * @param \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface|null $objects The object reads.
	 * @param \Psr\Log\LoggerInterface                                       $logger  Logger.
	 *
	 * @return \OCA\OpenRegister\Controller\Support\MailMessageIdReverseLookup
	 */
	private static function byMessageId(
		?\OCA\OpenRegister\Db\EmailLink\EmailLinkMessageIdsInterface $links,
		?\OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface $objects,
		\Psr\Log\LoggerInterface $logger,
	): \OCA\OpenRegister\Controller\Support\MailMessageIdReverseLookup {
		if ($links === null || $objects === null) {
			return (new \ReflectionClass(\OCA\OpenRegister\Controller\Support\MailMessageIdReverseLookup::class))->newInstanceWithoutConstructor();
		}

		return new \OCA\OpenRegister\Controller\Support\MailMessageIdReverseLookup(links: $links, objects: $objects, logger: $logger);
	}//end byMessageId()

	/**
	 * Build LinkedEntityController; takes the same arguments as args().
	 *
	 * @param mixed ...$args Arguments for args(), positional or named.
	 *
	 * @return LinkedEntityController
	 */
	public static function create(mixed ...$args): LinkedEntityController {
		return new LinkedEntityController(...self::args(...$args));
	}//end create()
}//end class
