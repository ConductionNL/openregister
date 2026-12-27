<?php

/**
 * Contributes OpenRegister's own account lookup to the mapping language.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Service\MappingUserResolver;
use OCA\OpenRegister\Service\RegisterMappingFunctionsEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Twig\TwigFunction;

/**
 * Registers `resolveUser(value, fallback)` and `userEmail(id)` through the mapping function seam.
 *
 * Through the seam rather than in the built-in extension, so the mapping engine
 * keeps no dependency on the account directory and the function is allowlisted
 * by the same call that registers it.
 *
 * @template-implements IEventListener<RegisterMappingFunctionsEvent>
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
 */
class MappingUserFunctionsListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param MappingUserResolver $resolver Resolves an id, email address or display name to an account, and an account to its email address.
	 */
	public function __construct(
		private readonly MappingUserResolver $resolver,
	) {
	}//end __construct()

	/**
	 * Register the functions on the event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
	 * @spec openspec/changes/mapping-user-email/specs/flow-expression-extensions/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof RegisterMappingFunctionsEvent === false) {
			return;
		}

		$event->registerFunction(new TwigFunction(name: 'resolveUser', callable: [$this->resolver, 'resolve']));
		$event->registerFunction(new TwigFunction(name: 'userEmail', callable: [$this->resolver, 'email']));
	}//end handle()
}//end class
