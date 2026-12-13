<?php

/**
 * ContextChatRegistrar: container registrations of the ContextChat component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ContextChat
 * @package  OCA\OpenRegister\ContextChat
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\ContextChat;

use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * Binds the interfaces other components type against to the ContextChat classes,
 * and registers the component's event listeners.
 *
 * An alias only names the class; nothing here loads ContentProvider, whose
 * parent interface is missing before Nextcloud 32.
 */
final class ContextChatRegistrar {

	/**
	 * The interfaces callers outside the component type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		ContentProviderInterface::class => ContentProvider::class,
	];

	/**
	 * Register the ContextChat component's bindings and its event listener.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function register(IRegistrationContext $context): void {
		foreach (self::BINDINGS as $contract => $service) {
			DirectServiceAliases::alias(context: $context, alias: $contract, target: $service);
		}

		self::registerListeners(context: $context);
	}//end register()

	/**
	 * Register the ContextChat component's event listeners.
	 *
	 * The content provider registers softly gated by
	 * IContentManager::isContextChatAvailable() inside the listener body, so an
	 * instance without the `context_chat` app installed is entirely unaffected.
	 * `::class` does not load the event, whose class is missing before Nextcloud 32.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function registerListeners(IRegistrationContext $context): void {
		$context->registerEventListener(\OCP\ContextChat\Events\ContentProviderRegisterEvent::class, ContentProviderRegistrationListener::class);
	}//end registerListeners()
}//end class
