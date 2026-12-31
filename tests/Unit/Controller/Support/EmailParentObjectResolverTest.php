<?php

/**
 * EmailParentObjectResolver finds an email link's parent object, or denies with a log line.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\EmailParentObjectResolver;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkParentInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Service\Decision\DecisionVisibility;
use OCA\OpenRegister\Service\Decision\RelationDecisionService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The email-bound half of the relation write check.
 */
final class EmailParentObjectResolverTest extends TestCase {

	/**
	 * Finds the parent object.
	 *
	 * @var MagicMapper
	 */
	private MagicMapper $magic;

	/**
	 * Finds the register a link names.
	 *
	 * @var RegisterMapper
	 */
	private RegisterMapper $registers;

	/**
	 * Reads the email link parent.
	 *
	 * @var EmailLinkParentInterface
	 */
	private EmailLinkParentInterface $parents;

	/**
	 * Receives the denial log lines.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->magic     = $this->createMock(MagicMapper::class);
		$this->registers = $this->createMock(RegisterMapper::class);
		$this->parents   = $this->createMock(EmailLinkParentInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}

	private function resolver(): EmailParentObjectResolver {
		$args = EntityRelationsControllerFactory::args(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			entityRelationMapper: $this->createMock(EntityMentionDecisionsInterface::class),
			userSession: $this->createMock(IUserSession::class),
			rootFolder: $this->createMock(IRootFolder::class),
			permissionHandler: $this->createMock(PermissionHandler::class),
			magicMapper: $this->magic,
			schemaMapper: $this->createMock(SchemaMapper::class),
			registerMapper: $this->registers,
			emailLinkParents: $this->parents,
			logger: $this->logger,
			relationDecisions: $this->createMock(RelationDecisionService::class),
			decisionVisibility: $this->createMock(DecisionVisibility::class),
			groupManager: $this->createMock(IGroupManager::class),
		);

		return new EmailParentObjectResolver(services: $args[1]);
	}

	public function testALinkThatDoesNotLoadIsDeniedWithAWarning(): void {
		$this->parents->method('parentOf')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('could not load EmailLink'));
		$this->magic->expects($this->never())->method('find');

		$this->assertNull($this->resolver()->resolve(emailId: 7, userId: 'alice'));
	}

	public function testALinkWithoutAParentObjectIsDenied(): void {
		$this->parents->method('parentOf')->willReturn(['objectUuid' => '', 'registerId' => null]);
		$this->logger->expects($this->once())->method('info')->with($this->stringContains('has no parent object'));
		$this->magic->expects($this->never())->method('find');

		$this->assertNull($this->resolver()->resolve(emailId: 7, userId: 'alice'));
	}

	public function testTheParentIsFoundInTheRegisterTheLinkNames(): void {
		$register = new Register();
		$object   = new ObjectEntity();
		$this->parents->method('parentOf')->willReturn(['objectUuid' => 'obj-1', 'registerId' => 4]);
		$this->registers->expects($this->once())->method('find')->with('4')->willReturn($register);
		$this->magic->expects($this->once())->method('find')->with('obj-1', $register)->willReturn($object);

		$this->assertSame($object, $this->resolver()->resolve(emailId: 7, userId: 'alice'));
	}

	public function testAParentThatDoesNotResolveIsDeniedWithAWarning(): void {
		$this->parents->method('parentOf')->willReturn(['objectUuid' => 'obj-1', 'registerId' => null]);
		$this->registers->expects($this->never())->method('find');
		$this->magic->method('find')->willThrowException(new RuntimeException('no such object'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('could not resolve parent object'));

		$this->assertNull($this->resolver()->resolve(emailId: 7, userId: 'alice'));
	}
}
