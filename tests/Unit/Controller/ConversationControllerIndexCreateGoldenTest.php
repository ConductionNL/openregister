<?php

/**
 * Golden test pinning the tenancy and ownership outcomes of
 * ConversationController::index() and ::create().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Kernel\Contracts\Value\NewConversation;
use OCA\OpenRegister\Kernel\Contracts\Value\TitleClaim;
use Exception;
use OCA\OpenRegister\Controller\ConversationController;
use OCA\OpenRegister\Db\FeedbackMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCA\OpenRegister\Mcp\Db\Conversation;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ConversationScope;
use OCA\OpenRegister\Mcp\Service\ChatService;
use OCA\OpenRegister\Notifications\Db\MessageMapper;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ConversationControllerFactory;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * index() lists only the caller's conversations in the active organisation;
 * create() always makes the caller the owner in the active organisation.
 */
class ConversationControllerIndexCreateGoldenTest extends TestCase {

	private IRequest&MockObject $request;

	private ConversationMapper&MockObject $conversationMapper;

	private AgentMapper&MockObject $agentMapper;

	private OrganisationService&MockObject $organisationService;

	private ChatService&MockObject $chatService;

	private ConversationController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->request             = $this->createMock(IRequest::class);
		$this->conversationMapper  = $this->createMock(ConversationMapper::class);
		$this->agentMapper         = $this->createMock(AgentMapper::class);
		$this->organisationService = $this->createMock(OrganisationService::class);
		$this->chatService         = $this->createMock(ChatService::class);
		$this->controller          = ConversationControllerFactory::create(
			$this->request,
			$this->conversationMapper,
			$this->createMock(MessageMapper::class),
			$this->createMock(FeedbackMapper::class),
			$this->agentMapper,
			$this->organisationService,
			$this->chatService,
			$this->createMock(LoggerInterface::class),
			'alice'
		);
	}

	private function activeOrganisation(?string $uuid): void {
		$org = null;
		if ($uuid !== null) {
			$org = new Organisation();
			$org->setUuid($uuid);
		}

		$this->organisationService->method('getActiveOrganisation')->willReturn($org);
	}

	public function testIndexActiveConversationsAreScopedToCallerAndOrganisation(): void {
		$this->activeOrganisation('org-a');
		$this->request->method('getParams')->willReturn(['_limit' => '4', 'offset' => '8', '_offset' => '1']);
		$this->conversationMapper->expects($this->never())->method('findDeletedByUser');
		$this->conversationMapper->expects($this->once())->method('findByUser')
			->with(new ConversationScope(userId: 'alice', organisation: 'org-a'), new ListQuery(limit: 4, offset: 8))->willReturn([]);
		$this->conversationMapper->expects($this->once())->method('countByUser')
			->with(new ConversationScope(userId: 'alice', organisation: 'org-a'))->willReturn(3);

		$response = $this->controller->index();

		$this->assertSame(['results' => [], 'total' => 3, 'limit' => 4, 'offset' => 8], $response->getData());
	}

	public function testIndexArchivedConversationsAreScopedToCallerAndOrganisation(): void {
		$this->activeOrganisation(null);
		$this->request->method('getParams')->willReturn(['_deleted' => 'true', 'limit' => '2']);
		$this->conversationMapper->expects($this->never())->method('findByUser');
		$this->conversationMapper->expects($this->once())->method('findDeletedByUser')
			->with(new ConversationScope(userId: 'alice'), new ListQuery(limit: 2, offset: 0))->willReturn([]);
		$this->conversationMapper->expects($this->once())->method('countDeletedByUser')
			->with(new ConversationScope(userId: 'alice'))->willReturn(1);

		$response = $this->controller->index();

		$this->assertSame(['results' => [], 'total' => 1, 'limit' => 2, 'offset' => 0], $response->getData());
	}

	public function testIndexFailure(): void {
		$this->organisationService->method('getActiveOrganisation')->willThrowException(new Exception('db'));

		$response = $this->controller->index();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed to fetch conversations'], $response->getData());
	}

	private function expectStart(callable $check): void {
		$this->conversationMapper->expects($this->once())->method('start')
			->with($this->callback($check))
			->willReturnCallback(
				static function (NewConversation $new): Conversation {
					$conversation = new Conversation();
					$conversation->setUserId($new->userId);
					$conversation->setAgentId($new->agentId);
					$conversation->setTitle($new->title);
					return $conversation;
				}
			);
	}

	public function testCreateForcesCallerAndOrganisation(): void {
		$this->activeOrganisation('org-a');
		$this->request->method('getParams')->willReturn(
			['agentId' => 5, 'agentUuid' => 'ignored', 'title' => 'T', 'userId' => 'mallory', 'organisation' => 'evil', 'metadata' => ['m' => 1]]
		);
		$this->agentMapper->expects($this->never())->method('findByUuid');
		$this->chatService->expects($this->never())->method('ensureUniqueTitle');
		$this->expectStart(
			fn (NewConversation $c): bool => $c->userId === 'alice' && $c->organisation === 'org-a'
				&& $c->agentId === 5 && $c->title === 'T' && $c->metadata === ['m' => 1]
		);

		$response = $this->controller->create();

		$this->assertSame(201, $response->getStatus());
	}

	public function testCreateResolvesAgentUuidAndTitles(): void {
		$this->activeOrganisation(null);
		$this->request->method('getParams')->willReturn(['agentUuid' => 'agent-uuid']);
		$agent = new Agent();
		$agent->setId(9);
		$this->agentMapper->method('findByUuid')->with('agent-uuid')->willReturn($agent);
		$this->chatService->expects($this->once())->method('ensureUniqueTitle')
			->with(new TitleClaim(baseTitle: 'New Conversation', userId: 'alice', agentId: 9))->willReturn('New Conversation 3');
		$this->expectStart(
			fn (NewConversation $c): bool => $c->agentId === 9 && $c->title === 'New Conversation 3'
				&& $c->organisation === null && $c->metadata === []
		);

		$this->assertSame(201, $this->controller->create()->getStatus());
	}

	public function testCreateWithUnknownAgentUuidHasNoAgentAndNoTitle(): void {
		$this->activeOrganisation('org-a');
		$this->request->method('getParams')->willReturn(['agentUuid' => 'nope']);
		$this->agentMapper->method('findByUuid')->willThrowException(new Exception('missing'));
		$this->chatService->expects($this->never())->method('ensureUniqueTitle');
		$this->expectStart(fn (NewConversation $c): bool => $c->agentId === null && $c->title === null);

		$this->assertSame(201, $this->controller->create()->getStatus());
	}

	public function testCreateFailure(): void {
		$this->activeOrganisation('org-a');
		$this->request->method('getParams')->willReturn([]);
		$this->conversationMapper->method('start')->willThrowException(new Exception('db'));

		$response = $this->controller->create();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed to create conversation'], $response->getData());
	}
}
