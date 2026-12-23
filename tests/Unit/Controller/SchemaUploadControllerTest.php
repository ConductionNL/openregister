<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SchemaUploadController;
use OCA\OpenRegister\Controller\Support\SchemaProviderAccess;
use OCA\OpenRegister\Controller\Support\SchemaProviderImports;
use OCA\OpenRegister\Controller\Support\SchemaProvidersControllerServices;
use OCA\OpenRegister\Controller\Support\SessionPrincipal;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaWriter;
use OCA\OpenRegister\Service\SchemaImport\OpenRegisterMapper;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportService;
use OCA\OpenRegister\Service\SchemaImport\ProviderPreview;
use OCA\OpenRegister\Service\SchemaImport\ProviderSchemaImport;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: the upload routes preview and import a class of an uploaded RDF file.
 *
 * @covers \OCA\OpenRegister\Controller\SchemaUploadController
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class SchemaUploadControllerTest extends TestCase {

	private array $params = [];

	private array $written = [];

	private function controller(bool $admin): SchemaUploadController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturnCallback(fn (): array => $this->params);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('someone');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		$providerImport = $this->createMock(ProviderImportService::class);
		$providerImport->method('preview')->willReturnCallback(
			fn (SourceReference $source): ImportedSchema => new ImportedSchema([
				'heading' => new ImportedSchemaHeading(title: 'Class '.$source->reference.' of '.$source->provider->id, description: 'A class.'),
				'definition' => new ImportedSchemaDefinition(properties: ['name' => ['type' => 'string']], jsonld: []),
				'importSource' => ['upstream' => ['sha256' => 'abc']],
			])
		);

		$writer = $this->createMock(ImportedSchemaWriter::class);
		$writer->method('slugTaken')->willReturn(false);
		$writer->method('write')->willReturnCallback(
			function (array $schema, ?int $registerId): array {
				$this->written[] = $schema;
				return ['id' => 7, 'uuid' => 'u-7', 'slug' => $schema['slug'], 'register' => $registerId];
			}
		);

		$preview = new ProviderPreview(imports: $providerImport, mapper: new OpenRegisterMapper());

		return new SchemaUploadController(
			request: $request,
			services: new SchemaProvidersControllerServices(
				access: new SchemaProviderAccess(
					store: new SchemaProviderStore($this->createMock(IAppConfig::class), new SchemaProviderPresets()),
					principal: new SessionPrincipal(userSession: $session, groupManager: $groups)
				),
				imports: new SchemaProviderImports(
					providerImport: $providerImport,
					schemaImport: new ProviderSchemaImport(preview: $preview, writer: $writer)
				)
			)
		);
	}//end controller()

	public function testPreviewReadsTheUploadedFileAndWritesNothing(): void {
		$this->params = ['reference' => 'Boom', 'content' => '@prefix ex: <https://example.org/> .', 'fileName' => 'bomen.ttl'];

		$response = $this->controller(admin: true)->preview();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('Class Boom of upload', $response->getData()['title']);
		$this->assertSame([], $this->written);
	}

	public function testImportWritesTheSchemaWithUploadProvenance(): void {
		$this->params = ['reference' => 'Boom', 'content' => '@prefix ex: <https://example.org/> .', 'fileName' => 'bomen.ttl'];

		$response = $this->controller(admin: true)->import();

		$this->assertSame(200, $response->getStatus());
		$this->assertCount(1, $this->written);
		$this->assertSame('upload', $this->written[0]['configuration']['importSource']['provider']);
		$this->assertSame('abc', $this->written[0]['configuration']['importSource']['upstream']['sha256']);
	}

	public function testRefusals(): void {
		$this->params = ['reference' => 'Boom', 'content' => 'x'];
		$user = $this->controller(admin: false)->preview();

		$this->params = ['content' => 'x'];
		$missing = $this->controller(admin: true)->import();

		$this->params = ['reference' => 'Boom', 'content' => str_repeat('a', 8388609)];
		$large = $this->controller(admin: true)->preview();

		$this->assertSame(403, $user->getStatus());
		$this->assertSame(422, $missing->getStatus());
		$this->assertSame('reference_not_found', $missing->getData()['error']);
		$this->assertSame(422, $large->getStatus());
		$this->assertSame('document_too_large', $large->getData()['error']);
	}
}
