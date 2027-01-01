<?php

/**
 * OpenRegister context chat submission work
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;

/**
 * What the context chat submission works with: the forwarded-actor port and the entry sync.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class ContextChatSubmissionWork {
	/**
	 * Bundle the services.
	 *
	 * @param ActorForwardedRunInterface $forwarded Runs the work as the actor captured with the entries.
	 * @param ContextChatEntrySync       $entries   Submits an entry's live object, or removes a gone one's content.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly ActorForwardedRunInterface $forwarded,
		public readonly ContextChatEntrySync $entries,
	) {
	}//end __construct()
}//end class
