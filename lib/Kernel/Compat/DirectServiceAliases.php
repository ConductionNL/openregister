<?php

/**
 * OpenRegister DirectServiceAliases
 *
 * Registers OpenRegister's container aliases on its own app container while register() runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Compat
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

namespace OCA\OpenRegister\Kernel\Compat;

use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IContainer;
use Psr\Container\ContainerInterface;

/**
 * Service aliases straight onto OpenRegister's app container.
 *
 * `IRegistrationContext::registerServiceAlias()` queues each alias; after every
 * app's register() Nextcloud drains that queue with `array_shift()` in a loop,
 * which costs time quadratic in the queue length, and OpenRegister queues about
 * 1500 aliases on every request. The queue ends in exactly the call made here,
 * `registerAlias()` on the same app container, so registering directly gives the
 * same container. Order is kept: OpenRegister registers no alias name twice and
 * no alias name that is also a queued service (checked on a live instance when
 * this was introduced); later queued registrations still win, as before.
 *
 * Each alias is registered as a shared service that answers its target, not
 * through `registerAlias()`, which wraps the same closure in a Pimple factory.
 * Every target is an OpenRegister service, and the app container holds every
 * OpenRegister service shared (registered shared, or autowired and then kept),
 * so the alias answers the very same instance either way; the factory only
 * added work on each of the ~1500 registrations every Nextcloud request makes,
 * and on every later lookup through the alias.
 *
 * The bound container is process-wide boot state, so it stays one static slot;
 * callers reach it through an instance (`new DirectServiceAliases()`), which
 * holds nothing of its own.
 *
 * Outside {@see \OCA\OpenRegister\AppInfo\Application::register()} (unit tests,
 * a registrar called on its own) no container is bound and the alias goes to the
 * context as before.
 *
 * @spec exclude Boot plumbing: where Nextcloud stores a container alias, no capability of its own
 */
final class DirectServiceAliases {

	/**
	 * The container aliases go to while register() runs, null otherwise.
	 *
	 * @var IContainer|null
	 */
	private static ?IContainer $container = null;

	/**
	 * Bind the app container for the duration of register(); null unbinds.
	 *
	 * @param IContainer|null $container OpenRegister's app container, or null.
	 *
	 * @return void
	 */
	public function bind(?IContainer $container): void {
		self::$container = $container;
	}//end bind()

	/**
	 * Register one alias: on the bound container, else on the context.
	 *
	 * @param IRegistrationContext $context The registration context.
	 * @param string               $alias   The alias (an interface or an old class name).
	 * @param string               $target  The service it resolves to.
	 *
	 * @return void
	 */
	public function alias(IRegistrationContext $context, string $alias, string $target): void {
		if (self::$container !== null) {
			self::$container->registerService(
				$alias,
				static fn (ContainerInterface $container): mixed => $container->get($target),
				true
			);
			return;
		}

		$context->registerServiceAlias($alias, $target);
	}//end alias()

	/**
	 * Register every alias of a contract => service map, in map order.
	 *
	 * @param IRegistrationContext  $context  The registration context.
	 * @param array<string, string> $bindings Alias => the service it resolves to.
	 *
	 * @return void
	 */
	public function aliasAll(IRegistrationContext $context, array $bindings): void {
		foreach ($bindings as $alias => $target) {
			$this->alias(context: $context, alias: $alias, target: $target);
		}
	}//end aliasAll()
}//end class
