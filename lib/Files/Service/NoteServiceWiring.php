<?php

/**
 * Builds NoteService from the DI container, for FilesRegistrar.
 *
 * Kept out of the registrar so the registrar does not couple to every note
 * collaborator; the graph itself is built by NoteServiceBuilder.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use Psr\Container\ContainerInterface;

/**
 * Resolves NoteService's collaborators from the container.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteServiceWiring {

	/**
	 * Build a NoteService from the container.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return NoteService The service.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function build(ContainerInterface $container): NoteService {
		return (new NoteServiceBuilder())->build(
			store: new NoteStore(
				commentsManager: $container->get('OCP\Comments\ICommentsManager'),
				versions: $container->get(NoteVersionService::class)
			),
			context: new NoteContext(
				accounts: new NoteAccounts(
					userSession: $container->get('OCP\IUserSession'),
					userManager: $container->get('OCP\IUserManager')
				),
				timeline: $this->timeline(container: $container)
			)
		);
	}//end build()

	/**
	 * The note timeline flags and hooks from the container.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return NoteTimeline The timeline.
	 */
	private function timeline(ContainerInterface $container): NoteTimeline {
		return new NoteTimeline(
			visibility: $container->get(ObjectTimelineInterface::class),
			events: $container->get('OCP\EventDispatcher\IEventDispatcher'),
			closures: $container->get(EntryClosureCheckInterface::class),
			audience: $container->get(AudienceGroupCheckInterface::class)
		);
	}//end timeline()
}//end class
