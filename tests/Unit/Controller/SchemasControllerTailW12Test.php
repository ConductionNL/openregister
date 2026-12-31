<?php

/**
 * The private tails of SchemasController: the branches that answer "nothing", a refusal or an error.
 *
 * Each case drives one private helper directly, with the collaborators it reads
 * mocked, and asserts what it answers and what it did (or did not) ask of them.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use OCA\OpenRegister\Controller\SchemasController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Files\Service\UploadService;
use OCA\OpenRegister\Kernel\Contracts\SchemaExplorationInterface;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportService;
use OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer;
use OCA\OpenRegister\Service\Schemas\SchemaCacheHandler;
use OCA\OpenRegister\Service\Schemas\SemanticRoleHandler;
use OCA\OpenRegister\Tests\Unit\Controller\Support\SchemasControllerFactory;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Controller\SchemasController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaSemantics::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemasControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\EncodedJsonResponse::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SchemaImportException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\LastAdministratorGuard::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\AcceptLanguageHeader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyTitles::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterOperandGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaJson::class)]
class SchemasControllerTailW12Test extends TestCase {
	private IRequest&MockObject $request;
	private SchemaMapper&MockObject $schemaMapper;
	private RegisterMapper&MockObject $registerMapper;
	private UploadService&MockObject $uploadService;
	private ContainerInterface&MockObject $container;
	private SemanticRoleHandler&MockObject $semanticRoles;
	private SchemaImportService&MockObject $schemaImport;
	private SchemasController $controller;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->uploadService = $this->createMock(UploadService::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->semanticRoles = $this->createMock(SemanticRoleHandler::class);
		$this->schemaImport = $this->createMock(SchemaImportService::class);

		$this->controller = SchemasControllerFactory::create(
			request: $this->request,
			config: $this->createMock(IAppConfig::class),
			schemaMapper: $this->schemaMapper,
			registerMapper: $this->registerMapper,
			objectEntityMapper: $this->createMock(MagicMapper::class),
			uploadService: $this->uploadService,
			auditTrailMapper: $this->createMock(AuditTrailMapper::class),
			organisationService: $this->createMock(OrganisationService::class),
			schemaCacheService: $this->createMock(SchemaCacheHandler::class),
			facetCacheSvc: $this->createMock(FacetResultCacheClearer::class),
			schemaService: $this->createMock(SchemaExplorationInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			container: $this->container,
			schemaVersioningService: $this->createMock(SchemaVersioningService::class),
			schemaImportService: $this->schemaImport,
			semanticRoles: $this->semanticRoles
		);
	}

	private function call(string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(SchemasController::class, $method))->invoke($this->controller, ...$args);
	}

	public function testThePlainListIsNotCachedWhenItCannotBeEncoded(): void {
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->container->method('get')->willReturnCallback(fn (string $id) => ($id === IUserSession::class ? $userSession : null));

		$schema = new Schema();
		$schema->setId(1);
		$schema->setTitle("Zaak \xB1\x31");
		$this->schemaMapper->method('listAnswerKey')->willReturn('list:k');
		$this->schemaMapper->expects($this->once())->method('cachedListAnswer')->with('list:k')->willReturn(null);
		$this->schemaMapper->method('findAll')->willReturn([$schema]);
		$this->schemaMapper->method('findAllExtendedBy')->willReturn([]);
		$this->schemaMapper->expects($this->never())->method('keepListAnswer');

		$this->assertNull($this->call('cachedPlainList', ['_route' => 'openregister.schemas.index']));
	}

	public function testSemanticRolesAreNotCheckedWithoutAPropertyMap(): void {
		$this->semanticRoles->expects($this->never())->method('violations');

		$this->assertNull($this->call('validateSemanticRoles', ['properties' => 'not a map']));
	}

	public function testRemovingTheLastAdministratorIsRefusedWith409(): void {
		$existing = new Schema();
		$existing->setTitle('Zaak');
		$existing->setAuthorization(['manage' => ['beheerders']]);

		$response = $this->call('lastAdministratorRefusal', $existing, ['authorization' => ['manage' => []]]);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(409, $response->getStatus());
		$this->assertSame('last_administrator', $response->getData()['reason']);
		$this->assertSame('Zaak', $response->getData()['name']);
	}

	public function testADraftIsClearedWhenTheResponseCarriesTheSchemaEntity(): void {
		$answered = new Schema();
		$answered->setId(5);
		$answered->setTitle('Zaak');

		$published = $this->createMock(Schema::class);
		$published->expects($this->once())->method('__call')->with('setDraft', [null]);
		$stored = new Schema();
		$stored->setId(5);
		$stored->setTitle('Zaak gepubliceerd');

		$this->schemaMapper->expects($this->once())->method('find')->with(5)->willReturn($published);
		$this->schemaMapper->expects($this->once())->method('update')->with($published)->willReturn($stored);
		$this->schemaMapper->method('discardedAnnotations')->willReturn(['x-old']);

		$response = $this->call('withDraftCleared', new JSONResponse(data: $answered));

		$data = $response->getData();
		$this->assertIsArray($data);
		$this->assertSame(5, $data['id']);
		$this->assertSame('Zaak gepubliceerd', $data['title']);
		$this->assertSame(['x-old'], $data['warnings']);
	}

	public function testTheDeletionServiceMustResolveToATeardown(): void {
		$this->container->method('get')->willReturn(new \stdClass());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('SchemaDeletionService could not be resolved');

		$this->call('getSchemaDeletionService');
	}

	public function testAnUploadWhoseDialectCannotBeResolvedAnswersTheImportError(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->request->method('getParam')->willReturn(null);
		$this->uploadService->method('getUploadedJson')->willReturn(['title' => 'Zaak']);
		$this->schemaImport->expects($this->once())->method('resolveUploadDialect')
			->with(['title' => 'Zaak'], null)
			->willThrowException(new SchemaImportException('Cannot detect the dialect', 422));

		$response = $this->call('uploadedDocument');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'Cannot detect the dialect'], $response->getData());
	}

	public function testASchemaInNoRegisterHasNoRoleDefinitions(): void {
		$schema = new Schema();
		$schema->setId(9);
		$this->registerMapper->expects($this->once())->method('getFirstRegisterWithSchema')->with(9)->willReturn(null);
		$this->registerMapper->expects($this->never())->method('find');

		$this->assertSame([], $this->call('roleDefinitionsFor', $schema));
	}

	public function testTheRoleDefinitionsAreTheFirstRegistersRoles(): void {
		$schema = new Schema();
		$schema->setId(9);
		$register = new Register();
		$register->setConfiguration(['roles' => ['a' => ['name' => 'behandelaar']]]);
		$this->registerMapper->method('getFirstRegisterWithSchema')->willReturn(3);
		$this->registerMapper->expects($this->once())->method('find')->with(3, false, false)->willReturn($register);

		$this->assertSame([['name' => 'behandelaar']], $this->call('roleDefinitionsFor', $schema));
	}

	public function testARegisterWithoutARoleListGivesNoRoleDefinitions(): void {
		$schema = new Schema();
		$schema->setId(9);
		$register = new Register();
		$register->setConfiguration(['roles' => 'behandelaar']);
		$this->registerMapper->method('getFirstRegisterWithSchema')->willReturn(3);
		$this->registerMapper->expects($this->once())->method('find')->with(3, false, false)->willReturn($register);

		$this->assertSame([], $this->call('roleDefinitionsFor', $schema));
	}

	public function testNoAuthorizationIsNotPubliclyReadable(): void {
		$this->assertFalse($this->call('isPublicReadable', null));
	}
}
