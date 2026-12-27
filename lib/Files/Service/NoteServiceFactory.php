<?php

/**
 * NoteServiceFactory: builds NoteService from the container.
 *
 * NoteService takes two small collaborators that are built in place rather
 * than resolved (its accounts and its timeline), so the container needs a
 * factory. Split from FilesRegistrar so the registrar stays under phpmd's
 * coupling limit; what is built is unchanged.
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
 * Container factory of NoteService.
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
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class NoteServiceFactory
{
    /**
     * Build NoteService with its accounts and timeline.
     *
     * @param ContainerInterface $container The app container.
     *
     * @return NoteServiceInterface The note service.
     *
     * @spec exclude Container wiring; no behaviour of its own.
     */
    public function build(ContainerInterface $container): NoteServiceInterface
    {
        return new NoteService(
            commentsManager: $container->get('OCP\Comments\ICommentsManager'),
            accounts: $this->accounts(container: $container),
            versions: $container->get(NoteVersionService::class),
            timeline: $this->timeline(container: $container)
        );
    }//end build()

    /**
     * The session and user manager NoteService reads authors from.
     *
     * @param ContainerInterface $container The app container.
     *
     * @return NoteAccounts The accounts.
     */
    private function accounts(ContainerInterface $container): NoteAccounts
    {
        return new NoteAccounts(
            userSession: $container->get('OCP\IUserSession'),
            userManager: $container->get('OCP\IUserManager')
        );
    }//end accounts()

    /**
     * The timeline filter, events and audience checks NoteService writes notes through.
     *
     * @param ContainerInterface $container The app container.
     *
     * @return NoteTimeline The timeline.
     */
    private function timeline(ContainerInterface $container): NoteTimeline
    {
        return new NoteTimeline(
            visibility: $container->get(ObjectTimelineInterface::class),
            events: $container->get('OCP\EventDispatcher\IEventDispatcher'),
            closures: $container->get(EntryClosureCheckInterface::class),
            audience: $container->get(AudienceGroupCheckInterface::class)
        );
    }//end timeline()
}//end class
