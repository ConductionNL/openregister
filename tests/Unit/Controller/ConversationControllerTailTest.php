<?php

/**
 * Tail tests for ConversationController: a typed refusal is answered with its own status.
 *
 * When reading a conversation, or the caller's organisation for the list, throws
 * a typed exception (here NotAuthorizedException), the shared exception map
 * answers it as 403 naming the refusal, not as the generic 500 failure.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ConversationController;
use OCA\OpenRegister\Db\FeedbackMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use OCA\OpenRegister\Mcp\Service\ChatService;
use OCA\OpenRegister\Notifications\Db\MessageMapper;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ConversationControllerFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(ConversationController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ChatMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConversationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConversationDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConversationFailure::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConversationPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(NotAuthorizedException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\ConversationListing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\NewConversationRequest::class)]
final class ConversationControllerTailTest extends TestCase {

	private function controller(ConversationMapper $conversations, OrganisationService $organisations): ConversationController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn([]);

		return ConversationControllerFactory::create(
			$request,
			$conversations,
			$this->createMock(MessageMapper::class),
			$this->createMock(FeedbackMapper::class),
			$this->createMock(AgentMapper::class),
			$organisations,
			$this->createMock(ChatService::class),
			$this->createMock(LoggerInterface::class),
			'testuser'
		);
	}

	public function testAReadRefusedWithATypedExceptionIsAnswered403(): void {
		$conversations = $this->createMock(ConversationMapper::class);
		$conversations->method('findByUuid')->willThrowException(new NotAuthorizedException('Not your conversation'));

		$response = $this->controller($conversations, $this->createMock(OrganisationService::class))->show('conv-1');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['message' => 'Not your conversation', 'error' => 'not-authorized'], $response->getData());
	}

	public function testAListRefusedWithATypedExceptionIsAnswered403(): void {
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('getActiveOrganisation')->willThrowException(new NotAuthorizedException('No organisation access'));

		$response = $this->controller($this->createMock(ConversationMapper::class), $organisations)->index();

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['message' => 'No organisation access', 'error' => 'not-authorized'], $response->getData());
	}
}
