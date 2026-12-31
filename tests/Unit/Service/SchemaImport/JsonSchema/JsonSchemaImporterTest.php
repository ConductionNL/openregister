<?php

/**
 * Tests for the JSON Schema importer over recorded-shape DON fixtures.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\GithubTreeListing;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\JsonSchemaImporter;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\SchemaDocumentMapper;
use OCA\OpenRegister\Service\SchemaImport\OpenRegisterMapper;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\FetchedReferenceSource;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class JsonSchemaImporterTest extends TestCase {

	private const STATIC = 'https://static.developer.overheid.nl/schemas/';

	private const TREES = 'https://api.github.com/repos/developer-overheid-nl/don-static/git/trees/main?recursive=1';

	private const COMMIT = 'https://api.github.com/repos/developer-overheid-nl/don-static/commits/main';

	private ?string $boundSlug = null;

	/** @var array<string, string> */
	private array $bodies = [];

	/** @var array<int, string> URLs the published site answers 404 for. */
	private array $missing = [];

	private function fixture(string $name): string {
		return (string) file_get_contents(__DIR__ . '/../../../../fixtures/schema-import/' . $name);
	}

	private function don(): SchemaProvider {
		$provider = (new SchemaProviderPresets())->get('don');
		$this->assertNotNull($provider);
		return $provider;
	}

	private function importer(): JsonSchemaImporter {
		$this->bodies = [
			self::TREES => $this->fixture('don/trees.json'),
			self::COMMIT => $this->fixture('don/commit.json'),
			self::STATIC . 'don/api.json' => $this->fixture('don/api.json'),
		];
		$serve   = function (string $url): FetchedDocument {
			if (in_array($url, $this->missing, true) === true) {
				throw new SchemaFetchException(['errorCode' => 'reference_not_found', 'httpStatus' => 404, 'message' => 'not found', 'detail' => ['url' => $url]]);
			}

			if (isset($this->bodies[$url]) === false) {
				throw new SchemaFetchException(['errorCode' => 'provider_auth_failed', 'httpStatus' => 502, 'message' => 'rate limit', 'detail' => ['url' => $url]]);
			}
			return new FetchedDocument(['url' => $url, 'body' => $this->bodies[$url], 'contentType' => 'application/json', 'etag' => null, 'lastModified' => null, 'source' => 'live']);
		};
		$fetcher = $this->createMock(SchemaDocumentFetcher::class);
		$fetcher->method('get')->willReturnCallback(fn ($provider, string $url) => $serve($url));
		$fetcher->method('fetch')->willReturnCallback(fn ($provider, $options) => $serve($options->url));
		$guard   = new FetchUrlGuard(static function (string $url): void {
			if (str_contains($url, '127.0.0.1') === true) {
				throw new InvalidArgumentException('private');
			}
		});
		$bound   = new class ($this) implements BoundSchemaLookup {

			public function __construct(private readonly JsonSchemaImporterTest $test) {
			}

			public function slugForUpstreamUrl(string $url): ?string {
				return $this->test->slugFor($url);
			}
		};
		$mapper  = new SchemaDocumentMapper(new RefResolver(new RefUrl(), new RefHostPolicy($guard)), $bound, new FetchedReferenceSource($fetcher));
		return new JsonSchemaImporter($fetcher, $mapper, new GithubTreeListing($fetcher));
	}

	public function slugFor(string $url): ?string {
		return (str_ends_with($url, '/don/organisation') === true) ? $this->boundSlug : null;
	}

	public function testDonApiPreviewHasTwoReferencesAndRequiredFlags(): void {
		$result = $this->importer()->import(new SourceReference($this->don(), 'don/api.json'), ImportOptions::fromArray([]));

		$this->assertSame('API', $result->title);
		$this->assertSame(['id', 'title'], array_keys(array_filter($result->properties, static fn (array $p): bool => ($p['required'] ?? false) === true)));
		$this->assertCount(2, $result->references);
		$this->assertSame(['organisation', 'apilifecycle'], array_map(static fn (array $r): string => $r['ref'], $result->references));
		$this->assertSame('imported', $result->references[0]['suggested']);
		$this->assertSame(self::STATIC . 'don/organisation', $result->references[0]['resolvedUrl']);
	}

	public function testAnImportedPropertyKeepsItsExamples(): void {
		$importer = $this->importer();
		$this->bodies[self::STATIC . 'don/examples.json'] = (string) json_encode([
			'$id'        => self::STATIC . 'don/examples',
			'title'      => 'Examples',
			'type'       => 'object',
			'properties' => [
				'title' => ['type' => 'string', 'examples' => ['Basisregistratie Adressen', 'Haal Centraal BRP']],
				'plain' => ['type' => 'string'],
			],
		]);

		$result = $importer->import(new SourceReference($this->don(), 'don/examples.json'), ImportOptions::fromArray([]));

		$this->assertSame(['Basisregistratie Adressen', 'Haal Centraal BRP'], $result->properties['title']['examples'] ?? null);
		$this->assertArrayNotHasKey('examples', $result->properties['plain']);
	}

	public function testANestedRequiredListBecomesFlagsOnTheNamedChildren(): void {
		$importer = $this->importer();
		$this->bodies[self::STATIC . 'don/nested.json'] = (string) json_encode([
			'$id'        => self::STATIC . 'don/nested',
			'title'      => 'Nested',
			'type'       => 'object',
			'required'   => ['contact', 'servers'],
			'properties' => [
				'contact' => [
					'type'       => 'object',
					'required'   => ['email'],
					'properties' => ['email' => ['type' => 'string'], 'phone' => ['type' => 'string']],
				],
				'servers' => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'required'   => ['url'],
						'properties' => ['url' => ['type' => 'string'], 'note' => ['type' => 'string']],
					],
				],
			],
		]);

		$result = $importer->import(new SourceReference($this->don(), 'don/nested.json'), ImportOptions::fromArray([]));

		$contact = $result->properties['contact'];
		$this->assertTrue($contact['required']);
		$this->assertTrue($contact['properties']['email']['required']);
		$this->assertArrayNotHasKey('required', $contact['properties']['phone']);
		$servers = $result->properties['servers'];
		$this->assertTrue($servers['required']);
		$this->assertTrue($servers['items']['properties']['url']['required']);
		$this->assertArrayNotHasKey('required', $servers['items']['properties']['note']);
		$this->assertArrayNotHasKey('required', $servers['items']);
	}

	/**
	 * The preview endpoint's path: importer, mapper and cleaner, then the guard. A nested `required` list of the live
	 * document must reach the draft as flags on the named children.
	 */
	public function testALiveDocumentsNestedRequiredListSurvivesTheGuard(): void {
		$importer = $this->importer();
		$this->bodies[self::STATIC . 'don/Api.json'] = $this->fixture('don/live/api.json');
		$this->bodies[self::STATIC . 'don/Organisation.json'] = $this->fixture('don/live/organisation.json');

		$result  = $importer->import(new SourceReference($this->don(), 'don/Api.json'), ImportOptions::fromArray([]));
		$mapper  = new OpenRegisterMapper();
		$guarded = $mapper->guard($result->properties, $mapper->requiredNames($result->properties));

		$contact = $guarded->properties['contact']['properties'];
		foreach (['email', 'name', 'url'] as $name) {
			$this->assertTrue($contact[$name]['required'] ?? false, 'contact.' . $name);
		}

		$this->assertContains('contact', $guarded->required);
		$this->assertArrayNotHasKey('required', $guarded->properties['contact']);
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: array<int, string>, 3: array<int, string>}> The live document,
	 *     its file, the path to a nested object's properties and the names its `required` list holds.
	 */
	public static function liveNestedRequiredLists(): array {
		return [
			'Api.servers.items'     => ['api', 'don/Api.json', ['servers', 'items', 'properties'], ['url', 'description']],
			'Repository.publiccode' => ['repository', 'don/Repository.json', ['publiccode', 'properties'], ['publiccodeYmlVersion', 'name', 'url', 'platforms', 'developmentStatus', 'softwareType', 'description', 'legal', 'maintenance', 'localisation']],
		];
	}

	/**
	 * The other nested `required` lists of the live documents reach the guarded draft as flags on the named children too.
	 *
	 * @param string             $fixture The live fixture.
	 * @param string             $file    The file it is listed under.
	 * @param array<int, string> $path    The path to the nested object's properties.
	 * @param array<int, string> $names   The names its `required` list holds.
	 */
	#[DataProvider('liveNestedRequiredLists')]
	public function testALiveDocumentsOtherNestedRequiredListsSurviveTheGuard(string $fixture, string $file, array $path, array $names): void {
		$importer = $this->importer();
		$this->bodies[self::STATIC . $file] = $this->fixture('don/live/' . $fixture . '.json');
		$this->bodies[self::STATIC . 'don/Organisation.json'] = $this->fixture('don/live/organisation.json');
		$this->bodies[self::STATIC . 'don/ApiLifecycle.json'] = $this->fixture('don/live/apilifecycle.json');

		$result  = $importer->import(new SourceReference($this->don(), $file), ImportOptions::fromArray([]));
		$mapper  = new OpenRegisterMapper();
		$guarded = $mapper->guard($result->properties, $mapper->requiredNames($result->properties));

		$children = $guarded->properties;
		foreach ($path as $step) {
			$children = $children[$step];
		}

		foreach ($names as $name) {
			$this->assertTrue($children[$name]['required'] ?? false, implode('.', $path) . '.' . $name);
		}
	}

	public function testEveryDroppedKeywordIsListedWithItsPath(): void {
		$importer = $this->importer();
		$this->bodies[self::STATIC . 'don/dropped.json'] = (string) json_encode([
			'$id'        => self::STATIC . 'don/dropped',
			'title'      => 'Dropped',
			'type'       => 'object',
			'properties' => [
				'id'   => ['type' => 'string', 'readOnly' => true],
				'tags' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['label' => ['type' => 'string', 'deprecated' => true]]]],
				'kept' => ['type' => 'string'],
			],
		]);

		$result = $importer->import(new SourceReference($this->don(), 'don/dropped.json'), ImportOptions::fromArray([]));

		$this->assertArrayNotHasKey('readOnly', $result->properties['id']);
		$this->assertArrayNotHasKey('deprecated', $result->properties['tags']['items']['properties']['label']);
		$paths = array_column(array_filter($result->warnings, static fn (array $w): bool => ($w['code'] ?? '') === 'keyword_dropped'), 'path');
		$this->assertEqualsCanonicalizing(['properties.id.readOnly', 'properties.tags.items.properties.label.deprecated'], $paths);
	}

	public function testARemoteAllOfParentIsMergedIntoTheSchema(): void {
		$importer = $this->importer();
		$this->bodies[self::STATIC . 'adr/ProblemDetails.schema.json'] = (string) json_encode([
			'type'       => 'object',
			'required'   => ['title'],
			'properties' => ['type' => ['type' => 'string'], 'title' => ['type' => 'string'], 'status' => ['type' => 'integer']],
		]);
		$this->bodies[self::STATIC . 'don/bad-request.json'] = (string) json_encode([
			'$id'        => self::STATIC . 'don/bad-request',
			'title'      => 'Bad request',
			'type'       => 'object',
			'allOf'      => [['$ref' => '../adr/ProblemDetails.schema.json']],
			'properties' => ['invalidParams' => ['type' => 'array', 'items' => ['type' => 'string']]],
		]);

		$result = $importer->import(new SourceReference($this->don(), 'don/bad-request.json'), ImportOptions::fromArray([]));

		$this->assertSame(['invalidParams', 'type', 'title', 'status'], array_keys($result->properties));
		$this->assertTrue($result->properties['title']['required']);
		$this->assertSame([], array_filter($result->warnings, static fn (array $w): bool => str_contains((string) ($w['message'] ?? ''), 'allOf member')));

		$parents = array_values(array_filter($result->references, static fn (array $r): bool => ($r['kind'] ?? '') === 'allOf'));
		$this->assertCount(1, $parents);
		$this->assertSame('imported', $parents[0]['suggested']);
		$this->assertSame(self::STATIC . 'adr/ProblemDetails.schema.json', $parents[0]['resolvedUrl']);
		$this->assertSame(['type', 'title', 'status'], $parents[0]['inherited']);
	}

	public function testAPropertyTheChildDeclaresItselfIsNotListedAsInherited(): void {
		$importer = $this->importer();
		$this->bodies[self::STATIC . 'adr/Base.schema.json'] = (string) json_encode([
			'type'       => 'object',
			'properties' => ['type' => ['type' => 'string'], 'title' => ['type' => 'string']],
		]);
		$this->bodies[self::STATIC . 'don/child.json'] = (string) json_encode([
			'$id'        => self::STATIC . 'don/child',
			'title'      => 'Child',
			'type'       => 'object',
			'allOf'      => [['$ref' => '../adr/Base.schema.json']],
			'properties' => ['title' => ['type' => 'string', 'maxLength' => 5]],
		]);

		$result  = $importer->import(new SourceReference($this->don(), 'don/child.json'), ImportOptions::fromArray([]));
		$parents = array_values(array_filter($result->references, static fn (array $r): bool => ($r['kind'] ?? '') === 'allOf'));

		$this->assertSame(['type'], $parents[0]['inherited']);
		$this->assertSame(5, $result->properties['title']['maxLength']);
	}

	public function testALocalMemberWithARemoteParentRecordsOnlyTheParentsOwnProperties(): void {
		$importer = $this->importer();
		$this->bodies[self::STATIC . 'adr/Base.schema.json'] = (string) json_encode([
			'type'       => 'object',
			'properties' => ['type' => ['type' => 'string']],
		]);
		$this->bodies[self::STATIC . 'don/nested.json'] = (string) json_encode([
			'$id'        => self::STATIC . 'don/nested',
			'title'      => 'Nested',
			'type'       => 'object',
			'allOf'      => [['$ref' => '#/$defs/Mid']],
			'$defs'      => ['Mid' => [
				'allOf'      => [['$ref' => '../adr/Base.schema.json']],
				'properties' => ['localOnly' => ['type' => 'string']],
			]],
			'properties' => ['own' => ['type' => 'string']],
		]);

		$result  = $importer->import(new SourceReference($this->don(), 'don/nested.json'), ImportOptions::fromArray([]));
		$parents = array_values(array_filter($result->references, static fn (array $r): bool => ($r['kind'] ?? '') === 'allOf'));

		$this->assertSame(['type'], $parents[0]['inherited']);
		$this->assertArrayHasKey('localOnly', $result->properties);
	}

	public function testARemoteAllOfParentOnAnUnlistedHostIsLeftOutWithANotice(): void {
		$importer = $this->importer();
		$this->bodies[self::STATIC . 'don/outside.json'] = (string) json_encode([
			'$id'        => self::STATIC . 'don/outside',
			'title'      => 'Outside',
			'type'       => 'object',
			'allOf'      => [['$ref' => 'https://127.0.0.1/parent.json']],
			'properties' => ['own' => ['type' => 'string']],
		]);

		$result = $importer->import(new SourceReference($this->don(), 'don/outside.json'), ImportOptions::fromArray([]));

		$this->assertSame(['own'], array_keys($result->properties));
		$this->assertNotEmpty(array_filter($result->warnings, static fn (array $w): bool => str_contains((string) ($w['message'] ?? ''), 'allOf member')));
	}

	public function testAFileTheSiteLacksIsReadFromTheRepositoryAtTheListedCommit(): void {
		$importer = $this->importer();
		$raw      = 'https://raw.githubusercontent.com/developer-overheid-nl/don-static/abcdef0123456789abcdef0123456789abcdef01/assets/schemas/don/agenda.json';
		$this->missing[] = self::STATIC . 'don/agenda.json';
		$this->bodies[$raw] = (string) json_encode([
			'$id'        => self::STATIC . 'don/agenda',
			'title'      => 'Agenda',
			'type'       => 'object',
			'properties' => ['name' => ['type' => 'string']],
		]);

		$result = $importer->import(new SourceReference($this->don(), 'don/agenda.json'), ImportOptions::fromArray([]));

		$this->assertSame(['name'], array_keys($result->properties));
		$this->assertSame(self::STATIC . 'don/agenda', $result->importSource['upstream']['url']);
		$notices = array_column(array_filter($result->warnings, static fn (array $w): bool => ($w['code'] ?? '') === 'served_from_repository'), 'message');
		$this->assertSame(['served from the repository, not yet published on the static site'], $notices);
	}

	public function testAFileMissingEverywhereStillSurfacesTheNotFoundError(): void {
		$importer = $this->importer();
		$this->missing[] = self::STATIC . 'don/gone.json';
		$this->missing[] = 'https://raw.githubusercontent.com/developer-overheid-nl/don-static/abcdef0123456789abcdef0123456789abcdef01/assets/schemas/don/gone.json';

		$this->expectException(SchemaFetchException::class);
		$importer->import(new SourceReference($this->don(), 'don/gone.json'), ImportOptions::fromArray([]));
	}

	/**
	 * @return array<string, array{0: string, 1: string}> The published DON schemas as recorded, with the file they are listed under.
	 */
	public static function publishedSchemas(): array {
		return [
			'api'             => ['api', 'don/Api.json'],
			'repository'      => ['repository', 'don/Repository.json'],
			'problem details' => ['problemdetailsbadrequest', 'don/ProblemDetailsBadRequest.json'],
			'agenda event'    => ['agendaevent', 'don/AgendaEvent.json'],
			'organisation'    => ['organisation', 'don/Organisation.json'],
			'api lifecycle'   => ['apilifecycle', 'don/ApiLifecycle.json'],
		];
	}

	/**
	 * Every keyword of a published schema is either in the mapped result or in the drop report: nothing is lost silently.
	 */
	#[DataProvider('publishedSchemas')]
	public function testAPublishedSchemaLosesNothingSilently(string $fixture, string $file): void {
		$importer = $this->importer();
		$this->bodies[self::STATIC . $file] = $this->fixture('don/live/' . $fixture . '.json');
		$this->bodies[self::STATIC . 'adr/2.2/problemdetails'] = $this->fixture('don/live/problemdetails.json');
		$source = (array) json_decode($this->fixture('don/live/' . $fixture . '.json'), true);

		$result = $importer->import(new SourceReference($this->don(), $file), ImportOptions::fromArray([]));

		$listed = array_column(array_filter($result->warnings, static fn (array $w): bool => ($w['code'] ?? '') === 'keyword_dropped'), 'path');
		$lost   = $this->lostKeywords(source: (array) ($source['properties'] ?? []), mapped: $result->properties, path: 'properties', listed: $listed);
		$this->assertSame([], $lost, 'keywords neither mapped nor in the drop report');
		$this->assertSame([], array_filter($result->warnings, static fn (array $w): bool => str_contains((string) ($w['message'] ?? ''), 'could not be merged')));
	}

	/**
	 * @param array<string, mixed> $source The source properties.
	 * @param array<string, mixed> $mapped The mapped properties.
	 * @param string               $path   The path of both.
	 * @param array<int, string>   $listed The paths in the drop report.
	 *
	 * @return array<int, string> The paths of source keywords that are neither mapped nor listed.
	 */
	private function lostKeywords(array $source, array $mapped, string $path, array $listed): array {
		$lost = [];
		foreach ($source as $name => $definition) {
			$at = $path . '.' . $name;
			foreach ((array) $definition as $keyword => $value) {
				if (in_array($at . '.' . $keyword, $listed, true) === true || $keyword === 'required' || $keyword === '$ref') {
					continue;
				}

				if (array_key_exists($keyword, (array) ($mapped[$name] ?? [])) === false) {
					$lost[] = $at . '.' . $keyword;
				}
			}

			$items = (array) (((array) $definition)['items'] ?? []);
			$inner = ['items' => $items] + ['properties' => (array) ($items['properties'] ?? [])];
			$lost  = array_merge(
				$lost,
				$this->lostKeywords(source: $inner['properties'], mapped: (array) ($mapped[$name]['items']['properties'] ?? []), path: $at . '.items.properties', listed: $listed),
				$this->lostKeywords(source: (array) (((array) $definition)['properties'] ?? []), mapped: (array) ($mapped[$name]['properties'] ?? []), path: $at . '.properties', listed: $listed)
			);
		}

		return $lost;
	}

	public function testOrganisationIsBoundWhenALocalSchemaExists(): void {
		$this->boundSlug = 'don-organisation';
		$result          = $this->importer()->import(new SourceReference($this->don(), 'don/api.json'), ImportOptions::fromArray([]));

		$this->assertSame('bound', $result->references[0]['suggested']);
		$this->assertSame('don-organisation', $result->references[0]['boundTo']);
		$this->assertSame('imported', $result->references[1]['suggested']);
	}

	public function testProvenanceUsesTheRewrittenIdAndTheCommit(): void {
		$result = $this->importer()->import(new SourceReference($this->don(), 'don/api.json'), ImportOptions::fromArray([]));

		$this->assertSame('json-schema', $result->importSource['dialect']);
		$this->assertSame(self::STATIC . 'don/api', $result->importSource['upstream']['url']);
		$this->assertSame('2026-12-20 abcdef0', $result->importSource['upstream']['version']);
		$this->assertSame($this->don()->license, $result->license);
	}

	public function testTheGuardStillSeesTheUnionTypeSoItCanWarn(): void {
		$result  = $this->importer()->import(new SourceReference($this->don(), 'don/api.json'), ImportOptions::fromArray([]));
		$guarded = (new OpenRegisterMapper())->guard($result->properties);

		$this->assertSame('string', $guarded->properties['description']['type']);
		$this->assertContains(OpenRegisterMapper::NULLABLE_WARNING, array_column($guarded->warnings, 'message'));
	}

	public function testTreeBrowseListsFoldersThenFilesAndSearches(): void {
		$importer = $this->importer();

		$top = $importer->browse($this->don(), BrowseQuery::fromArray([]));
		$this->assertSame(['adr', 'don'], array_column($top->items, 'label'));
		$this->assertSame('folder', $top->items[0]['kind']);

		$inFolder = $importer->browse($this->don(), BrowseQuery::fromArray(['path' => 'don']));
		$this->assertSame(['api', 'apilifecycle', 'organisation'], array_column($inFolder->items, 'label'));
		$this->assertSame('don/api.json', $inFolder->items[0]['id']);

		$found = $importer->browse($this->don(), BrowseQuery::fromArray(['q' => 'problem']));
		$this->assertSame(['adr/2.2/problemdetails.schema.json'], array_column($found->items, 'id'));
		$this->assertSame('problemdetails', $found->items[0]['label']);
		$this->assertSame('2026-12-20 abcdef0', $found->upstreamVersion->version);
	}

	public function testTheDonFoldersCarryTheirPresetDescriptionAndASubFolderFallsBackToItsName(): void {
		$importer = $this->importer();

		$top = $importer->browse($this->don(), BrowseQuery::fromArray([]));
		$this->assertSame(
			['Schemas per version of the API Design Rules', 'Schemas of developer.overheid.nl (Organisation, API, repository)'],
			array_column($top->items, 'description')
		);

		$adr = $importer->browse($this->don(), BrowseQuery::fromArray(['path' => 'adr']));
		$this->assertSame('folder', $adr->items[0]['kind']);
		$this->assertArrayNotHasKey('description', $adr->items[0]);
	}

	public function testUpstreamVersionIsTheCommitDateAndSha(): void {
		$version = $this->importer()->upstreamVersion($this->don());

		$this->assertSame('2026-12-20 abcdef0', $version->version);
		$this->assertSame('abcdef0123456789abcdef0123456789abcdef01', $version->commit);
	}

	public function testAnUnreachableProviderSurfacesItsFetchError(): void {
		$importer = $this->importer();
		$this->bodies = [];

		$this->expectException(SchemaFetchException::class);
		$importer->probe($this->don());
	}

	public function testAnUnknownPointerIsAReferenceError(): void {
		$this->expectException(SchemaImportException::class);
		$this->importer()->import(new SourceReference($this->don(), 'don/api.json#/$defs/Nope'), ImportOptions::fromArray([]));
	}

	public function testAFolderReferenceIsRefusedBeforeAnythingIsFetched(): void {
		$importer = $this->importer();
		$this->bodies = [];

		try {
			$importer->import(new SourceReference($this->don(), 'adr'), ImportOptions::fromArray([]));
			$this->fail('A folder reference must be refused.');
		} catch (SchemaFetchException $e) {
			$this->assertSame('not_a_schema', $e->errorCode);
			$this->assertSame(400, $e->httpStatus);
			$this->assertSame('This is a folder. Pick a schema inside it.', $e->getMessage());
			$this->assertSame(['reference' => 'adr'], $e->detail);
		}
	}

	public function testAUrlProviderOnlyAnswersItsOwnDocument(): void {
		$provider = SchemaProvider::fromArray(['id' => 'doc', 'kind' => 'json-schema-url', 'title' => 'Doc', 'config' => ['url' => self::STATIC . 'don/api.json']]);

		$this->expectException(SchemaImportException::class);
		$this->importer()->import(new SourceReference($provider, 'https://example.com/other.json'), ImportOptions::fromArray([]));
	}

	public function testAUrlProviderBrowsesAndImportsDraft07Definitions(): void {
		$url      = 'https://schemas.example.org/address.json';
		$provider = SchemaProvider::fromArray(['id' => 'doc', 'kind' => 'json-schema-url', 'title' => 'Doc', 'config' => ['url' => $url]]);
		$importer = $this->importer();
		$this->bodies[$url] = json_encode(
			[
				'$schema' => 'http://json-schema.org/draft-07/schema#',
				'definitions' => ['Address' => ['type' => 'object', 'title' => 'Address', 'properties' => ['street' => ['type' => 'string']], 'required' => ['street']]],
				'$defs' => ['Person' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]]],
			]
		);

		$rows = $importer->browse($provider, BrowseQuery::fromArray([]))->items;
		$this->assertSame([$url . '#/$defs/Person', $url . '#/definitions/Address'], array_column($rows, 'id'));
		$this->assertSame(['Person', 'Address'], array_column($rows, 'label'));

		$result = $importer->import(new SourceReference($provider, $url . '#/definitions/Address'), ImportOptions::fromArray([]));
		$this->assertSame('Address', $result->title);
		$this->assertSame(['type' => 'string', 'required' => true], $result->properties['street']);
	}

}
