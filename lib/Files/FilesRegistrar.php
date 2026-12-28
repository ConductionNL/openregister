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

use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteServiceFactory;
use OCA\OpenRegister\Db\FilesMapperRegistrar;
use OCA\OpenRegister\Service\FilesServiceBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCA\OpenRegister\Files\Listener\ObjectFileVersionAuthorListener;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * Binds the Files component's interfaces and builds its services.
 */
final class FilesRegistrar
{
    /**
     * The file of interface => the class bound to it.
     */
    public const MAP_FILE = __DIR__ . '/files-registrar-bindings.json';

    /**
     * The decoded pairs, read once per process.
     *
     * @var array<class-string, class-string>|null
     */
    private static ?array $pairs = null;

    /**
     * Interface => the class behind it. Office conversion goes through Nextcloud's
     * conversion API, so whichever office server registered a provider does the work.
     *
     * Read here rather than through BindingMap, which counts to Configuration:
     * Files comes before Configuration in the area order and may not use it.
     *
     * @return array<class-string, class-string>
     *
     * @spec exclude Container wiring; no behaviour of its own.
     */
    public static function bindings(): array
    {
        return self::$pairs ??= json_decode((string) file_get_contents(self::MAP_FILE), true, 2, JSON_THROW_ON_ERROR);
    }//end bindings()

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
        $context->registerService(NoteService::class, (new NoteServiceFactory())->build(...));

        (new DirectServiceAliases())->aliasAll(context: $context, bindings: self::bindings());

        // FileService's contracts have their own map next to the service.
        (new FilesServiceBindings())->register(context: $context);

        // The Files mappers (the entity relation mapper and its contract), so Application names only this registrar.
        (new FilesMapperRegistrar())->register(context: $context);

        // Priority 0, like files_versions' FileEventsListener that stores the version: apps register in
        // alphabetical order, so this runs after it and before files_versions' author listener (-1),
        // which throws for a writer without a mount and stops every listener after it.
        $context->registerEventListener(NodeWrittenEvent::class, ObjectFileVersionAuthorListener::class);
    }//end register()
}//end class
