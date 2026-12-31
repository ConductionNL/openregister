<?php

/**
 * Unit test for NewConversationRequest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Exception;
use OCA\OpenRegister\Controller\Support\NewConversationRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\TitleClaim;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCA\OpenRegister\Mcp\Service\ChatService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The fields of a new conversation, read from a create request.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\NewConversationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\TitleClaim::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Db\Agent::class)]
class NewConversationRequestTest extends TestCase {

	/**
	 * The agentMapper under test or its collaborator.
	 *
	 * @var AgentMapper&MockObject
	 */
	private AgentMapper&MockObject $agentMapper;
	/**
	 * The chatService under test or its collaborator.
	 *
	 * @var ChatService&MockObject
	 */
	private ChatService&MockObject $chatService;
	/**
	 * The logger under test or its collaborator.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;
	/**
	 * The request under test or its collaborator.
	 *
	 * @var NewConversationRequest
	 */
	private NewConversationRequest $request;

	protected function setUp(): void {
		$this->agentMapper = $this->createMock(AgentMapper::class);
		$this->chatService = $this->createMock(ChatService::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
		$this->request     = new NewConversationRequest($this->agentMapper, $this->chatService, $this->logger);
	}

	public function testTheUserOrganisationTitleAndMetadataAreCarriedOver(): void {
		$this->chatService->expects($this->never())->method('ensureUniqueTitle');
		$new = $this->request->conversation(['title' => 'Mine', 'metadata' => ['k' => 'v']], 'alice', 'org-a');
		$this->assertSame('alice', $new->userId);
		$this->assertSame('org-a', $new->organisation);
		$this->assertSame('Mine', $new->title);
		$this->assertSame(['k' => 'v'], $new->metadata);
		$this->assertNull($new->agentId);
	}

	public function testMetadataDefaultsToAnEmptyList(): void {
		$this->assertSame([], $this->request->conversation([], 'alice', null)->metadata);
	}

	public function testAnAgentIdIsCastToIntAndWinsOverAUuid(): void {
		$this->agentMapper->expects($this->never())->method('findByUuid');
		$new = $this->request->conversation(['agentId' => '7', 'agentUuid' => 'ignored', 'title' => 'T'], 'alice', null);
		$this->assertSame(7, $new->agentId);
	}

	public function testAnAgentUuidIsResolvedAndGetsAUniqueDefaultTitle(): void {
		$agent = new Agent();
		$agent->setId(9);
		$this->agentMapper->method('findByUuid')->with('agent-uuid')->willReturn($agent);
		$this->chatService->expects($this->once())->method('ensureUniqueTitle')
			->with(new TitleClaim(baseTitle: 'New Conversation', userId: 'bob', agentId: 9))
			->willReturn('New Conversation (2)');
		$new = $this->request->conversation(['agentUuid' => 'agent-uuid'], 'bob', null);
		$this->assertSame(9, $new->agentId);
		$this->assertSame('New Conversation (2)', $new->title);
	}

	public function testAStringAgentIdWithoutATitleGetsAUniqueDefaultTitle(): void {
		$this->chatService->expects($this->once())->method('ensureUniqueTitle')
			->with(new TitleClaim(baseTitle: 'New Conversation', userId: 'alice', agentId: 7))
			->willReturn('New Conversation');
		$new = $this->request->conversation(['agentId' => '7'], 'alice', null);
		$this->assertSame(7, $new->agentId);
		$this->assertSame('New Conversation', $new->title);
	}

	public function testARequestedTitleIsKeptWithAnAgent(): void {
		$this->chatService->expects($this->never())->method('ensureUniqueTitle');
		$new = $this->request->conversation(['agentId' => 3, 'title' => 42], 'alice', null);
		$this->assertSame('42', $new->title);
	}

	public function testAnUnknownAgentUuidIsLoggedAndLeavesNoAgentOrTitle(): void {
		$this->agentMapper->method('findByUuid')->willThrowException(new Exception('missing'));
		$this->logger->expects($this->once())->method('warning')
			->with('[ConversationController] Agent UUID not found', $this->callback(fn (array $c): bool => $c['agentUuid'] === 'nope'));
		$this->chatService->expects($this->never())->method('ensureUniqueTitle');
		$new = $this->request->conversation(['agentUuid' => 'nope'], 'alice', null);
		$this->assertNull($new->agentId);
		$this->assertNull($new->title);
	}
}
