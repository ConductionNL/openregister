<?php

/**
 * ObjectUpdateVerdict asks update rights in the object's schema, or denies with a warning.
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

use OCA\OpenRegister\Controller\Support\AuthDenialWarning;
use OCA\OpenRegister\Controller\Support\ObjectUpdateVerdict;
use OCA\OpenRegister\Controller\Support\UpdateRightsCheck;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\Schema;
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
 * The object-update verdict behind the relation write check.
 */
final class ObjectUpdateVerdictTest extends TestCase {

	/**
	 * Loads the schema.
	 *
	 * @var SchemaMapper
	 */
	private SchemaMapper $schemas;

	/**
	 * Gives the RBAC verdict.
	 *
	 * @var PermissionHandler
	 */
	private PermissionHandler $permissions;

	/**
	 * Receives the denial log lines.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->schemas     = $this->createMock(SchemaMapper::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
	}

	private function verdict(): ObjectUpdateVerdict {
		$args = EntityRelationsControllerFactory::args(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			entityRelationMapper: $this->createMock(EntityMentionDecisionsInterface::class),
			userSession: $this->createMock(IUserSession::class),
			rootFolder: $this->createMock(IRootFolder::class),
			permissionHandler: $this->permissions,
			magicMapper: $this->createMock(MagicMapper::class),
			schemaMapper: $this->schemas,
			registerMapper: $this->createMock(RegisterMapper::class),
			emailLinkParents: $this->createMock(EmailLinkParentInterface::class),
			logger: $this->logger,
			relationDecisions: $this->createMock(RelationDecisionService::class),
			decisionVisibility: $this->createMock(DecisionVisibility::class),
			groupManager: $this->createMock(IGroupManager::class),
		);

		return new ObjectUpdateVerdict(services: $args[1]);
	}

	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema('11');
		$object->setOwner('bob');

		return $object;
	}

	public function testTheObjectsOwnSchemaDecides(): void {
		$this->schemas->expects($this->once())->method('find')->with('11')->willReturn(new Schema());
		$this->permissions->expects($this->once())->method('hasPermission')->willReturn(true);

		$this->assertTrue($this->verdict()->allows(object: self::object(), check: new UpdateRightsCheck(userId: 'alice', subjectId: 9)));
	}

	public function testTheSchemaTheRelationNamesDecides(): void {
		$this->schemas->expects($this->once())->method('find')->with('6')->willReturn(new Schema());
		$this->permissions->method('hasPermission')->willReturn(false);

		$check = (new UpdateRightsCheck(userId: 'alice', subjectId: 9))->inSchema(schemaId: '6');
		$this->assertFalse($this->verdict()->allows(object: self::object(), check: $check));
	}

	public function testASchemaThatDoesNotLoadIsDeniedWithTheObjectWarning(): void {
		$this->schemas->method('find')->willThrowException(new RuntimeException('gone'));
		$this->permissions->expects($this->never())->method('hasPermission');
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('Object-bound auth check could not load schema'));

		$this->assertFalse($this->verdict()->allows(object: self::object(), check: new UpdateRightsCheck(userId: 'alice', subjectId: 9)));
	}

	public function testACheckWithItsOwnDenialLogsThatOne(): void {
		$this->schemas->method('find')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->once())->method('warning')->with('email denial', $this->arrayHasKey('email_id'));

		$check = (new UpdateRightsCheck(userId: 'alice', subjectId: null))->withDenial(
			denial: new AuthDenialWarning(message: 'email denial', context: ['email_id' => 3])
		);
		$this->assertFalse($this->verdict()->allows(object: self::object(), check: $check));
	}
}
