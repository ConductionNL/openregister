<?php

/**
 * FilesRegistrar: container registrations of the Files component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files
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

namespace OCA\OpenRegister\Files;

use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Files\Listener\ObjectFileVersionAuthorListener;
use OCP\Files\Events\Node\NodeWrittenEvent;

/**
 * Binds the Files component's interfaces and builds its services.
 */
final class FilesRegistrar
{
    /**
     * The interfaces callers type against, bound to their class.
     *
     * @var array<class-string, class-string>
     */
    public const BINDINGS = FilesBindings::BINDINGS;

    /**
     * Register the Files component's services.
     *
     * @param IRegistrationContext $context The registration context.
     *
     * @return void
     *
     * @spec exclude Container wiring; no behaviour of its own.
     */
    public static function register(IRegistrationContext $context): void
    {
        $context->registerService(NoteService::class, self::buildNoteService(...));

        foreach (FilesBindings::BINDINGS as $contract => $service) {
            $context->registerServiceAlias($contract, $service);
        }

        // Priority 0, like files_versions' FileEventsListener that stores the version: apps register in
        // alphabetical order, so this runs after it and before files_versions' author listener (-1),
        // which throws for a writer without a mount and stops every listener after it.
        $context->registerEventListener(NodeWrittenEvent::class, ObjectFileVersionAuthorListener::class);
    }//end register()

    /**
     * Build the NoteService service.
     *
     * @param ContainerInterface $container The container.
     *
     * @return NoteServiceInterface
     */
    private static function buildNoteService(ContainerInterface $container): NoteServiceInterface
    {
        return new NoteService(
            commentsManager: $container->get('OCP\Comments\ICommentsManager'),
            accounts: new NoteAccounts(
                userSession: $container->get('OCP\IUserSession'),
                userManager: $container->get('OCP\IUserManager')
            ),
            visibility: $container->get(TimelineVisibilityServiceInterface::class),
            versions: $container->get(NoteVersionService::class),
            // No lock: NoteService builds its lock rules from the comments
            // manager and accounts above (openregister#5146).
            events: $container->get('OCP\EventDispatcher\IEventDispatcher'),
            closures: $container->get(EntryClosureCheckInterface::class),
            audience: $container->get(AudienceGroupCheckInterface::class)
        );
    }//end buildNoteService()
}//end class
