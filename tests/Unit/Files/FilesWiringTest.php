<?php

/**
 * FilesRegistrar is the Files component's entry point and hands its work to FilesWiring.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files;

use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Files\FilesWiring;
use OCA\OpenRegister\Files\Listener\ObjectFileVersionAuthorListener;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\Files\Events\Node\NodeWrittenEvent;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Files\FilesWiring
 * @covers \OCA\OpenRegister\Files\FilesRegistrar
 * @uses \OCA\OpenRegister\Service\FilesServiceBindings
 * @uses \OCA\OpenRegister\Db\FilesMapperRegistrar
 * @uses \OCA\OpenRegister\Files\Service\NoteServiceBuilder
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
final class FilesWiringTest extends TestCase
{
    /**
     * The entry point keeps the map its callers read, and it is the wiring's own.
     *
     * @return void
     */
    public function testTheRegistrarKeepsTheWiringsMap(): void
    {
        $this->assertSame(expected: FilesWiring::BINDINGS, actual: FilesRegistrar::BINDINGS);
        $this->assertSame(expected: NoteService::class, actual: FilesWiring::BINDINGS[NoteServiceInterface::class]);
    }//end testTheRegistrarKeepsTheWiringsMap()

    /**
     * Registering through the entry point records exactly what the wiring registers.
     *
     * @return void
     */
    public function testTheRegistrarRegistersWhatTheWiringRegisters(): void
    {
        $throughEntry = new RecordingRegistrationContext();
        FilesRegistrar::register(context: $throughEntry);

        $direct = new RecordingRegistrationContext();
        FilesWiring::register(context: $direct);

        $this->assertSame(expected: $direct->aliases, actual: $throughEntry->aliases);
        $this->assertSame(expected: $direct->services, actual: $throughEntry->services);
        $this->assertSame(expected: $direct->listeners, actual: $throughEntry->listeners);
        $this->assertNotEmpty(actual: $direct->aliases);
    }//end testTheRegistrarRegistersWhatTheWiringRegisters()

    /**
     * The wiring builds the note service and adds the version author listener.
     *
     * @return void
     */
    public function testTheWiringBuildsTheNoteServiceAndAddsTheVersionListener(): void
    {
        $context = new RecordingRegistrationContext();
        FilesWiring::register(context: $context);

        $this->assertContains(needle: NoteService::class, haystack: $context->services);
        $this->assertIsCallable(actual: $context->factories[NoteService::class]);
        $this->assertContains(
            needle: ['event' => NodeWrittenEvent::class, 'listener' => ObjectFileVersionAuthorListener::class],
            haystack: $context->listeners
        );
    }//end testTheWiringBuildsTheNoteServiceAndAddsTheVersionListener()
}//end class
