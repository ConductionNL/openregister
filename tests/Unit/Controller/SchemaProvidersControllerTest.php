<?php

/**
 * SchemaProvidersController unit tests.
 *
 * The open list hides disabled providers from non-admins, never returns a
 * credential, and the admin writes answer the error model: 422 naming the
 * field for a re-pointed or removed preset, 404 for an unknown id.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SchemaProvidersController;
use OCA\OpenRegister\Controller\Support\SchemaProviderAccess;
use OCA\OpenRegister\Controller\Support\SchemaProviderImports;
use OCA\OpenRegister\Controller\Support\SchemaProvidersControllerServices;
use OCA\OpenRegister\Controller\Support\SessionPrincipal;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\BrowseResult;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ProbeResult;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaWriter;
use OCA\OpenRegister\Service\SchemaImport\OpenRegisterMapper;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportService;
use OCA\OpenRegister\Service\SchemaImport\ProviderPreview;
use OCA\OpenRegister\Service\SchemaImport\ProviderSchemaImport;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCA\OpenRegister\Service\SchemaImport\ReferencedSchemas;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceBatch;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceSource;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use PHPUnit\Framework\TestCase;

/**
 * Open list, admin writes and the error model.
 */
class SchemaProvidersControllerTest extends TestCase {

	/**
	 * The in-memory app config values.
	 *
	 * @var array<string, string>
	 */
	private array $values = [];

	/**
	 * The request params the next controller call sees.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * What the provider import service answers on probe: a result or an exception to throw.
	 *
	 * @var ProbeResult|SchemaFetchException|null
	 */
	private ProbeResult|SchemaFetchException|null $probeAnswer = null;

	/**
	 * The slugs the writer reports as taken.
	 *
	 * @var array<int, string>
	 */
	private array $takenSlugs = [];

	/**
	 * The schema arrays the writer was asked to create.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * A controller for an admin or a plain user.
	 *
	 * @param bool $admin Whether the signed-in user is an admin.
	 *
	 * @return SchemaProvidersController The subject.
	 */
	private function controller(bool $admin): SchemaProvidersController {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->values[$key] ?? $default)
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->values[$key] = $value;
				return true;
			}
		);
		$config->method('hasKey')->willReturnCallback(fn (string $app, string $key): bool => isset($this->values[$key]));
		$config->method('deleteKey')->willReturnCallback(function (string $app, string $key): void {
			unset($this->values[$key]);
		});

		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturnCallback(fn (): array => $this->params);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('someone');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		$providerImport = $this->createMock(ProviderImportService::class);
		$providerImport->method('probe')->willReturnCallback(
			function (): ProbeResult {
				if ($this->probeAnswer instanceof SchemaFetchException) {
					throw $this->probeAnswer;
				}

				return $this->probeAnswer ?? new ProbeResult(['reachable' => true, 'message' => 'ok']);
			}
		);

		$providerImport->method('browse')->willReturnCallback(
			fn ($provider, BrowseQuery $query): BrowseResult => $query->pageOf(
				candidates: [['id' => $provider->id.'-'.$query->query.'-'.$query->path]],
				upstreamVersion: new UpstreamVersion(['version' => '29.0'])
			)
		);

		$providerImport->method('preview')->willReturnCallback(
			fn (SourceReference $source): ImportedSchema => new ImportedSchema([
				'heading' => new ImportedSchemaHeading(title: 'Person '.$source->reference, description: 'A person.'),
				'definition' => new ImportedSchemaDefinition(
					properties: ['name' => ['type' => ['string', 'null'], 'required' => true], 'born' => ['type' => 'string', 'format' => 'date']],
					jsonld: []
				),
				'importSource' => [],
			])
		);

		$writer = $this->createMock(ImportedSchemaWriter::class);
		$writer->method('slugTaken')->willReturnCallback(fn (string $slug): bool => in_array($slug, $this->takenSlugs, true));
		$writer->method('write')->willReturnCallback(
			function (array $schema, ?int $registerId): array {
				$this->written[] = $schema;
				return ['id' => 7, 'uuid' => 'u-7', 'slug' => $schema['slug'], 'register' => $registerId];
			}
		);

		$preview = new ProviderPreview(imports: $providerImport, mapper: new OpenRegisterMapper());

		return new SchemaProvidersController(
			request: $request,
			services: new SchemaProvidersControllerServices(
				access: new SchemaProviderAccess(
					store: new SchemaProviderStore($config, new SchemaProviderPresets()),
					principal: new SessionPrincipal(userSession: $session, groupManager: $groups)
				),
				imports: new SchemaProviderImports(
					providerImport: $providerImport,
					schemaImport: new ProviderSchemaImport(preview: $preview, writer: $writer, referenced: $this->referenced())
				)
			)
		);
	}//end controller()

	/**
	 * The reference batch of an import; the snapshot presets report no document URLs, so it fetches nothing.
	 *
	 * @return ReferencedSchemas The batch.
	 */
	private function referenced(): ReferencedSchemas {
		$guard = new FetchUrlGuard(static function (string $url): void {
		});
		$batch = new ReferenceBatch(new RefResolver(new RefUrl(), new RefHostPolicy($guard)), $this->createMock(ReferenceSource::class));
		return new ReferencedSchemas(batch: $batch, bound: $this->createMock(BoundSchemaLookup::class));
	}//end referenced()

	/**
	 * Scenario "A non-administrator sees only enabled providers".
	 *
	 * @return void
	 */
	public function testNonAdminSeesOnlyEnabledProvidersWithoutSecrets(): void {
		$this->params = ['enabled' => false, 'secret' => 'ghp_secret'];
		$this->controller(admin: true)->update('ggm');

		$admin = $this->controller(admin: true)->index()->getData()['results'];
		$user = $this->controller(admin: false)->index()->getData()['results'];

		$this->assertSame(['don', 'ggm', 'schemaorg'], array_column($admin, 'id'));
		$this->assertSame(['don', 'schemaorg'], array_column($user, 'id'));
		$this->assertTrue($admin[1]['hasSecret']);
		$this->assertStringNotContainsString('ghp_secret', (string)json_encode($admin));
	}//end testNonAdminSeesOnlyEnabledProvidersWithoutSecrets()

	/**
	 * Admins see the nightly check state with the last run's counts per provider; users do not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function testAdminsSeeTheNightlyCheckSummary(): void {
		$this->values['schema_import_nightly_summary'] = '{"at":"2026-12-23T03:00:00+00:00","providers":{"don":{"checked":7,"marked":1,"skipped":0,"errors":0}}}';

		$admin = $this->controller(admin: true)->index()->getData();
		$user = $this->controller(admin: false)->index()->getData();

		$this->assertSame(
			['enabled' => true, 'lastRun' => '2026-12-23T03:00:00+00:00', 'providers' => ['don' => ['checked' => 7, 'marked' => 1, 'skipped' => 0, 'errors' => 0]]],
			$admin['nightlyCheck']
		);
		$this->assertArrayNotHasKey('nightlyCheck', $user);

		$this->values['schema_import_nightly_check'] = 'false';
		$this->assertFalse($this->controller(admin: true)->index()->getData()['nightlyCheck']['enabled']);
	}//end testAdminsSeeTheNightlyCheckSummary()

	/**
	 * The admin switch writes the nightly check setting and answers the new state; a non-boolean is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function testNightlyCheckSwitchWritesTheSetting(): void {
		$this->params = ['enabled' => false];
		$off = $this->controller(admin: true)->nightlyCheck();
		$this->assertSame(200, $off->getStatus());
		$this->assertFalse($off->getData()['enabled']);
		$this->assertSame('false', $this->values['schema_import_nightly_check']);

		$this->params = ['enabled' => 'true'];
		$this->assertTrue($this->controller(admin: true)->nightlyCheck()->getData()['enabled']);
		$this->assertSame('true', $this->values['schema_import_nightly_check']);

		$this->params = ['enabled' => 'maybe'];
		$bad = $this->controller(admin: true)->nightlyCheck();
		$this->assertSame(422, $bad->getStatus());
		$this->assertSame('invalid_setting', $bad->getData()['error']);
		$this->assertSame('true', $this->values['schema_import_nightly_check']);

		$this->params = [];
		$this->assertSame(422, $this->controller(admin: true)->nightlyCheck()->getStatus());
		$this->assertSame('true', $this->values['schema_import_nightly_check']);
	}//end testNightlyCheckSwitchWritesTheSetting()

	/**
	 * Scenario "A preset cannot be deleted or re-pointed": 422 naming the field.
	 *
	 * @return void
	 */
	public function testPresetChangeAndDeleteAnswer422NamingTheField(): void {
		$this->params = ['config' => ['fetchBase' => 'https://evil.example/']];
		$put = $this->controller(admin: true)->update('don');
		$delete = $this->controller(admin: true)->destroy('don');

		$this->assertSame(422, $put->getStatus());
		$this->assertSame('config.fetchBase', $put->getData()['detail']['field']);
		$this->assertSame(422, $delete->getStatus());
		$this->assertSame('id', $delete->getData()['detail']['field']);
	}//end testPresetChangeAndDeleteAnswer422NamingTheField()

	/**
	 * A custom provider is created (201), a duplicate refused, an unknown id 404.
	 *
	 * @return void
	 */
	public function testCreateDuplicateAndUnknown(): void {
		$this->params = ['id' => 'pets', 'kind' => 'openapi-document', 'title' => 'Pets', 'config' => ['url' => 'https://example.org/oas.json'], 'secret' => 's'];
		$created = $this->controller(admin: true)->create();
		$again = $this->controller(admin: true)->create();

		$this->assertSame(201, $created->getStatus());
		$this->assertTrue($created->getData()['hasSecret']);
		$this->assertArrayNotHasKey('secret', $created->getData());
		$this->assertSame(422, $again->getStatus());
		$this->assertSame(404, $this->controller(admin: true)->update('nope')->getStatus());
		$this->assertSame(404, $this->controller(admin: true)->destroy('nope')->getStatus());
		$this->assertSame(204, $this->controller(admin: true)->destroy('pets')->getStatus());
	}//end testCreateDuplicateAndUnknown()

	/**
	 * Scenario "An administrator tests the connection to a provider": the probe answer, never a write.
	 *
	 * @return void
	 */
	public function testProbeAnswersTheProbeResult(): void {
		$this->probeAnswer = new ProbeResult(['reachable' => true, 'message' => 'The provider answered.', 'detail' => ['entries' => 3]]);

		$response = $this->controller(admin: true)->probe('don');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['reachable' => true, 'message' => 'The provider answered.', 'detail' => ['entries' => 3]], $response->getData());
		$this->assertSame([], $this->values);
	}//end testProbeAnswersTheProbeResult()

	/**
	 * Probe of an unknown provider is 404 provider_not_found.
	 *
	 * @return void
	 */
	public function testProbeOfUnknownProviderIs404(): void {
		$response = $this->controller(admin: true)->probe('nope');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame('provider_not_found', $response->getData()['error']);
	}//end testProbeOfUnknownProviderIs404()

	/**
	 * A fetch failure during the probe answers the error model with its own status, no upstream body.
	 *
	 * @return void
	 */
	public function testProbeFetchFailureAnswersTheErrorModel(): void {
		$this->probeAnswer = new SchemaFetchException([
			'errorCode' => 'provider_unreachable',
			'httpStatus' => 502,
			'message' => 'The provider did not answer.',
			'detail' => ['url' => 'https://example.org/', 'status' => 503],
		]);

		$response = $this->controller(admin: true)->probe('don');

		$this->assertSame(502, $response->getStatus());
		$this->assertSame('provider_unreachable', $response->getData()['error']);
		$this->assertSame(['url' => 'https://example.org/', 'status' => 503], $response->getData()['detail']);
	}//end testProbeFetchFailureAnswersTheErrorModel()

	/**
	 * Browse needs the schema create right (SchemasController::create(): administrators) and an enabled provider.
	 *
	 * @return void
	 */
	public function testBrowseNeedsTheCreateRightAndAnEnabledProvider(): void {
		$this->params = ['enabled' => false];
		$this->controller(admin: true)->update('ggm');
		$this->params = [];

		$user = $this->controller(admin: false)->browse('don');
		$disabled = $this->controller(admin: true)->browse('ggm');

		$this->assertSame(403, $user->getStatus());
		$this->assertSame('forbidden', $user->getData()['error']);
		$this->assertSame(404, $disabled->getStatus());
		$this->assertSame('provider_not_found', $disabled->getData()['error']);
	}//end testBrowseNeedsTheCreateRightAndAnEnabledProvider()

	/**
	 * Browse passes q, path and page to the provider and answers the page.
	 *
	 * @return void
	 */
	public function testBrowsePassesTheQueryAndAnswersThePage(): void {
		$this->params = ['q' => ' person ', 'path' => '/Thing/', 'page' => '1'];

		$data = $this->controller(admin: true)->browse('schemaorg')->getData();

		$this->assertSame([['id' => 'schemaorg-person-Thing']], $data['items']);
		$this->assertSame('person', $data['q']);
		$this->assertSame('Thing', $data['path']);
		$this->assertSame(1, $data['page']);
		$this->assertFalse($data['hasMore']);
	}//end testBrowsePassesTheQueryAndAnswersThePage()

	/**
	 * Preview maps one reference through the guard rails and proposes a prefixed slug; nothing is written.
	 *
	 * @return void
	 */
	public function testPreviewAnswersTheGuardedSchemaAndWritesNothing(): void {
		$this->params = ['reference' => 'X'];

		$response = $this->controller(admin: true)->preview('schemaorg');
		$data     = $response->getData();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('Person X', $data['title']);
		$this->assertSame('schemaorg-person-x', $data['slug']);
		$this->assertSame('string', $data['properties']['name']['type']);
		$this->assertArrayNotHasKey('required', $data['properties']['name']);
		$this->assertSame(['name'], $data['required']);
		$this->assertSame(2, $data['counts']['properties']);
		$this->assertNotSame([], $data['warnings']);
		$this->assertSame([], $this->values);
	}//end testPreviewAnswersTheGuardedSchemaAndWritesNothing()

	/**
	 * Preview needs a reference, the create right and an enabled provider; a slug override wins.
	 *
	 * @return void
	 */
	public function testPreviewRefusalsAndSlugOverride(): void {
		$this->params = [];
		$missing = $this->controller(admin: true)->preview('don');
		$this->params = ['reference' => 'X', 'slug' => 'Mijn Persoon'];
		$user = $this->controller(admin: false)->preview('don');
		$unknown = $this->controller(admin: true)->preview('nope');
		$chosen = $this->controller(admin: true)->preview('don')->getData();

		$this->assertSame(422, $missing->getStatus());
		$this->assertSame('reference', $missing->getData()['detail']['field']);
		$this->assertSame(403, $user->getStatus());
		$this->assertSame(404, $unknown->getStatus());
		$this->assertSame('mijn-persoon', $chosen['slug']);
	}//end testPreviewRefusalsAndSlugOverride()

	/**
	 * Import creates the guarded schema with its provenance and answers the batch result.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function testImportCreatesTheGuardedSchemaWithProvenance(): void {
		$this->params = ['reference' => 'X', 'targetRegister' => 3];

		$response = $this->controller(admin: true)->import('schemaorg');
		$data     = $response->getData();
		$schema   = $this->written[0];

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(1, $data['requested']);
		$this->assertSame(['reference' => 'X', 'id' => 7, 'uuid' => 'u-7', 'slug' => 'schemaorg-person-x', 'register' => 3], $data['created'][0]);
		$this->assertSame('string', $schema['properties']['name']['type']);
		$this->assertSame(['name'], $schema['required']);
		$this->assertSame('schemaorg', $schema['configuration']['importSource']['provider']);
		$this->assertSame('someone', $schema['configuration']['importSource']['importedBy']);
		$this->assertSame($schema['properties'], $schema['configuration']['importSource']['baseline']);
	}//end testImportCreatesTheGuardedSchemaWithProvenance()

	/**
	 * Import refuses a taken slug (409) and a non-admin (403), and writes nothing then.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function testImportRefusesTakenSlugAndNonAdminWithoutWriting(): void {
		$this->params     = ['reference' => 'X'];
		$this->takenSlugs = ['schemaorg-person-x'];

		$taken = $this->controller(admin: true)->import('schemaorg');
		$user  = $this->controller(admin: false)->import('schemaorg');

		$this->assertSame(409, $taken->getStatus());
		$this->assertSame('slug_collision', $taken->getData()['error']);
		$this->assertSame('schemaorg-person-x', $taken->getData()['detail']['slug']);
		$this->assertSame(403, $user->getStatus());
		$this->assertSame([], $this->written);
	}//end testImportRefusesTakenSlugAndNonAdminWithoutWriting()

}//end class
