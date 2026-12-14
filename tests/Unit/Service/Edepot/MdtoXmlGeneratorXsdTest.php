<?php

declare(strict_types=1);

/**
 * MdtoXmlGenerator XSD conformance tests
 *
 * Validates generated documents against the vendored MDTO-XML 1.0.1 XSD.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use DOMDocument;
use OCA\OpenRegister\Service\Archival\MdtoMappingResolver;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Edepot\MdtoBestandGenerator;
use OCA\OpenRegister\Service\Edepot\MdtoContainment;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Edepot\MdtoEventMapper;
use OCA\OpenRegister\Service\Edepot\MdtoInputReaders;
use OCA\OpenRegister\Service\Edepot\MdtoPreconditions;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Archival\ObjectArchivalAnnotation;
use OCA\OpenRegister\Service\Archival\RetentionEvaluator;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Event\MdtoInformatieobjectSupplementEvent;
use OCA\OpenRegister\Service\Edepot\MdtoSourceReader;
use OCA\OpenRegister\Service\Edepot\MdtoSupplements;
use OCP\EventDispatcher\IEventDispatcher;
use OCA\OpenRegister\Service\Edepot\MdtoValueReader;
use OCA\OpenRegister\Service\Edepot\MdtoXmlGenerator;
use OCA\OpenRegister\Service\Edepot\MdtoValueSources;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The guard behind the spec's claim that MDTO output validates against the XSD.
 *
 * Every case builds a real document through the real generator and the real
 * source reader, then hands it to libxml's schema validator. A failure message
 * carries libxml's own error lines, so it names the element that broke rather
 * than reporting a bare `false`.
 */
class MdtoXmlGeneratorXsdTest extends TestCase {

	/**
	 * The external-entity loader in force before this test, restored after it.
	 *
	 * @var callable|null
	 */
	private $previousEntityLoader = null;

	/**
	 * Install the entity loader a booted Nextcloud installs.
	 *
	 * Nextcloud's XXE protection makes libxml's external-entity loader return
	 * null for every resource. CI runs this suite inside a booted Nextcloud, a
	 * local run usually does not, and a validation that reads the schema FROM
	 * DISK passed locally and failed in CI with "Failed to load external
	 * entity because the resolver function returned null". Carrying the
	 * condition into the test means a local run cannot pass for that wrong
	 * reason again.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->previousEntityLoader = libxml_get_external_entity_loader();
		libxml_set_external_entity_loader(static fn (): mixed => null);
	}//end setUp()

	/**
	 * Restore whatever entity loader was in force before this test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		libxml_set_external_entity_loader($this->previousEntityLoader);

		parent::tearDown();
	}//end tearDown()

	/**
	 * The vendored schema, relative to this file.
	 */
	private const XSD = __DIR__ . '/../../../../lib/Resources/mdto/MDTO-XML1.0.1.xsd';

	/**
	 * The schema's recorded provenance.
	 */
	private const VERSION_FILE = __DIR__ . '/../../../../lib/Resources/mdto/version.json';

	/**
	 * The Nationaal Archief's own example documents.
	 */
	private const EXAMPLES = __DIR__ . '/../../../fixtures/mdto';

	/**
	 * Representative objects: minimal, with files, with every optional element.
	 *
	 * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>, 2: list<array<string,mixed>>, 3: list<array<string,mixed>>}>
	 */
	public static function representativeObjects(): array {
		$base = ['archiefnominatie' => 'bewaren', 'bewaartermijn' => 'P20Y', 'classification' => 'A1'];

		$file = [
			'name' => 'besluit.pdf',
			'size' => 20480,
			'format' => 'application/pdf',
			'checksum' => str_repeat('ab', 32),
			'checksumDate' => '2026-09-11T10:15:00+00:00',
		];

		$event = [
			'type' => 'Creatie',
			'time' => '2026-01-01T09:00:00+00:00',
			'actorName' => 'Jane Doe',
			'actorId' => 'jdoe',
		];

		return [
			'minimal, no files, no optional elements' => [$base, [], [], []],
			'no classification, so informatiecategorie has no source' => [
				['archiefnominatie' => 'vernietigen', 'bewaartermijn' => 'P5Y'],
				[],
				[],
				[],
			],
			'with one file' => [$base, [], [$file], []],
			'with two files' => [
				$base,
				[],
				[
					$file,
					[
						'name' => 'bijlage.docx',
						'size' => 1,
						'format' => 'application/msword; charset=binary',
						'checksum' => str_repeat('CD', 32),
						'checksumDate' => '2026-09-11T10:15:00Z',
					],
				],
				[],
			],
			'every optional element, legal hold as the restriction' => [
				$base + [
					'archiefactiedatum' => '2046-09-11',
					'selectielijstBron' => 'Selectielijst gemeenten en intergemeentelijke organen 2020',
					'toelichting' => 'Dossier bij besluit 2026/14',
					'aggregationLevel' => 'Dossier',
					'temporalCoverage' => ['type' => 'Looptijd', 'start' => '2021-01-01', 'end' => '2021-12-31'],
					'legalHold' => ['active' => true, 'reason' => 'Lopend bezwaar', 'placedDate' => '2026-03-04T10:11:12+00:00'],
				],
				[],
				[$file],
				[$event, ['type' => 'Wijziging', 'time' => '2026-02-02T09:00:00+00:00', 'actorName' => null, 'actorId' => null]],
			],
			'declared restriction and TMLO-sourced aggregation level' => [
				$base + ['useRestriction' => ['type' => 'Geen beperking', 'description' => 'Openbaar na toetsing']],
				['aggregatieniveau' => ['label' => 'Archiefstuk', 'code' => 'AS']],
				[],
				[$event],
			],
			'malformed declared dates are dropped, not written' => [
				$base + [
					'temporalCoverage' => ['type' => 'Looptijd', 'start' => '2021', 'end' => '31-12-2021'],
					'useRestriction' => ['type' => 'Overig', 'startDate' => 'gisteren'],
				],
				[],
				[],
				[],
			],
			'facts declared by the schema annotation' => [
				$base + [
					'annotation' => [
						'effectiveRetention' => 'P20Y',
						'matchedRule' => null,
						'aggregationLevel' => 'Serie',
						'useRestriction' => ['type' => 'Nader te bepalen'],
						'temporalCoverage' => ['type' => 'Looptijd', 'start' => '2019', 'end' => '2021-06'],
					],
				],
				[],
				[],
				[],
			],
			'parties named by the schema annotation' => [
				$base + [
					'annotation' => [
						'effectiveRetention' => 'P20Y',
						'matchedRule' => null,
						'parties' => [
							['role' => 'aanvrager', 'name' => 'Gemeente Zuiddrecht', 'id' => 'b7a1c2d3-0000-4000-8000-000000000001'],
							['role' => 'gemachtigde', 'name' => 'J. de Vries'],
						],
					],
				],
				[],
				[],
				[],
			],
			'nog niet bepaald waardering' => [
				['archiefnominatie' => 'nog_niet_bepaald', 'bewaartermijn' => 'P1Y'],
				[],
				[],
				[],
			],
		];
	}//end representativeObjects()

	/**
	 * The representative objects that carry files, for the bestand documents.
	 *
	 * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>, 2: list<array<string,mixed>>, 3: list<array<string,mixed>>}>
	 */
	public static function representativeObjectsWithFiles(): array {
		return array_filter(
			self::representativeObjects(),
			static fn (array $case): bool => $case[2] !== []
		);
	}//end representativeObjectsWithFiles()

	/**
	 * Every representative object produces a document the XSD accepts.
	 *
	 * @param array<string,mixed> $retention The retention block.
	 * @param array<string,mixed> $tmlo The TMLO block.
	 * @param list<array<string,mixed>> $files The file entries.
	 * @param list<array<string,mixed>> $events The events the mapper returns.
	 *
	 * @return void
	 */
	#[DataProvider('representativeObjects')]
	public function testGeneratedDocumentValidatesAgainstTheMdtoXsd(
		array $retention,
		array $tmlo,
		array $files,
		array $events,
	): void {
		$xml = $this->generator(events: $events)->generate(
			$this->objectEntity(retention: $retention, tmlo: $tmlo),
			$files
		);

		$this->assertValidMdto(xml: $xml, what: 'informatieobject');
	}//end testGeneratedDocumentValidatesAgainstTheMdtoXsd()

	/**
	 * A declared party is one `betrokkene` naming it, after `archiefvormer`; none declared, none written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-archival-conformance/tasks.md#task-1.2
	 */
	public function testADeclaredPartyIsOneBetrokkene(): void {
		$base = ['archiefnominatie' => 'bewaren', 'bewaartermijn' => 'P20Y'];
		$with = $base + ['annotation' => ['effectiveRetention' => 'P20Y', 'matchedRule' => null, 'parties' => [['role' => 'aanvrager', 'name' => 'Gemeente Zuiddrecht']]]];

		$xml = $this->generator(events: [])->generate($this->objectEntity(retention: $with, tmlo: []), []);
		$this->assertValidMdto(xml: $xml, what: 'informatieobject with a party');

		$dom = new \DOMDocument();
		$dom->loadXML($xml);
		$xpath = new \DOMXPath($dom);
		$xpath->registerNamespace('m', 'https://www.nationaalarchief.nl/mdto');
		$this->assertSame(1, $xpath->query('//m:betrokkene')->length);
		$this->assertSame('Gemeente Zuiddrecht', $xpath->evaluate('string(//m:betrokkene/m:betrokkeneActor/m:verwijzingNaam)'));
		$this->assertSame('aanvrager', $xpath->evaluate('string(//m:betrokkene/m:betrokkeneTypeRelatie/m:begripLabel)'));
		$this->assertSame(1.0, $xpath->evaluate('count(//m:archiefvormer/following-sibling::m:betrokkene)'));

		$without = $this->generator(events: [])->generate($this->objectEntity(retention: $base, tmlo: []), []);
		$this->assertStringNotContainsString('betrokkene', $without);
	}//end testADeclaredPartyIsOneBetrokkene()

	/**
	 * A parent and its two children point at each other, and every document validates.
	 *
	 * The schema of the parent declares `onderdelen` as its containment. The
	 * parent's document lists both children under `bevatOnderdeel` (a child the
	 * row named only by id is looked up for its name), and each child's document
	 * names the parent under `isOnderdeelVan`, found through the records that
	 * reference the child.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-archival-conformance/tasks.md#task-1.3
	 */
	public function testAParentAndItsChildrenPointAtEachOther(): void {
		$parentUuid = '7f0c1f8e-1d2a-4c3b-9e4f-5a6b7c8d9e01';
		$childOne = 'a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c51';
		$childTwo = 'a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c52';
		$base = ['archiefnominatie' => 'bewaren', 'bewaartermijn' => 'P20Y'];
		$parent = $this->recordEntity(
			uuid: $parentUuid,
			title: 'Dossier Kerkstraat 1',
			retention: $base + ['annotation' => ['effectiveRetention' => 'P20Y', 'matchedRule' => null, 'containment' => [
				'property' => 'onderdelen',
				'parts' => [['id' => $childOne, 'name' => 'Aanvraag'], ['id' => $childTwo]],
			]]]
		);
		$first = $this->recordEntity(uuid: $childOne, title: 'Aanvraag', retention: $base);
		$second = $this->recordEntity(uuid: $childTwo, title: 'Besluit', retention: $base);

		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			static fn (string $uuid): array => in_array($uuid, [$childOne, $childTwo], true) ? [$parent] : []
		);
		$objects->method('findUnscoped')->willReturnCallback(
			static fn (string|int $identifier): ObjectEntity => match ($identifier) {
				$childTwo => $second,
			}
		);
		$generator = $this->generator(events: [], objects: $objects);

		$parentXml = $generator->generate($parent, []);
		$this->assertValidMdto(xml: $parentXml, what: 'parent informatieobject');
		$parentPath = $this->xpath(xml: $parentXml);
		$this->assertSame(['Aanvraag', 'Besluit'], $this->texts(xpath: $parentPath, query: '//m:bevatOnderdeel/m:verwijzingNaam'));
		$this->assertSame([$childOne, $childTwo], $this->texts(xpath: $parentPath, query: '//m:bevatOnderdeel/m:verwijzingIdentificatie/m:identificatieKenmerk'));
		$this->assertSame(0, $parentPath->query('//m:isOnderdeelVan')->length);

		foreach ([$first, $second] as $child) {
			$childXml = $generator->generate($child, []);
			$this->assertValidMdto(xml: $childXml, what: 'child informatieobject ' . $child->getUuid());
			$childPath = $this->xpath(xml: $childXml);
			$this->assertSame(['Dossier Kerkstraat 1'], $this->texts(xpath: $childPath, query: '//m:isOnderdeelVan/m:verwijzingNaam'));
			$this->assertSame([$parentUuid], $this->texts(xpath: $childPath, query: '//m:isOnderdeelVan/m:verwijzingIdentificatie/m:identificatieKenmerk'));
			$this->assertSame(0, $childPath->query('//m:bevatOnderdeel')->length);
		}
	}//end testAParentAndItsChildrenPointAtEachOther()

	/**
	 * A record whose schemas declare no party and no containment keeps today's export.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-archival-conformance/tasks.md#task-1.3
	 */
	public function testWithoutDeclarationsThereIsNoPartyOrContainment(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findByRelationUsingRelationsColumn')->willReturn([]);
		$object = $this->recordEntity(uuid: '0b1e9c52-5f3a-4f9e-9d0a-2b6c1d7e8f90', title: 'Besluit', retention: ['archiefnominatie' => 'bewaren', 'bewaartermijn' => 'P20Y']);

		$withLookup = $this->generator(events: [], objects: $objects)->generate($object, []);
		$withoutLookup = $this->generator(events: [])->generate($object, []);

		foreach (['betrokkene', 'isOnderdeelVan', 'bevatOnderdeel'] as $element) {
			$this->assertStringNotContainsString($element, $withLookup);
		}
		$this->assertSame($withoutLookup, $withLookup);
	}//end testWithoutDeclarationsThereIsNoPartyOrContainment()

	/**
	 * Every file's own `bestand` document validates too.
	 *
	 * @param array<string,mixed> $retention The retention block.
	 * @param array<string,mixed> $tmlo The TMLO block.
	 * @param list<array<string,mixed>> $files The file entries.
	 * @param list<array<string,mixed>> $events The events the mapper returns.
	 *
	 * @return void
	 */
	#[DataProvider('representativeObjectsWithFiles')]
	public function testEveryBestandDocumentValidatesAgainstTheMdtoXsd(
		array $retention,
		array $tmlo,
		array $files,
		array $events,
	): void {
		$generator = $this->generator(events: $events);
		$object = $this->objectEntity(retention: $retention, tmlo: $tmlo);

		foreach ($files as $file) {
			$this->assertValidMdto(xml: $generator->generateBestand($object, $file), what: 'bestand ' . $file['name']);
		}
	}//end testEveryBestandDocumentValidatesAgainstTheMdtoXsd()

	/**
	 * Positive control: the Nationaal Archief's own example documents validate.
	 *
	 * Paired with the negative control below, this shows the harness accepts
	 * a document the publisher calls valid and rejects one that is not.
	 *
	 * @return void
	 */
	public function testThePublishersOwnExamplesValidate(): void {
		$examples = glob(self::EXAMPLES . '/*.xml');

		$this->assertNotEmpty($examples, 'No official example documents found under ' . self::EXAMPLES);
		foreach ($examples as $example) {
			$this->assertValidMdto(xml: (string)file_get_contents($example), what: basename($example));
		}
	}//end testThePublishersOwnExamplesValidate()

	/**
	 * Negative control: the validator really rejects a non-conforming document.
	 *
	 * Without this, a validator that accepted anything would make every case
	 * above pass for no reason. It must also be the SCHEMA that rejects: a
	 * schema that failed to load rejects everything too, and that is not a
	 * verdict on the document.
	 *
	 * @return void
	 */
	public function testTheValidatorRejectsANonConformingDocument(): void {
		$errors = $this->schemaErrors(
			xml: '<?xml version="1.0" encoding="UTF-8"?>'
			. '<mdto:MDTO xmlns:mdto="https://www.nationaalarchief.nl/mdto">'
			. '<mdto:informatieobject><mdto:naam>zonder identificatie</mdto:naam></mdto:informatieobject>'
			. '</mdto:MDTO>'
		);

		$this->assertNotSame([], $errors, 'A document missing identificatie was accepted, so the validator is not validating');

		// A rejection only counts if the SCHEMA made it. Under Nextcloud's
		// null entity loader, schemaValidate(path) fails to load the schema
		// and returns errors for every document, which satisfied the check
		// above while proving nothing.
		$joined = implode("\n", $errors);
		$this->assertStringNotContainsString('Failed to load external entity', $joined, 'The schema never loaded');
		$this->assertStringNotContainsString('Failed to parse the XML resource', $joined, 'The schema never loaded');
		$this->assertStringContainsString('identificatie', $joined, 'The rejection must name the missing element');
	}//end testTheValidatorRejectsANonConformingDocument()

	/**
	 * The vendored schema is the one version.json says it is.
	 *
	 * The file is what the export is held to. An edit to it, even a well-meant
	 * one, silently moves the goalposts, so its checksum is pinned.
	 *
	 * @return void
	 */
	public function testTheVendoredXsdMatchesItsRecordedChecksum(): void {
		$recorded = json_decode((string)file_get_contents(self::VERSION_FILE), true);

		$this->assertIsArray($recorded);
		$this->assertSame($recorded['sha256'], hash_file('sha256', self::XSD));
	}//end testTheVendoredXsdMatchesItsRecordedChecksum()

	/**
	 * Assert a document validates, naming every schema error when it does not.
	 *
	 * @param string $xml The document.
	 * @param string $what What the document is, for the failure message.
	 *
	 * @return void
	 */
	private function assertValidMdto(string $xml, string $what): void {
		$errors = $this->schemaErrors(xml: $xml);

		$this->assertSame(
			[],
			$errors,
			'The ' . $what . " document does not validate against MDTO-XML1.0.1.xsd:\n  "
			. implode("\n  ", $errors) . "\n\nDocument:\n" . $xml
		);
	}//end assertValidMdto()

	/**
	 * Validate a document and return libxml's error lines.
	 *
	 * @param string $xml The document.
	 *
	 * @return list<string> Empty when the document is valid.
	 */
	private function schemaErrors(string $xml): array {
		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();

		// schemaValidateSource over the schema's CONTENTS, never
		// schemaValidate(path). Reading the file is plain PHP I/O, outside
		// libxml's external-entity loader, so it works under Nextcloud's XXE
		// protection without loosening it. That is sufficient only because
		// MDTO-XML1.0.1.xsd imports and includes nothing: a schema that did
		// would still ask the loader for those.
		$dom = new DOMDocument();
		$loaded = $dom->loadXML($xml);
		$schema = (string)file_get_contents(self::XSD);
		$valid = ($loaded === true && $dom->schemaValidateSource($schema) === true);

		$errors = [];
		foreach (libxml_get_errors() as $error) {
			$errors[] = 'line ' . $error->line . ': ' . trim($error->message);
		}

		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if ($valid === false && $errors === []) {
			$errors[] = 'schemaValidate returned false without reporting an error';
		}

		return $errors;
	}//end schemaErrors()

	/**
	 * An app's supplements land where the XSD sequence puts them, and the document validates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function testSupplementsLandInSequenceAndValidate(): void {
		$supplements = $this->supplements(
			static function (MdtoInformatieobjectSupplementEvent $event): void {
				// Added out of sequence on purpose: placement is openregister's job.
				$event->addElement('beperkingGebruik', [
					'beperkingGebruikType' => [
						'begripLabel' => 'Openbaarheid',
						'begripBegrippenlijst' => ['verwijzingNaam' => 'BeperkingGebruikTypeLijst'],
					],
					'beperkingGebruikNadereBeschrijving' => 'Bevat persoonsgegevens',
				], 'filinq');
				$event->addElement('taal', 'nl', 'filinq');
				$event->addElement('trefwoord', 'evenement', 'filinq');
				$event->addElement('dekkingInTijd', [
					'dekkingInTijdType' => [
						'begripLabel' => 'Looptijd',
						'begripBegrippenlijst' => ['verwijzingNaam' => 'DekkingInTijdType'],
					],
					'dekkingInTijdBegindatum' => '2025-01-01',
					'dekkingInTijdEinddatum' => '2025-12-31',
				], 'filinq');
				$event->addElement('betrokkene', [
					'betrokkeneTypeRelatie' => [
						'begripLabel' => 'Aanvrager',
						'begripBegrippenlijst' => ['verwijzingNaam' => 'Relatietypen betrokkenen'],
					],
					'betrokkeneActor' => ['verwijzingNaam' => 'Stichting Buurtfeest'],
				], 'filinq');
			}
		);

		$retention = ['archiefnominatie' => 'bewaren', 'bewaartermijn' => 'P20Y'];
		$xml = $this->generator(events: [], supplements: $supplements)->generate($this->objectEntity(retention: $retention, tmlo: []), []);
		$this->assertValidMdto(xml: $xml, what: 'informatieobject with supplements');

		$xpath = $this->xpath($xml);
		$this->assertSame('nl', $xpath->evaluate('string(//m:informatieobject/m:taal)'));
		$this->assertSame('evenement', $xpath->evaluate('string(//m:informatieobject/m:trefwoord)'));
		$this->assertSame(1.0, $xpath->evaluate('count(//m:taal/following-sibling::m:waardering)'));
		$this->assertSame('Stichting Buurtfeest', $xpath->evaluate('string(//m:betrokkene/m:betrokkeneActor/m:verwijzingNaam)'));
		$this->assertSame(1.0, $xpath->evaluate('count(//m:archiefvormer/following-sibling::m:betrokkene)'));
		$this->assertContains('Openbaarheid', $this->texts($xpath, '//m:beperkingGebruik/m:beperkingGebruikType/m:begripLabel'));
		$this->assertSame('2025-12-31', $xpath->evaluate('string(//m:dekkingInTijd/m:dekkingInTijdEinddatum)'));
	}//end testSupplementsLandInSequenceAndValidate()

	/**
	 * A list value repeats its child element, and the document still validates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function testAListValueRepeatsItsChild(): void {
		$supplements = $this->supplements(
			static function (MdtoInformatieobjectSupplementEvent $event): void {
				$event->addElement('beperkingGebruik', [
					'beperkingGebruikType' => [
						'begripLabel' => 'Openbaarheid',
						'begripBegrippenlijst' => ['verwijzingNaam' => 'BeperkingGebruikTypeLijst'],
					],
					'beperkingGebruikDocumentatie' => [
						['verwijzingNaam' => 'Besluit A'],
						['verwijzingNaam' => 'Besluit B'],
					],
				], 'filinq');
			}
		);

		$retention = ['archiefnominatie' => 'bewaren', 'bewaartermijn' => 'P20Y'];
		$xml = $this->generator(events: [], supplements: $supplements)->generate($this->objectEntity(retention: $retention, tmlo: []), []);
		$this->assertValidMdto(xml: $xml, what: 'informatieobject with a repeated child');
		$this->assertSame(
			['Besluit A', 'Besluit B'],
			$this->texts($this->xpath($xml), '//m:beperkingGebruik/m:beperkingGebruikDocumentatie/m:verwijzingNaam')
		);
	}//end testAListValueRepeatsItsChild()

	/**
	 * A supplement that breaks the schema is dropped and logged with its source; the others stay.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function testAnInvalidSupplementIsDroppedAndTheRestKept(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Dropped the {element} supplement'),
			$this->callback(static fn (array $context): bool => $context['element'] === 'beperkingGebruik' && $context['source'] === 'brokenapp')
		);

		$supplements = $this->supplements(
			static function (MdtoInformatieobjectSupplementEvent $event): void {
				// beperkingGebruikType is required; leaving it out breaks the schema.
				$event->addElement('beperkingGebruik', ['beperkingGebruikNadereBeschrijving' => 'Geen type'], 'brokenapp');
				$event->addElement('omschrijving', 'Aanvullende omschrijving', 'filinq');
			},
			$logger
		);

		$retention = ['archiefnominatie' => 'bewaren', 'bewaartermijn' => 'P20Y'];
		$xml = $this->generator(events: [], supplements: $supplements)->generate($this->objectEntity(retention: $retention, tmlo: []), []);
		$this->assertValidMdto(xml: $xml, what: 'informatieobject after a dropped supplement');
		$this->assertStringNotContainsString('Geen type', $xml);
		$this->assertContains('Aanvullende omschrijving', $this->texts($this->xpath($xml), '//m:informatieobject/m:omschrijving'));
	}//end testAnInvalidSupplementIsDroppedAndTheRestKept()

	/**
	 * Elements that are openregister's own facts cannot be supplemented.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function testOpenregistersOwnElementsAreNotOpenToSupplements(): void {
		$event = new MdtoInformatieobjectSupplementEvent(new ObjectEntity());
		$this->expectException(\InvalidArgumentException::class);
		$event->addElement('waardering', 'B', 'someapp');
	}//end testOpenregistersOwnElementsAreNotOpenToSupplements()

	/**
	 * Build a generator with a real source reader and a stubbed event history.
	 *
	 * @param list<array<string,mixed>> $events The events the mapper returns.
	 *
	 * @return MdtoXmlGenerator The generator.
	 */
	private function generator(array $events, ?ObjectReaderInterface $objects = null, ?MdtoSupplements $supplements = null): MdtoXmlGenerator {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnMap(
			[
				['openregister', 'organisation_identifier', '', 'ORG-001'],
				['openregister', 'organisation_identifier', 'OpenRegister', 'ORG-001'],
				['openregister', 'organisation_name', '', 'Gemeente Voorbeeld'],
				['openregister', 'organisation_name', 'OpenRegister', 'Gemeente Voorbeeld'],
			]
		);

		$eventMapper = $this->createMock(MdtoEventMapper::class);
		$eventMapper->method('forObject')->willReturn($events);

		$writer = new MdtoDocumentWriter();
		$sourceReader = new MdtoSourceReader(new MdtoValueReader(), $this->objectAnnotations());
		$bestandGenerator = new MdtoBestandGenerator($writer);
		$preconditions = new MdtoPreconditions(new MdtoInputReaders($sourceReader, $bestandGenerator, $this->createMock(MdtoMappingResolver::class)), new \OCA\OpenRegister\Service\Configuration\AppSettingsAccess($appConfig, $this->createMock(\OCP\App\IAppManager::class), $this->createMock(LoggerInterface::class)));

		return new MdtoXmlGenerator(
			new MdtoValueSources($appConfig, $eventMapper, $sourceReader),
			$writer,
			$bestandGenerator,
			$preconditions,
			$objects === null ? null : new MdtoContainment($objects, $sourceReader, new NullLogger()),
			$supplements
		);
	}//end generator()

	/**
	 * Supplements whose listener runs the given callback on the event.
	 *
	 * @param callable(MdtoInformatieobjectSupplementEvent): void $listener The listener.
	 * @param LoggerInterface|null                              $logger   The logger; a null logger when omitted.
	 *
	 * @return MdtoSupplements The supplements.
	 */
	private function supplements(callable $listener, ?LoggerInterface $logger = null): MdtoSupplements {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use ($listener): void {
				if ($event instanceof MdtoInformatieobjectSupplementEvent) {
					$listener($event);
				}
			}
		);

		return new MdtoSupplements($dispatcher, new MdtoDocumentWriter(), $logger ?? new NullLogger());
	}//end supplements()

	/**
	 * A record with its own uuid, title and retention block.
	 *
	 * @param string              $uuid      The record's uuid.
	 * @param string              $title     The record's title.
	 * @param array<string,mixed> $retention The retention block.
	 *
	 * @return ObjectEntity&MockObject The record.
	 */
	private function recordEntity(string $uuid, string $title, array $retention): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['title' => $title]);
		$object->setRetention($retention);
		$object->setTmlo([]);

		return $object;
	}//end recordEntity()

	/**
	 * An XPath over a document, with the MDTO namespace as `m`.
	 *
	 * @param string $xml The document.
	 *
	 * @return \DOMXPath The XPath.
	 */
	private function xpath(string $xml): \DOMXPath {
		$dom = new \DOMDocument();
		$dom->loadXML($xml);
		$xpath = new \DOMXPath($dom);
		$xpath->registerNamespace('m', 'https://www.nationaalarchief.nl/mdto');

		return $xpath;
	}//end xpath()

	/**
	 * The text of every node a query selects, in document order.
	 *
	 * @param \DOMXPath $xpath The XPath.
	 * @param string    $query The query.
	 *
	 * @return list<string> The texts.
	 */
	private function texts(\DOMXPath $xpath, string $query): array {
		$texts = [];
		foreach ($xpath->query($query) as $node) {
			$texts[] = $node->textContent;
		}

		return $texts;
	}//end texts()

	/**
	 * Build a mock ObjectEntity.
	 *
	 * @param array<string,mixed> $retention The retention block.
	 * @param array<string,mixed> $tmlo The TMLO block.
	 *
	 * @return ObjectEntity&MockObject The mock.
	 */
	private function objectEntity(array $retention, array $tmlo): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('0b1e9c52-5f3a-4f9e-9d0a-2b6c1d7e8f90');
		$object->setObject(['title' => 'Besluit omgevingsvergunning Kerkstraat 1']);
		$object->setRetention($retention);
		$object->setTmlo($tmlo);

		return $object;
	}//end objectEntity()

	/**
	 * A real annotation resolver over a schema source that declares nothing.
	 *
	 * Real, not a mock: a stored annotation block must still be honoured, and
	 * a stub would hide that.
	 *
	 * @return ObjectArchivalAnnotation The resolver.
	 */
	private function objectAnnotations(): ObjectArchivalAnnotation {
		return new ObjectArchivalAnnotation(lookup: new \OCA\OpenRegister\Service\Archival\ArchivalSchemaLookup(schemaMapper: $this->createMock(SchemaMapper::class), logger: new NullLogger()), evaluator: new RetentionEvaluator(logger: new NullLogger()));
	}

}//end class
