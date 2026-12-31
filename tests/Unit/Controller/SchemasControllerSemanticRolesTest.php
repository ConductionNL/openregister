<?php

/**
 * A schema whose semantic roles cannot be honoured is refused before it is written.
 *
 * Two properties claiming one role, or a property claiming a role that does
 * not exist, answer 422 with every violation named, and nothing is stored.
 * A schema whose roles are each declared once is created. An instance
 * without the semantic-role service does not check roles at all.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SchemasController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Service\UploadService;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer;
use OCA\OpenRegister\Service\Schemas\SchemaCacheHandler;
use OCA\OpenRegister\Service\Schemas\SemanticRoleHandler;
use OCA\OpenRegister\Service\SchemaService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\SchemasControllerFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Semantic-role refusals on SchemasController::create().
 */
#[CoversClass(\OCA\OpenRegister\Controller\SchemasController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SemanticRoleHandler::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaSemantics::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemasControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\JsonLd\JsonLdContextService::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ApprovalChainDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterOperandGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\AcceptLanguageHeader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyTitles::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaJson::class)]
class SchemasControllerSemanticRolesTest extends TestCase {

	/**
	 * The request, mocked.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The schema store, mocked.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * Build the mocks; an administrator is signed in.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request      = $this->createMock(IRequest::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
	}//end setUp()

	/**
	 * The controller, with or without the semantic-role service.
	 *
	 * @param SemanticRoleHandler|null $roles The role service, or null for an instance without one.
	 *
	 * @return SchemasController
	 */
	private function controller(?SemanticRoleHandler $roles): SchemasController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['admin']);
		$groupManager->method('isAdmin')->willReturn(true);
		$services = [
			IUserSession::class  => $userSession,
			IGroupManager::class => $groupManager,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): mixed => ($services[$id] ?? null));

		return SchemasControllerFactory::create(
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->schemaMapper,
			$this->createMock(RegisterMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(UploadService::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(OrganisationService::class),
			$this->createMock(SchemaCacheHandler::class),
			$this->createMock(FacetResultCacheClearer::class),
			$this->createMock(SchemaService::class),
			$this->createMock(LoggerInterface::class),
			$container,
			$this->createMock(SchemaVersioningService::class),
			new JsonLdContextService($this->createMock(IURLGenerator::class)),
			null,
			null,
			$roles
		);
	}//end controller()

	/**
	 * A schema body with these properties.
	 *
	 * @param array<string, array<string, mixed>> $properties The properties.
	 *
	 * @return void
	 */
	private function posting(array $properties): void {
		$this->request->method('getParams')->willReturn(['title' => 'Zaak', 'slug' => 'zaak', 'properties' => $properties]);
	}//end posting()

	/**
	 * Two properties claiming one role are refused with both names, and nothing is stored.
	 *
	 * @return void
	 */
	public function testTwoPropertiesClaimingOneRoleAreRefused(): void {
		$this->posting(
			[
				'naam'         => ['type' => 'string', 'x-openregister-role' => 'title'],
				'omschrijving' => ['type' => 'string', 'x-openregister-role' => 'title'],
			]
		);
		$this->schemaMapper->expects($this->never())->method('createFromArray');

		$response = $this->controller(roles: new SemanticRoleHandler())->create();

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(
			[
				'error'  => 'Invalid semantic role declaration in schema properties',
				'errors' => ['The properties "naam" and "omschrijving" both declare the role "title", and a schema may declare each role once.'],
			],
			$response->getData()
		);
	}//end testTwoPropertiesClaimingOneRoleAreRefused()

	/**
	 * A role that does not exist is refused by name.
	 *
	 * @return void
	 */
	public function testAnUnknownRoleIsRefused(): void {
		$this->posting(['naam' => ['type' => 'string', 'x-openregister-role' => 'heading']]);
		$this->schemaMapper->expects($this->never())->method('createFromArray');

		$response = $this->controller(roles: new SemanticRoleHandler())->create();

		$this->assertSame(422, $response->getStatus());
		$this->assertStringContainsString('"naam" declares the role "heading"', $response->getData()['errors'][0]);
	}//end testAnUnknownRoleIsRefused()

	/**
	 * Roles declared once each are accepted and the schema is created.
	 *
	 * @return void
	 */
	public function testRolesDeclaredOnceAreAccepted(): void {
		$this->posting(
			[
				'naam'   => ['type' => 'string', 'x-openregister-role' => 'title'],
				'status' => ['type' => 'string', 'x-openregister-role' => 'status'],
			]
		);
		$schema = new Schema();
		$schema->setId(7);
		$this->schemaMapper->expects($this->once())->method('createFromArray')->willReturn($schema);

		$this->assertSame(201, $this->controller(roles: new SemanticRoleHandler())->create()->getStatus());
	}//end testRolesDeclaredOnceAreAccepted()

	/**
	 * The language a read is answered in: the explicit parameter, else the
	 * first tag of Accept-Language, else Dutch.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The cases.
	 */
	public static function languages(): array {
		return [
			'an explicit parameter wins over the header' => ['en', 'de-DE,fr;q=0.8', 'en'],
			'the header is read when no parameter is given' => ['', 'de-DE,fr;q=0.8', 'de-DE'],
			'the quality value is dropped' => ['', 'fr;q=0.8', 'fr'],
			'no parameter and no header is Dutch' => ['', '', 'nl'],
			'a header of only a quality value is Dutch' => ['', ';q=0.8', 'nl'],
			'a blank parameter is not a language' => ['   ', '', 'nl'],
		];
	}//end languages()

	/**
	 * A read says which language its help texts are in.
	 *
	 * @param string $parameter The `language` request parameter.
	 * @param string $header    The Accept-Language header.
	 * @param string $expected  The tag the answer declares.
	 *
	 * @return void
	 */
	#[DataProvider('languages')]
	public function testAReadDeclaresTheNegotiatedLanguage(string $parameter, string $header, string $expected): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($key === 'language' ? $parameter : $default)
		);
		$this->request->method('getHeader')->willReturnCallback(
			static fn (string $key): string => ($key === 'Accept-Language' ? $header : '')
		);
		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties(['naam' => ['type' => 'string', 'x-openregister-role' => 'title']]);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->schemaMapper->method('findExtendedBy')->willReturn([]);

		$data = $this->controller(roles: new SemanticRoleHandler())->show(7)->getData();

		$this->assertSame($expected, $data['@self']['language']);
		$this->assertSame(['title' => 'naam'], $data['@self']['roles']);
	}//end testAReadDeclaresTheNegotiatedLanguage()

	/**
	 * Without the semantic-role service the roles are not checked.
	 *
	 * @return void
	 */
	public function testWithoutTheRoleServiceRolesAreNotChecked(): void {
		$this->posting(
			[
				'naam'         => ['type' => 'string', 'x-openregister-role' => 'title'],
				'omschrijving' => ['type' => 'string', 'x-openregister-role' => 'title'],
			]
		);
		$schema = new Schema();
		$schema->setId(7);
		$this->schemaMapper->expects($this->once())->method('createFromArray')->willReturn($schema);

		$this->assertSame(201, $this->controller(roles: null)->create()->getStatus());
	}//end testWithoutTheRoleServiceRolesAreNotChecked()
}//end class
