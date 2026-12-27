<?php

/**
 * NoteServiceBuilder and NoteServiceWiring build a NoteService over the collaborators they are given.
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
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- PHPUnit fixture properties are named by their type.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteContext;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteServiceBuilder;
use OCA\OpenRegister\Files\Service\NoteServiceWiring;
use OCA\OpenRegister\Files\Service\NoteStore;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\ICommentsManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class NoteServiceBuilderTest extends TestCase {
	private ICommentsManager&MockObject $commentsManager;

	protected function setUp(): void {
		$this->commentsManager = $this->createMock(ICommentsManager::class);
	}

	public function testTheBuiltServiceReadsThroughTheGivenCommentsManager(): void {
		$this->commentsManager->expects($this->once())->method('getNumberOfCommentsForObject')
			->with('openregister', 'obj-1')
			->willReturn(3);

		$service = (new NoteServiceBuilder())->build(
			store: new NoteStore(commentsManager: $this->commentsManager, versions: $this->createMock(NoteVersionService::class)),
			context: new NoteContext(
				accounts: new NoteAccounts(userSession: $this->createMock(IUserSession::class), userManager: $this->createMock(IUserManager::class)),
				timeline: new NoteTimeline(visibility: $this->createMock(ObjectTimelineInterface::class))
			)
		);

		$this->assertSame(3, $service->countNotesForObject(objectUuid: 'obj-1'));
	}

	public function testTheBuiltServiceWritesAsTheGivenSessionAndRefusesWithoutOne(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->commentsManager->expects($this->never())->method('create');

		$service = (new NoteServiceBuilder())->build(
			store: new NoteStore(commentsManager: $this->commentsManager, versions: $this->createMock(NoteVersionService::class)),
			context: new NoteContext(
				accounts: new NoteAccounts(userSession: $session, userManager: $this->createMock(IUserManager::class)),
				timeline: new NoteTimeline(visibility: $this->createMock(ObjectTimelineInterface::class))
			)
		);

		$this->expectExceptionMessage('No user logged in');

		$service->createNote(draft: new NoteDraft(objectUuid: 'obj-1', message: 'x'));
	}

	public function testTheWiringResolvesEveryCollaboratorFromTheContainer(): void {
		$services = [
			'OCP\Comments\ICommentsManager' => $this->commentsManager,
			'OCP\IUserSession' => $this->createMock(IUserSession::class),
			'OCP\IUserManager' => $this->createMock(IUserManager::class),
			NoteVersionService::class => $this->createMock(NoteVersionService::class),
			ObjectTimelineInterface::class => $this->createMock(ObjectTimelineInterface::class),
			'OCP\EventDispatcher\IEventDispatcher' => $this->createMock(IEventDispatcher::class),
			EntryClosureCheckInterface::class => $this->createMock(EntryClosureCheckInterface::class),
			AudienceGroupCheckInterface::class => $this->createMock(AudienceGroupCheckInterface::class),
		];
		$asked = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(function (string $id) use ($services, &$asked): object {
			$asked[] = $id;
			$this->assertArrayHasKey($id, $services, 'the wiring asked the container for an unexpected service');

			return $services[$id];
		});
		$this->commentsManager->method('getNumberOfCommentsForObject')->willReturn(5);

		$service = (new NoteServiceWiring())->build(container: $container);

		$this->assertInstanceOf(NoteService::class, $service);
		$this->assertSame(5, $service->countNotesForObject(objectUuid: 'obj-1'));
		sort($asked);
		$expected = array_keys($services);
		sort($expected);
		$this->assertSame($expected, $asked);
	}
}//end class
