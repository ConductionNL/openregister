<?php

/**
 * OpenRegister context chat submission targets
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Mcp\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Listener;

use OCP\IUserManager;
use Psr\Container\ContainerInterface;

/**
 * Where a context chat submission goes and who it reaches: the container that
 * resolves the content manager lazily, and the users a broadcast falls back to.
 *
 * Split out of ContextChatSubmissionServices (unit interfacing: its constructor took five parameters).
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */
final class ContextChatTargets {
	/**
	 * Bundle the services.
	 *
	 * @param ContainerInterface $container   Container, for the lazy IContentManager resolve.
	 * @param IUserManager       $userManager User manager, for the broadcast-audience fallback.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function __construct(
		public readonly ContainerInterface $container,
		public readonly IUserManager $userManager,
	) {
	}//end __construct()
}//end class
