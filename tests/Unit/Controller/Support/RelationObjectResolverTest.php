<?php

/**
 * RelationObjectResolver finds the object a relation names, or denies with a warning.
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

use OCA\OpenRegister\Controller\Support\RelationObjectResolver;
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
 * The object-bound lookup of the relation write check.
 */
final class RelationObjectResolverTest extends TestCase {

	/**
	 * Finds the parent object.
	 *
	 * @var MagicMapper
	 */
	private MagicMapper $magic;

	/**
	 * Finds the register a relation names.
	 *
	 * @var RegisterMapper
	 */
	private RegisterMapper $registers;

	/**
	 * Finds the schema a relation names.
	 *
	 * @var SchemaMapper
	 */
	private SchemaMapper $schemas;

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
		$this->schemas   = $this->createMock(SchemaMapper::class);
		$this->parents   = $this->createMock(EmailLinkParentInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}

	private function resolver(): RelationObjectResolver {
		$args = EntityRelationsControllerFactory::args(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			entityRelationMapper: $this->createMock(EntityMentionDecisionsInterface::class),
			userSession: $this->createMock(IUserSession::class),
			rootFolder: $this->createMock(IRootFolder::class),
			permissionHandler: $this->createMock(PermissionHandler::class),
			magicMapper: $this->magic,
			schemaMapper: $this->schemas,
			registerMapper: $this->registers,
			emailLinkParents: $this->parents,
			logger: $this->logger,
			relationDecisions: $this->createMock(RelationDecisionService::class),
			decisionVisibility: $this->createMock(DecisionVisibility::class),
			groupManager: $this->createMock(IGroupManager::class),
		);

		return new RelationObjectResolver(services: $args[1]);
	}

	private static function relation(?string $registerId, ?string $schemaId): EntityRelation {
		$relation = new EntityRelation();
		$relation->setObjectId(9);
		$relation->setRegisterId($registerId);
		$relation->setSchemaId($schemaId);

		return $relation;
	}

	public function testTheObjectIsFoundInTheNamedRegisterAndSchema(): void {
		$register = new Register();
		$schema   = new Schema();
		$object   = new ObjectEntity();
		$this->registers->expects($this->once())->method('find')->with('2')->willReturn($register);
		$this->schemas->expects($this->once())->method('find')->with('3')->willReturn($schema);
		$this->magic->expects($this->once())->method('find')->with(9, $register, $schema)->willReturn($object);

		$this->assertSame($object, $this->resolver()->resolve(relation: self::relation(registerId: '2', schemaId: '3')));
	}

	public function testWithoutRegisterOrSchemaNoneIsLookedUp(): void {
		$object = new ObjectEntity();
		$this->registers->expects($this->never())->method('find');
		$this->schemas->expects($this->never())->method('find');
		$this->magic->expects($this->once())->method('find')->with(9, null, null)->willReturn($object);

		$this->assertSame($object, $this->resolver()->resolve(relation: self::relation(registerId: null, schemaId: null)));
	}

	public function testAnObjectThatDoesNotResolveIsDeniedWithAWarning(): void {
		$this->magic->method('find')->willThrowException(new RuntimeException('no such object'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('could not resolve object'));

		$this->assertNull($this->resolver()->resolve(relation: self::relation(registerId: null, schemaId: null)));
	}
}
