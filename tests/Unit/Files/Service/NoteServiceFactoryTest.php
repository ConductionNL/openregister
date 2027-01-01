<?php

/**
 * NoteServiceFactory: NoteService is built from the container's services.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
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

use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteServiceFactory;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\ICommentsManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Files\Service\NoteServiceFactory::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteService::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteTimeline::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteLockService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteCommentView::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteMetadata::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NotePoster::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteReplies::class)]
class NoteServiceFactoryTest extends TestCase {

	/**
	 * Every collaborator comes from the container, under the id NoteService has always used.
	 *
	 * @return void
	 */
	public function testNoteServiceIsBuiltFromTheContainersServices(): void {
		$services = [
			'OCP\Comments\ICommentsManager'          => $this->createMock(ICommentsManager::class),
			'OCP\IUserSession'                       => $this->createMock(IUserSession::class),
			'OCP\IUserManager'                       => $this->createMock(IUserManager::class),
			NoteVersionService::class                => $this->createMock(NoteVersionService::class),
			ObjectTimelineInterface::class           => $this->createMock(ObjectTimelineInterface::class),
			'OCP\EventDispatcher\IEventDispatcher'   => $this->createMock(IEventDispatcher::class),
			EntryClosureCheckInterface::class        => $this->createMock(EntryClosureCheckInterface::class),
			AudienceGroupCheckInterface::class       => $this->createMock(AudienceGroupCheckInterface::class),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		$service = (new NoteServiceFactory())->build(container: $container);

		$this->assertInstanceOf(NoteService::class, $service);
		$this->assertSame($services['OCP\Comments\ICommentsManager'], $this->property(service: $service, name: 'commentsManager'));
		$this->assertSame($services[NoteVersionService::class], $this->property(service: $service, name: 'versions'));

		$accounts = $this->property(service: $service, name: 'accounts');
		$this->assertInstanceOf(NoteAccounts::class, $accounts);
		$this->assertSame($services['OCP\IUserSession'], $accounts->userSession);
		$this->assertSame($services['OCP\IUserManager'], $accounts->userManager);

		$timeline = $this->property(service: $service, name: 'timeline');
		$this->assertInstanceOf(NoteTimeline::class, $timeline);
		$this->assertSame($services[ObjectTimelineInterface::class], $timeline->visibility);
		$this->assertSame($services['OCP\EventDispatcher\IEventDispatcher'], $timeline->events);
		$this->assertSame($services[EntryClosureCheckInterface::class], $timeline->closures);
		$this->assertSame($services[AudienceGroupCheckInterface::class], $timeline->audience);
	}//end testNoteServiceIsBuiltFromTheContainersServices()

	/**
	 * Read one private property of the built service.
	 *
	 * @param NoteService $service The service.
	 * @param string      $name    The property.
	 *
	 * @return mixed The value.
	 */
	private function property(NoteService $service, string $name): mixed {
		return (new ReflectionProperty($service, $name))->getValue($service);
	}//end property()
}//end class
