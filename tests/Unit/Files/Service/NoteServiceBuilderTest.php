<?php

/**
 * NoteServiceBuilder builds the note service from what the container holds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteServiceBuilder;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * @covers \OCA\OpenRegister\Files\Service\NoteServiceBuilder
 * @uses \OCA\OpenRegister\Files\Service\NoteService
 * @uses \OCA\OpenRegister\Files\Service\NoteAccounts
 * @uses \OCA\OpenRegister\Files\Service\NoteLockService
 * @uses \OCA\OpenRegister\Files\Service\NoteTimeline
 */
final class NoteServiceBuilderTest extends TestCase
{
    /**
     * The builder asks the container for each collaborator once and returns the note service.
     *
     * @return void
     */
    public function testItBuildsTheNoteServiceFromTheContainer(): void
    {
        $wanted = [];
        foreach ([
            'OCP\\Comments\\ICommentsManager',
            'OCP\\IUserSession',
            'OCP\\IUserManager',
            ObjectTimelineInterface::class,
            NoteVersionService::class,
            'OCP\\EventDispatcher\\IEventDispatcher',
            EntryClosureCheckInterface::class,
            AudienceGroupCheckInterface::class,
        ] as $id) {
            $wanted[$id] = $this->createMock(originalClassName: $id);
        }

        $asked     = [];
        $container = $this->createMock(originalClassName: ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            static function (string $id) use ($wanted, &$asked): object {
                $asked[] = $id;
                return $wanted[$id];
            }
        );

        $service = (new NoteServiceBuilder())->build(container: $container);

        $this->assertInstanceOf(expected: NoteService::class, actual: $service);
        $this->assertEqualsCanonicalizing(expected: array_keys($wanted), actual: $asked);
    }//end testItBuildsTheNoteServiceFromTheContainer()
}//end class
