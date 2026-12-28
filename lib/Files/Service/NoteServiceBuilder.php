<?php

/**
 * NoteServiceBuilder: builds the note service from the container.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service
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

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use Psr\Container\ContainerInterface;

/**
 * Builds the note service with its accounts and timeline collaborators, which
 * the container cannot autowire. FilesWiring registers `build` as the factory.
 */
final class NoteServiceBuilder
{
    /**
     * Build the NoteService service.
     *
     * @param ContainerInterface $container The container.
     *
     * @return NoteServiceInterface
     *
     * @spec exclude Container wiring; no behaviour of its own.
     */
    public function build(ContainerInterface $container): NoteServiceInterface
    {
        return new NoteService(
            commentsManager: $container->get('OCP\Comments\ICommentsManager'),
            accounts: new NoteAccounts(
                userSession: $container->get('OCP\IUserSession'),
                userManager: $container->get('OCP\IUserManager')
            ),
            versions: $container->get(NoteVersionService::class),
            timeline: new NoteTimeline(
                visibility: $container->get(ObjectTimelineInterface::class),
                events: $container->get('OCP\EventDispatcher\IEventDispatcher'),
                closures: $container->get(EntryClosureCheckInterface::class),
                audience: $container->get(AudienceGroupCheckInterface::class)
            )
        );
    }//end build()
}//end class
