<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use DateTime;
use EasyRdf\Graph;
use OCA\OpenRegister\Controller\ShapesController;
use OCA\OpenRegister\Controller\Support\SchemaDocumentAccess;
use OCA\OpenRegister\Controller\Support\ShapesControllerServices;
use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Middleware\ShapesGraphLinkMiddleware;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Shacl\ShapeGenerator;
use OCA\OpenRegister\Service\Shacl\ShapeUnion;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The shapes URL dereferences with the context's read posture (REQ-SHX-002).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
#[CoversClass(ShapesController::class)]
#[CoversClass(SchemaDocumentAccess::class)]
#[UsesClass(ShapesControllerServices::class)]
#[UsesClass(ShapeUnion::class)]
#[UsesClass(ShapesGraphLinkMiddleware::class)]
final class ShapesControllerTest extends TestCase {
	private const URL = 'https://nc.test/apps/openregister/api/shapes/personen/persoon';

	private IRequest&MockObject $request;
	private RegisterMapper&MockObject $registerMapper;
	private SchemaMapper&MockObject $schemaMapper;
	private IUserSession&MockObject $userSession;
	private PermissionCheckInterface&MockObject $permissions;
	private ShapeGenerator&MockObject $generator;

	/** @var array<string, mixed> */
	private array $params = [];

	/** @var array<string, string> */
	private array $headers = [];

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(fn (string $key): mixed => ($this->params[$key] ?? null));
		$this->request->method('getHeader')->willReturnCallback(fn (string $name): string => ($this->headers[$name] ?? ''));
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper   = $this->createMock(SchemaMapper::class);
		$this->userSession    = $this->createMock(IUserSession::class);
		$this->permissions    = $this->createMock(PermissionCheckInterface::class);
		$this->generator      = $this->createMock(ShapeGenerator::class);
		$this->generator->method('forSchema')->willReturnCallback(static function (Schema $schema, Register $register, string $shapeUrl): Graph {
			$graph = new Graph(uri: $shapeUrl);
			$graph->addResource($shapeUrl.'#Shape', 'rdf:type', 'http://www.w3.org/ns/shacl#NodeShape');
			return $graph;
		});

		$register = new Register();
		$register->setSlug('personen');
		$register->setSchemas([1]);
		$register->setUpdated(new DateTime('2026-01-01T00:00:00+00:00'));
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('persoon');
		$schema->setProperties(['givenName' => ['type' => 'string']]);
		$schema->setUpdated(new DateTime('2026-02-02T00:00:00+00:00'));
		$this->registerMapper->method('find')->willReturn($register);
		$this->schemaMapper->method('findInIds')->willReturn($schema);
		$this->schemaMapper->method('find')->willReturn($schema);
	}//end setUp()

	private function controller(): ShapesController {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn(self::URL);

		return new ShapesController(
			$this->request,
			new ShapesControllerServices(
				catalog: new SchemaCatalog($this->registerMapper, $this->schemaMapper, $this->createMock(MagicMapperInterface::class)),
				userSession: $this->userSession,
				permissions: $this->permissions,
				generator: $this->generator,
				union: new ShapeUnion(),
				urlGenerator: $urls,
			)
		);
	}//end controller()

	private function anonymous(bool $published): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->permissions->method('hasPermission')->willReturn($published);
	}//end anonymous()

	/**
	 * The headers a response was given, without the server defaults getHeaders() adds under Nextcloud.
	 *
	 * @return array<string, string>
	 */
	private static function headersOf(Response $response): array {
		return (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
	}//end headersOf()

	public function testAPublishedSchemaDereferencesAsTurtleForAnAnonymousCaller(): void {
		$this->anonymous(published: true);

		$response = $this->controller()->show('personen', 'persoon');

		$this->assertInstanceOf(DataDisplayResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$headers = self::headersOf($response);
		$this->assertSame('text/turtle', $headers['Content-Type']);
		$this->assertSame('Accept', $headers['Vary']);
		$this->assertSame('public, max-age=3600', $headers['Cache-Control']);
		$this->assertMatchesRegularExpression('/^"[0-9a-f]{32}"$/', $headers['ETag']);
		$this->assertStringContainsString('<http://www.w3.org/ns/shacl#NodeShape>', $response->getData());
		$this->assertStringContainsString('<'.self::URL.'#Shape>', $response->getData());
	}//end testAPublishedSchemaDereferencesAsTurtleForAnAnonymousCaller()

	public function testLinkHeaderAndDereference(): void {
		$this->anonymous(published: true);
		$this->params = ['register' => 'personen', 'schema' => 'persoon'];
		$urls         = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route, array $parameters): string => '/index.php/apps/openregister/api/shapes/'.$parameters['register'].'/'.$parameters['schema']
		);
		$objectRead = (new ShapesGraphLinkMiddleware(request: $this->request, urls: $urls))
			->afterController($this->createPartialMock(ObjectsController::class, []), 'show', new DataResponse(['id' => 'abc']));

		$link = self::headersOf($objectRead)['Link'];
		$this->assertMatchesRegularExpression('~^<([^>]+)>; rel="http://www\\.w3\\.org/ns/shacl\\#shapesGraph"$~', $link);
		preg_match('~/api/shapes/([^/>]+)/([^/>]+)>~', $link, $target);
		$this->params = [];
		$shapes       = $this->controller()->show($target[1], $target[2]);

		$this->assertSame(Http::STATUS_OK, $shapes->getStatus());
		$this->assertSame('text/turtle', self::headersOf($shapes)['Content-Type']);
	}//end testLinkHeaderAndDereference()

	public function testUnpublishedIs404ForAnonymous(): void {
		$this->anonymous(published: false);

		$response = $this->controller()->show('personen', 'persoon');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testUnpublishedIs404ForAnonymous()

	public function testASignedInCallerSeesAnUnpublishedSchemaPrivately(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->permissions->expects($this->never())->method('hasPermission');

		$response = $this->controller()->show('personen', 'persoon');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('private, max-age=3600', self::headersOf($response)['Cache-Control']);
	}//end testASignedInCallerSeesAnUnpublishedSchemaPrivately()

	public function testJsonLdIsServedByFormatOrAccept(): void {
		$this->anonymous(published: true);
		$turtleEtag = self::headersOf($this->controller()->show('personen', 'persoon'))['ETag'];

		$this->params = ['_format' => 'jsonld'];
		$byFormat     = $this->controller()->show('personen', 'persoon');
		$this->params  = [];
		$this->headers = ['Accept' => 'application/ld+json, text/turtle;q=0.5'];
		$byAccept      = $this->controller()->show('personen', 'persoon');

		foreach ([$byFormat, $byAccept] as $response) {
			$headers = self::headersOf($response);
			$this->assertSame('application/ld+json', $headers['Content-Type']);
			$this->assertNotSame($turtleEtag, $headers['ETag'], 'each serialisation has its own ETag');
			$decoded = json_decode($response->getData(), true);
			$this->assertIsArray($decoded);
			$this->assertStringContainsString('http://www.w3.org/ns/shacl#NodeShape', $response->getData());
		}
	}//end testJsonLdIsServedByFormatOrAccept()

	public function testAMatchingEtagAnswers304WithoutGenerating(): void {
		$this->anonymous(published: true);
		$etag = self::headersOf($this->controller()->show('personen', 'persoon'))['ETag'];

		$this->headers = ['If-None-Match' => $etag];
		$response      = $this->controller()->show('personen', 'persoon');

		$this->assertSame(Http::STATUS_NOT_MODIFIED, $response->getStatus());
		$this->assertSame($etag, self::headersOf($response)['ETag']);
		$this->assertSame('Accept', self::headersOf($response)['Vary']);
	}//end testAMatchingEtagAnswers304WithoutGenerating()

	private const SLICE_TURTLE = '@prefix sh: <http://www.w3.org/ns/shacl#> .
<https://data.example/shapes#Adres> a sh:NodeShape ; sh:targetClass <https://data.example/def/Adres> .
';

	private function schemaWithSlice(): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('persoon');
		$schema->setConfiguration(['shacl' => ['shapes' => [
			['uuid' => 'other', 'format' => 'turtle', 'body' => '<https://x.example/a> <https://x.example/b> "c" .'],
			['uuid' => 'slice-1', 'format' => 'turtle', 'body' => self::SLICE_TURTLE],
		]]]);

		return $schema;
	}//end schemaWithSlice()

	private function sliceController(Schema $schema, bool $mayRead): ShapesController {
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->permissions->method('hasPermission')->willReturn($mayRead);

		return $this->controller();
	}//end sliceController()

	public function testASliceDownloadsAsStoredTurtle(): void {
		$response = $this->sliceController(schema: $this->schemaWithSlice(), mayRead: true)->slice(1, 'slice-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(self::SLICE_TURTLE, $response->getData());
		$headers = self::headersOf($response);
		$this->assertSame('text/turtle', $headers['Content-Type']);
		$this->assertSame('attachment; filename="slice-1.ttl"', $headers['Content-Disposition']);
	}//end testASliceDownloadsAsStoredTurtle()

	public function testASliceIsWrittenAsJsonLdOnRequest(): void {
		$this->params = ['_format' => 'jsonld'];

		$response = $this->sliceController(schema: $this->schemaWithSlice(), mayRead: true)->slice(1, 'slice-1');

		$this->assertSame('application/ld+json', self::headersOf($response)['Content-Type']);
		$decoded = json_decode($response->getData(), true);
		$this->assertIsArray($decoded);
		$this->assertStringContainsString('https://data.example/shapes#Adres', $response->getData());
		$this->assertStringContainsString('https://data.example/def/Adres', $response->getData());
	}//end testASliceIsWrittenAsJsonLdOnRequest()

	public function testAnUnknownSliceOrAnUnreadableSchemaIs404(): void {
		$this->assertSame(
			Http::STATUS_NOT_FOUND,
			$this->sliceController(schema: $this->schemaWithSlice(), mayRead: true)->slice(1, 'missing')->getStatus()
		);

		$this->setUp();
		$this->assertSame(
			Http::STATUS_NOT_FOUND,
			$this->sliceController(schema: $this->schemaWithSlice(), mayRead: false)->slice(1, 'slice-1')->getStatus()
		);
	}//end testAnUnknownSliceOrAnUnreadableSchemaIs404()

	public function testAnUnknownRegisterIs404(): void {
		$this->anonymous(published: true);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('gone'));
		$this->registerMapper = $registers;

		$response = $this->controller()->show('nope', 'persoon');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAnUnknownRegisterIs404()
}//end class
