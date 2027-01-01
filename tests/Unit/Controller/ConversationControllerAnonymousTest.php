<?php

/**
 * Anonymous construction of the conversation controller.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ConversationController;
use OCA\OpenRegister\Db\FeedbackMapper;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use OCA\OpenRegister\Mcp\Service\ChatService;
use OCA\OpenRegister\Notifications\Db\MessageMapper;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ConversationControllerFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Nextcloud hands an anonymous request a null user id. The controller must
 * still be constructible, so the security middleware can answer 401 before an
 * action runs; a non-nullable constructor made every conversation route answer
 * a 500 for an anonymous caller.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ConversationController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ChatMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConversationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConversationDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConversationPlatform::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\ConversationListing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\NewConversationRequest::class)]
final class ConversationControllerAnonymousTest extends TestCase {

	public function testControllerIsConstructibleForAnAnonymousRequest(): void {
		$controller = ConversationControllerFactory::create(
			$this->createMock(IRequest::class),
			$this->createMock(ConversationMapper::class),
			$this->createMock(MessageMapper::class),
			$this->createMock(FeedbackMapper::class),
			$this->createMock(AgentMapper::class),
			$this->createMock(OrganisationService::class),
			$this->createMock(ChatService::class),
			$this->createMock(LoggerInterface::class),
			null
		);

		$this->assertInstanceOf(ConversationController::class, $controller);
	}//end testControllerIsConstructibleForAnAnonymousRequest()
}//end class
