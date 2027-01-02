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
use OCA\OpenRegister\Service\Shacl\ShapeTarget;
use OCA\OpenRegister\Service\Shacl\ShapeUnion;
use OCA\OpenRegister\Service\Shacl\SliceRequest;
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
#[UsesClass(ShapeTarget::class)]
#[UsesClass(SliceRequest::class)]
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
		$this->request = $this->createMock(type: IRequest::class);
		$this->request->method('getParam')->willReturnCallback(fn (string $key): mixed => ($this->params[$key] ?? null));
		$this->request->method('getHeader')->willReturnCallback(fn (string $name): string => ($this->headers[$name] ?? ''));
		$this->registerMapper = $this->createMock(type: RegisterMapper::class);
		$this->schemaMapper   = $this->createMock(type: SchemaMapper::class);
		$this->userSession    = $this->createMock(type: IUserSession::class);
		$this->permissions    = $this->createMock(type: PermissionCheckInterface::class);
		$this->generator      = $this->createMock(type: ShapeGenerator::class);
		$this->generator->method('forSchema')->willReturnCallback(static function (ShapeTarget $target): Graph {
			$graph = new Graph(uri: $target->shapeUrl);
			$graph->addResource($target->shapeUrl.'#Shape', 'rdf:type', 'http://www.w3.org/ns/shacl#NodeShape');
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
		$urls = $this->createMock(type: IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn(self::URL);

		return new ShapesController(
			request: $this->request,
			services: new ShapesControllerServices(
				catalog: new SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->createMock(type: MagicMapperInterface::class)),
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

		$this->assertInstanceOf(expected: DataDisplayResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$headers = self::headersOf(response: $response);
		$this->assertSame(expected: 'text/turtle', actual: $headers['Content-Type']);
		$this->assertSame(expected: 'Accept', actual: $headers['Vary']);
		$this->assertSame(expected: 'public, max-age=3600', actual: $headers['Cache-Control']);
		$this->assertMatchesRegularExpression(pattern: '/^"[0-9a-f]{32}"$/', string: $headers['ETag']);
		// EasyRdf's prefix table is process-wide: once another test has registered "sh", Turtle writes sh:NodeShape.
		$this->assertMatchesRegularExpression(pattern: '~(<http://www\.w3\.org/ns/shacl#NodeShape>|sh:NodeShape)~', string: $response->getData());
		$this->assertStringContainsString(needle: '<'.self::URL.'#Shape>', haystack: $response->getData());
	}//end testAPublishedSchemaDereferencesAsTurtleForAnAnonymousCaller()

	public function testLinkHeaderAndDereference(): void {
		$this->anonymous(published: true);
		$this->params = ['register' => 'personen', 'schema' => 'persoon'];
		$urls         = $this->createMock(type: IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route, array $parameters): string => '/index.php/apps/openregister/api/shapes/'.$parameters['register'].'/'.$parameters['schema']
		);
		$objectRead = (new ShapesGraphLinkMiddleware(request: $this->request, urls: $urls))
			->afterController($this->createPartialMock(type: ObjectsController::class, methods: []), 'show', new DataResponse(['id' => 'abc']));

		$link = self::headersOf(response: $objectRead)['Link'];
		$this->assertMatchesRegularExpression(pattern: '~^<([^>]+)>; rel="http://www\\.w3\\.org/ns/shacl\\#shapesGraph"$~', string: $link);
		preg_match('~/api/shapes/([^/>]+)/([^/>]+)>~', $link, $target);
		$this->params = [];
		$shapes       = $this->controller()->show($target[1], $target[2]);

		$this->assertSame(expected: Http::STATUS_OK, actual: $shapes->getStatus());
		$this->assertSame(expected: 'text/turtle', actual: self::headersOf(response: $shapes)['Content-Type']);
	}//end testLinkHeaderAndDereference()

	public function testUnpublishedIs404ForAnonymous(): void {
		$this->anonymous(published: false);

		$response = $this->controller()->show('personen', 'persoon');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
	}//end testUnpublishedIs404ForAnonymous()

	public function testASignedInCallerSeesAnUnpublishedSchemaPrivately(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(type: IUser::class));
		$this->permissions->expects($this->never())->method('hasPermission');

		$response = $this->controller()->show('personen', 'persoon');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'private, max-age=3600', actual: self::headersOf(response: $response)['Cache-Control']);
	}//end testASignedInCallerSeesAnUnpublishedSchemaPrivately()

	public function testJsonLdIsServedByFormatOrAccept(): void {
		$this->anonymous(published: true);
		$turtleEtag = self::headersOf(response: $this->controller()->show('personen', 'persoon'))['ETag'];

		$this->params = ['_format' => 'jsonld'];
		$byFormat     = $this->controller()->show('personen', 'persoon');
		$this->params  = [];
		$this->headers = ['Accept' => 'application/ld+json, text/turtle;q=0.5'];
		$byAccept      = $this->controller()->show('personen', 'persoon');

		foreach ([$byFormat, $byAccept] as $response) {
			$headers = self::headersOf(response: $response);
			$this->assertSame(expected: 'application/ld+json', actual: $headers['Content-Type']);
			$this->assertNotSame(expected: $turtleEtag, actual: $headers['ETag'], message: 'each serialisation has its own ETag');
			$decoded = json_decode($response->getData(), true);
			$this->assertIsArray(actual: $decoded);
			$this->assertStringContainsString(needle: 'http://www.w3.org/ns/shacl#NodeShape', haystack: $response->getData());
		}
	}//end testJsonLdIsServedByFormatOrAccept()

	public function testAMatchingEtagAnswers304WithoutGenerating(): void {
		$this->anonymous(published: true);
		$etag = self::headersOf(response: $this->controller()->show('personen', 'persoon'))['ETag'];

		$this->headers = ['If-None-Match' => $etag];
		$response      = $this->controller()->show('personen', 'persoon');

		$this->assertSame(expected: Http::STATUS_NOT_MODIFIED, actual: $response->getStatus());
		$this->assertSame(expected: $etag, actual: self::headersOf(response: $response)['ETag']);
		$this->assertSame(expected: 'Accept', actual: self::headersOf(response: $response)['Vary']);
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
		$this->schemaMapper = $this->createMock(type: SchemaMapper::class);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->userSession->method('getUser')->willReturn($this->createMock(type: IUser::class));
		$this->permissions->method('hasPermission')->willReturn($mayRead);

		return $this->controller();
	}//end sliceController()

	public function testASliceDownloadsAsStoredTurtle(): void {
		$response = $this->sliceController(schema: $this->schemaWithSlice(), mayRead: true)->slice(1, 'slice-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: self::SLICE_TURTLE, actual: $response->getData());
		$headers = self::headersOf(response: $response);
		$this->assertSame(expected: 'text/turtle', actual: $headers['Content-Type']);
		$this->assertSame(expected: 'attachment; filename="slice-1.ttl"', actual: $headers['Content-Disposition']);
	}//end testASliceDownloadsAsStoredTurtle()

	public function testASliceIsWrittenAsJsonLdOnRequest(): void {
		$this->params = ['_format' => 'jsonld'];

		$response = $this->sliceController(schema: $this->schemaWithSlice(), mayRead: true)->slice(1, 'slice-1');

		$this->assertSame(expected: 'application/ld+json', actual: self::headersOf(response: $response)['Content-Type']);
		$decoded = json_decode($response->getData(), true);
		$this->assertIsArray(actual: $decoded);
		$this->assertStringContainsString(needle: 'https://data.example/shapes#Adres', haystack: $response->getData());
		$this->assertStringContainsString(needle: 'https://data.example/def/Adres', haystack: $response->getData());
	}//end testASliceIsWrittenAsJsonLdOnRequest()

	public function testAnUnknownSliceOrAnUnreadableSchemaIs404(): void {
		$this->assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->sliceController(schema: $this->schemaWithSlice(), mayRead: true)->slice(1, 'missing')->getStatus()
		);

		$this->setUp();
		$this->assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->sliceController(schema: $this->schemaWithSlice(), mayRead: false)->slice(1, 'slice-1')->getStatus()
		);
	}//end testAnUnknownSliceOrAnUnreadableSchemaIs404()

	public function testAnUnknownRegisterIs404(): void {
		$this->anonymous(published: true);
		$registers = $this->createMock(type: RegisterMapper::class);
		$registers->method('find')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('gone'));
		$this->registerMapper = $registers;

		$response = $this->controller()->show('nope', 'persoon');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
	}//end testAnUnknownRegisterIs404()
}//end class
