<?php

/**
 * Unit tests for ObjectSearchResultFormatter.
 *
 * Covers icon precedence, subline composition, and excerpt slicing — the
 * per-result formatting logic extracted from ObjectsProvider::search().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCA\OpenRegister\Tests\Support\RealObjectEntity;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Dto\DeepLinkRegistration;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter;
use OCA\OpenRegister\Service\Reference\ObjectPreviewSources;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Search\SearchResultEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ObjectSearchResultFormatter.
 */
#[CoversClass(\OCA\OpenRegister\Service\Search\ObjectSearchResultFormatter::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\MdiIconRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeepLinkRegistration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Reference\ObjectPreviewSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\ObjectSearchHit::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchHitExcerpt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchHitLinks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Search\SearchHitLanguage::class)]
class ObjectSearchResultFormatterTest extends TestCase {

	/**
	 * The formatter under test.
	 *
	 * @var ObjectSearchResultFormatter
	 */
	private ObjectSearchResultFormatter $formatter;

	/**
	 * Mock URL generator.
	 *
	 * @var IURLGenerator&MockObject
	 */
	private IURLGenerator $urlGenerator;

	/**
	 * Mock deep link registry.
	 *
	 * @var DeepLinkRegistryService&MockObject
	 */
	private DeepLinkRegistryService $deepLinkRegistry;

	/**
	 * Mock schema mapper (backs the shared preview formatter's icon lookup).
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper $schemaMapper;

	/**
	 * Every route the URL generator was asked for, with its parameters.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $routes = [];

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->urlGenerator->method('getAbsoluteURL')->willReturnCallback(fn (string $url) => 'https://cloud.example.com' . ($url === '/' ? '/' : $url));
		$this->urlGenerator->method('linkToRoute')->willReturnCallback(function (string $route, array $params) {
			$this->routes[] = [$route, $params];
			if ($route === 'openregister.icon.mdi') {
				return '/apps/openregister/api/icon/mdi/' . $params['name'];
			}

			return '/objects/' . ($params['id'] ?? '');
		});

		$this->deepLinkRegistry = $this->createMock(DeepLinkRegistryService::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text) => $text);

		$objectService = $this->createMock(ObjectService::class);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$logger = $this->createMock(LoggerInterface::class);

		$previewFormatter = new ObjectPreviewFormatter(
			$this->urlGenerator,
			$l10n,
			new ObjectPreviewSources(
				container: new OneServiceContainer(ObjectOperationsInterface::class, $objectService),
				deepLinkRegistry: $this->deepLinkRegistry,
				schemaMapper: $this->schemaMapper,
				registerMapper: $registerMapper
			),
			$logger
		);

		$this->formatter = new ObjectSearchResultFormatter(
			new \OCA\OpenRegister\Service\Search\SearchHitLinks($this->urlGenerator, $this->deepLinkRegistry, new \OCA\OpenRegister\Service\Search\SearchHitExcerpt()),
			$previewFormatter
		);
	}//end setUp()

	// --- Icon precedence -----------------------------------------------------

	/**
	 * Test format() prefers the schema's own MDI icon as the thumbnail.
	 *
	 * @return void
	 */
	public function testFormatPrefersSchemaMdiIconAsThumbnail(): void {
		$schema = new Schema();
		$schema->setIcon('Dog');
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entry = $this->formatter->format(['title' => 'Rex', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]], null);
		$serialised = $entry->jsonSerialize();

		$this->assertSame('/apps/openregister/api/icon/mdi/Dog', $serialised['thumbnailUrl']);
		$this->assertSame('icon-openregister', $serialised['icon']);
		$this->assertFalse($serialised['rounded']);
	}//end testFormatPrefersSchemaMdiIconAsThumbnail()

	/**
	 * Test format() falls back to the deep-link icon with rounded=true when
	 * the schema has no MDI icon and an owning app is claimed.
	 *
	 * @return void
	 */
	public function testFormatFallsBackToDeepLinkIconWhenNoSchemaIcon(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn('icon-pipelinq');
		$this->deepLinkRegistry->method('resolve')->willReturn(new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'pipelinq', registerSlug: 'r', schemaSlug: 's', urlTemplate: '', displayName: 'Pipelinq'));

		$entry = $this->formatter->format(['title' => 'Acme', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]], null);
		$serialised = $entry->jsonSerialize();

		$this->assertSame('', $serialised['thumbnailUrl']);
		$this->assertSame('icon-pipelinq', $serialised['icon']);
		$this->assertTrue($serialised['rounded']);
	}//end testFormatFallsBackToDeepLinkIconWhenNoSchemaIcon()

	/**
	 * Test format() falls back to the generic icon, not rounded, when
	 * neither a schema icon nor a claimed app exists.
	 *
	 * @return void
	 */
	public function testFormatFallsBackToGenericIconWhenUnclaimed(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entry = $this->formatter->format(['title' => 'Audit', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 5]], null);
		$serialised = $entry->jsonSerialize();

		$this->assertSame('icon-openregister', $serialised['icon']);
		$this->assertFalse($serialised['rounded']);
	}//end testFormatFallsBackToGenericIconWhenUnclaimed()

	/**
	 * Without a registered deep link a hit links to OpenRegister's own object page.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#scenario-search-result-without-registered-deep-link
	 *
	 * @return void
	 */
	public function testWithoutARegisteredDeepLinkTheHitLinksToTheObjectPage(): void {
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entry = $this->formatter->format(['title' => 'Audit', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 5]], null);

		$this->assertSame('/objects/u1', $entry->jsonSerialize()['resourceUrl']);
		$this->assertContains(['openregister.ui.objectDetail', ['register' => 1, 'schema' => 5, 'id' => 'u1']], $this->routes);
	}//end testWithoutARegisteredDeepLinkTheHitLinksToTheObjectPage()

	// --- ObjectEntity normalisation -------------------------------------------

	/**
	 * Test format() accepts an ObjectEntity directly, normalising it via
	 * jsonSerialize() internally.
	 *
	 * @return void
	 */
	public function testFormatNormalisesObjectEntity(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entity = RealObjectEntity::fromSerialised([
			'title' => 'Entity Object',
			'@self' => ['id' => 'uuid-456', 'register' => 1, 'schema' => 2],
		]);

		$entry = $this->formatter->format($entity, null);
		$this->assertSame('Entity Object', $entry->jsonSerialize()['title']);
	}//end testFormatNormalisesObjectEntity()

	// --- Subline composition --------------------------------------------------

	/**
	 * Test the subline is `{Owner} · {Register} · {Schema}` for a claimed pair.
	 *
	 * @return void
	 */
	public function testSublineStartsWithOwnerLabel(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'pipelinq', registerSlug: 'r', schemaSlug: 's', urlTemplate: '', displayName: 'Pipelinq'));

		$entry = $this->formatter->format(['title' => 'Acme', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]], null);
		$this->assertStringStartsWith('Pipelinq · ', $entry->jsonSerialize()['subline']);
	}//end testSublineStartsWithOwnerLabel()

	/**
	 * Test the subline falls back to "Open Register" for an unclaimed pair.
	 *
	 * @return void
	 */
	public function testSublineFallsBackToOpenRegisterLabel(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entry = $this->formatter->format(['title' => 'Audit', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 5]], null);
		$this->assertStringStartsWith('Open Register · ', $entry->jsonSerialize()['subline']);
	}//end testSublineFallsBackToOpenRegisterLabel()

	// --- Excerpt slicing -------------------------------------------------------

	/**
	 * Test the excerpt is built around the matched term.
	 *
	 * @return void
	 */
	public function testExcerptAroundMatchedTerm(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entry = $this->formatter->format([
			'title' => 'Obj',
			'notes' => 'afspraak met mevrouw Jansen over de vergunning',
			'@self' => ['id' => 'e1', 'register' => 1, 'schema' => 2],
		], 'Jansen');

		$this->assertStringContainsString('Jansen', $entry->jsonSerialize()['subline']);
	}//end testExcerptAroundMatchedTerm()

	/**
	 * Test the excerpt falls back to summary when the term is not found in
	 * any string field (e.g. a numeric match).
	 *
	 * @return void
	 */
	public function testExcerptFallsBackToSummaryWhenTermNotInString(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entry = $this->formatter->format([
			'title' => 'Obj',
			'amount' => 42,
			'summary' => 'Kapvergunning eik Kerkstraat',
			'@self' => ['id' => 'e2', 'register' => 1, 'schema' => 2],
		], '42');

		$this->assertStringEndsWith('Kapvergunning eik Kerkstraat', $entry->jsonSerialize()['subline']);
	}//end testExcerptFallsBackToSummaryWhenTermNotInString()

	/**
	 * Test the excerpt slicer is multibyte-safe and ellipsises truncated edges.
	 *
	 * @return void
	 */
	public function testExcerptIsMultibyteSafe(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entry = $this->formatter->format([
			'title' => 'Obj',
			'notes' => str_repeat('é', 80) . ' bezoek aan het café in de buurt ' . str_repeat('ü', 80),
			'@self' => ['id' => 'e3', 'register' => 1, 'schema' => 2],
		], 'café');

		$subline = $entry->jsonSerialize()['subline'];
		$this->assertStringContainsString('café', $subline);
		$this->assertStringContainsString('…', $subline);
	}//end testExcerptIsMultibyteSafe()

	/**
	 * The excerpt comes from the object's own properties, not from anything
	 * the pipeline attached to the row.
	 *
	 * Content search brings in objects whose ATTACHED FILE text matches. A
	 * chunk carries the text of a whole file, which can hold values the reader
	 * is redacted out of on the object. If an excerpt were ever drawn from
	 * such an attached key, the object would stay correctly filtered while the
	 * line under it leaked, and the redaction would look like it worked.
	 *
	 * @return void
	 */
	public function testExcerptIgnoresKeysAttachedToTheRowRatherThanDeclaredBySchema(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entry = $this->formatter->format([
			'title' => 'Obj',
			'summary' => 'Kapvergunning eik Kerkstraat',
			'_fileText' => 'uit de bijlage: vergunning geweigerd wegens BSN 000000000',
			'@self' => ['id' => 'e4', 'register' => 1, 'schema' => 2],
		], 'geweigerd');

		$subline = $entry->jsonSerialize()['subline'];

		$this->assertStringNotContainsString('BSN 000000000', $subline);
		$this->assertStringNotContainsString('uit de bijlage', $subline);
		$this->assertStringEndsWith('Kapvergunning eik Kerkstraat', $subline);
	}//end testExcerptIgnoresKeysAttachedToTheRowRatherThanDeclaredBySchema()

	// --- Deep link URL / title -------------------------------------------------

	/**
	 * Test format() prefers the deep-link URL over the OpenRegister fallback.
	 *
	 * @return void
	 */
	public function testFormatPrefersDeepLinkUrl(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn('/apps/pipelinq/#/clients/u1');
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entry = $this->formatter->format(['title' => 'Acme', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]], null);
		$this->assertSame('/apps/pipelinq/#/clients/u1', $entry->jsonSerialize()['resourceUrl']);
	}//end testFormatPrefersDeepLinkUrl()

	/**
	 * A deep-link template may name an object property (`{case}`): the
	 * formatter hands the object's top-level scalar properties to the
	 * registry, URL-encoded, with the metadata winning on a clash.
	 *
	 * @return void
	 */
	public function testDeepLinkDataCarriesTheObjectsOwnScalarProperties(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->deepLinkRegistry->expects($this->once())
			->method('resolveUrl')
			->with(
				1,
				2,
				$this->callback(
					function (array $data): bool {
						$this->assertSame('c-42', $data['case'] ?? null);
						$this->assertSame('a%2Fb%3Fx%3D1', $data['ref'] ?? null, 'a property value is URL-encoded');
						$this->assertSame('u1', $data['uuid'], 'metadata wins over a property of the same name');
						$this->assertSame(2, $data['schema']);
						$this->assertArrayNotHasKey('tags', $data, 'a non-scalar property is not a link value');

						return true;
					}
				)
			)
			->willReturn('/apps/dossiq/cases/c-42');

		$entry = $this->formatter->format(
			[
				'title' => 'Zaak 42',
				'case' => 'c-42',
				'ref' => 'a/b?x=1',
				'uuid' => 'spoofed',
				'schema' => 'spoofed',
				'tags' => ['a'],
				'@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2],
			],
			null
		);
		$this->assertSame('/apps/dossiq/cases/c-42', $entry->jsonSerialize()['resourceUrl']);
	}//end testDeepLinkDataCarriesTheObjectsOwnScalarProperties()

	/**
	 * Test format() title fallback chain: title -> @self.name -> uuid.
	 *
	 * @return void
	 */
	public function testFormatTitleFallsBackToUuid(): void {
		$schema = new Schema();
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);

		$entry = $this->formatter->format(['@self' => ['id' => 'uuid-fallback', 'register' => 1, 'schema' => 2]], null);
		$this->assertSame('uuid-fallback', $entry->jsonSerialize()['title']);
	}//end testFormatTitleFallsBackToUuid()

	/**
	 * Point the mocks at a deep link and capture the object data the
	 * formatter hands the registry.
	 *
	 * @param string            $resolved What the registry answers.
	 * @param array<mixed>|null $captured Receives the object data.
	 *
	 * @return void
	 */
	private function captureDeepLinkData(string $resolved, ?array &$captured): void {
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'dossiq', registerSlug: 'r', schemaSlug: 's', urlTemplate: '', displayName: 'Dossiq'));
		$this->deepLinkRegistry->method('resolveUrl')->willReturnCallback(
			function (int $registerId, int $schemaId, array $objectData) use ($resolved, &$captured): string {
				$captured = $objectData;
				return $resolved;
			}
		);
	}//end captureDeepLinkData()

	/**
	 * A case-owned record links to its case: the template names an own
	 * property (`{case}`), so the formatter hands the registry the object's
	 * own scalar properties, not only `@self`.
	 *
	 * @return void
	 */
	public function testADeepLinkTemplateCanNameAnOwnProperty(): void {
		$captured = null;
		$this->captureDeepLinkData('/apps/dossiq/cases/c-1', $captured);

		$entry = $this->formatter->format(
			['title' => 'Besluit', 'case' => 'c-1', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]],
			null
		);

		$this->assertSame('c-1', $captured['case']);
		$this->assertSame('u1', $captured['uuid']);
		$this->assertSame('/apps/dossiq/cases/c-1', $entry->jsonSerialize()['resourceUrl']);
	}//end testADeepLinkTemplateCanNameAnOwnProperty()

	/**
	 * An own property named like a metadata key does not hijack it: `@self`
	 * and the resolved uuid, register and schema win.
	 *
	 * @return void
	 */
	public function testMetadataWinsOverAnOwnPropertyOfTheSameName(): void {
		$captured = null;
		$this->captureDeepLinkData('/apps/dossiq/x', $captured);

		$this->formatter->format(
			['uuid' => 'spoofed', 'schema' => 'spoofed', 'owner' => 'spoofed', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2, 'owner' => 'alice']],
			null
		);

		$this->assertSame('u1', $captured['uuid']);
		$this->assertSame(2, $captured['schema']);
		$this->assertSame('alice', $captured['owner']);
	}//end testMetadataWinsOverAnOwnPropertyOfTheSameName()

	/**
	 * Own property values are URL-encoded before they go into a path, and
	 * `_`-prefixed (attached, not declared) and non-scalar keys are not
	 * passed at all.
	 *
	 * @return void
	 */
	public function testOwnPropertiesAreEncodedAndOnlyDeclaredScalarsPass(): void {
		$captured = null;
		$this->captureDeepLinkData('/apps/dossiq/x', $captured);

		$this->formatter->format(
			['case' => '../settings', '_chunk' => 'file text', 'tags' => ['a'], '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]],
			null
		);

		$this->assertSame('..%2Fsettings', $captured['case']);
		$this->assertArrayNotHasKey('_chunk', $captured);
		$this->assertArrayNotHasKey('tags', $captured);
	}//end testOwnPropertiesAreEncodedAndOnlyDeclaredScalarsPass()

	/**
	 * A template whose placeholder the object cannot fill (its `case` is
	 * empty) does not produce a link with a literal `{case}` in it: the hit
	 * opens OpenRegister's own page instead.
	 *
	 * @return void
	 */
	public function testAnUnfilledPlaceholderFallsBackToTheOpenRegisterRoute(): void {
		$captured = null;
		$this->captureDeepLinkData('/apps/dossiq/cases/{case}', $captured);

		$entry = $this->formatter->format(['title' => 'Losse notitie', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]], null);

		$this->assertSame('/objects/u1', $entry->jsonSerialize()['resourceUrl']);
	}//end testAnUnfilledPlaceholderFallsBackToTheOpenRegisterRoute()

	/**
	 * An own property that is empty (or blank, or a boolean) must leave its
	 * placeholder unfilled: the registry would otherwise fill `{case}` with
	 * nothing and return `/apps/dossiq/cases/`, a broken link with no brace
	 * left to catch it. The registry's real substitution runs here.
	 *
	 *
	 * @param mixed $value The own property's value.
	 *
	 * @return void
	 */
	#[DataProvider('emptyOwnValues')]
	public function testAnEmptyOwnPropertyFallsBackToTheOpenRegisterRoute(mixed $value): void {
		$registration = new DeepLinkRegistration(appId: 'dossiq', registerSlug: 'r', schemaSlug: 's', urlTemplate: '/apps/dossiq/cases/{case}');
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'dossiq', registerSlug: 'r', schemaSlug: 's', urlTemplate: '', displayName: 'Dossiq'));
		$this->deepLinkRegistry->method('resolveUrl')->willReturnCallback(
			static fn (int $registerId, int $schemaId, array $objectData): string => $registration->resolveUrl(objectData: $objectData)
		);

		$entry = $this->formatter->format(['title' => 'Losse notitie', 'case' => $value, '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]], null);

		$this->assertSame('/objects/u1', $entry->jsonSerialize()['resourceUrl']);
	}//end testAnEmptyOwnPropertyFallsBackToTheOpenRegisterRoute()

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function emptyOwnValues(): array {
		return [
			'empty string' => [''],
			'blank string' => ['   '],
			'false' => [false],
			'true' => [true],
		];
	}//end emptyOwnValues()
	// --- File routes (file-hits-open-in-their-app) -------------------------

	/**
	 * A file attached to an object opens the route its owning app registered for files.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function testFileUrlIsTheOwningAppsFileRoute(): void {
		$asked = [];
		$this->deepLinkRegistry->method('resolveFileUrl')->willReturnCallback(
			function (int $registerId, int $schemaId, array $fileData) use (&$asked): string {
				$asked[] = [$registerId, $schemaId, $fileData];
				return '/apps/filinq/my-documents?file='.$fileData['fileId'];
			}
		);

		$url = $this->formatter->fileUrl(owner: ['@self' => ['id' => 'dos-1', 'register' => 3, 'schema' => 12]], fileId: 70);

		$this->assertSame('/apps/filinq/my-documents?file=70', $url);
		$this->assertSame(
			[[3, 12, ['fileId' => 70, 'objectUuid' => 'dos-1', 'register' => 3, 'schema' => 12]]],
			$asked
		);
	}//end testFileUrlIsTheOwningAppsFileRoute()

	/**
	 * No route, an unfilled placeholder, a failing registry or an unknown file or object answer null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function testFileUrlIsNullWhenNoUsableRouteExists(): void {
		$routes = ['7' => null, '8' => '/apps/x/{folder}/{fileId}', '9' => 'throw'];
		$this->deepLinkRegistry->method('resolveFileUrl')->willReturnCallback(
			static function (int $registerId, int $schemaId, array $fileData) use ($routes): ?string {
				$route = $routes[(string) $fileData['fileId']];
				if ($route === 'throw') {
					throw new \RuntimeException('registry down');
				}

				return $route;
			}
		);
		$owner = ['@self' => ['id' => 'dos-1', 'register' => 3, 'schema' => 12]];

		$this->assertNull($this->formatter->fileUrl(owner: $owner, fileId: 7));
		$this->assertNull($this->formatter->fileUrl(owner: $owner, fileId: 8));
		$this->assertNull($this->formatter->fileUrl(owner: $owner, fileId: 9));
		$this->assertNull($this->formatter->fileUrl(owner: $owner, fileId: 0));
		$this->assertNull($this->formatter->fileUrl(owner: ['@self' => ['id' => 'dos-1']], fileId: 7));
	}//end testFileUrlIsNullWhenNoUsableRouteExists()
}//end class
