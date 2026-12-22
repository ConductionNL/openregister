<?php

/**
 * Every export validates against the OMG DMN 1.3 XSD.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The vendored DMN 1.3 schema set, and exports checked against it.
 */
class DmnExportSchemaTest extends TestCase {

	/**
	 * The entity loader in force before setUp(), put back in tearDown().
	 *
	 * @var callable|null
	 */
	private $previousEntityLoader = null;

	/**
	 * The vendored files and their SHA-256 sums (see schema/README.md).
	 *
	 * @var array<string, string>
	 */
	private const CHECKSUMS = [
		'DMN13.xsd'   => '28c7258b5a195087821957c4c317cec522e0b02b6e4099ab2c2eb77b44592fa9',
		'DMNDI13.xsd' => 'dbc14a0d0b2318e56deffb2a98180827d357854757a45a402dbb36e0705351dc',
		'DI.xsd'      => 'a0f51e004950a2742337934591d949f6c3ca2810c3ec47186a4aea911ae10c7c',
		'DC.xsd'      => '6c26cd5d9066a8c669ef27414df9f1d5558a2a954f9a8afa0ffd323e24310153',
	];

	/**
	 * A vendored schema file.
	 *
	 * @param string $name The file name.
	 *
	 * @return string The absolute path.
	 */
	private static function schema(string $name): string {
		return __DIR__ . '/schema/' . $name;

	}//end schema()

	/**
	 * Install the entity loader a booted Nextcloud installs.
	 *
	 * `lib/base.php` sets `libxml_set_external_entity_loader(static fn () => null)`,
	 * which also refuses the root XSD read from disk. The CI legs run under that
	 * bootstrap and a bare PHP process does not, so without this a local run
	 * passes for the wrong reason (see BpmnSchemaResolutionTest).
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if (function_exists('libxml_get_external_entity_loader') === true) {
			$this->previousEntityLoader = libxml_get_external_entity_loader();
		}

		libxml_set_external_entity_loader(static fn (): mixed => null);

	}//end setUp()

	/**
	 * Put the previous resolver back, rather than clearing it.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		libxml_set_external_entity_loader($this->previousEntityLoader);

		parent::tearDown();

	}//end tearDown()

	/**
	 * Validate against the vendored DMN 1.3 set, reading only files in schema/.
	 *
	 * The scoped loader resolves the root XSD and its imports (DMNDI13, DI, DC)
	 * from the vendored folder and refuses everything else, so nothing is read
	 * over the network; the blocking loader goes back afterwards.
	 *
	 * @param DOMDocument $doc The document to validate.
	 *
	 * @return bool Whether the schema accepts it.
	 */
	private static function validateAgainstVendoredSchema(DOMDocument $doc): bool {
		$dir = realpath(__DIR__ . '/schema');

		libxml_set_external_entity_loader(
			static function (?string $publicId, string $systemId) use ($dir): ?string {
				unset($publicId);
				$path = preg_replace('#^file://#', '', $systemId);
				if (str_starts_with((string) $path, '/') === false) {
					$path = $dir . '/' . $path;
				}

				$real = realpath((string) $path);
				if ($real === false || dirname($real) !== $dir) {
					return null;
				}

				return $real;
			}
		);

		try {
			return $doc->schemaValidate(self::schema(name: 'DMN13.xsd'), LIBXML_NONET);
		} finally {
			libxml_set_external_entity_loader(static fn (): mixed => null);
		}

	}//end validateAgainstVendoredSchema()

	/**
	 * The schema set on disk is the one the provenance note names.
	 *
	 * @return void
	 */
	public function testTheVendoredSchemaSetIsUnedited(): void {
		foreach (self::CHECKSUMS as $name => $sum) {
			$this->assertSame(expected: $sum, actual: hash_file('sha256', self::schema(name: $name)), message: $name . ' was edited');
		}

	}//end testTheVendoredSchemaSetIsUnedited()

	/**
	 * Each table exports to a document the DMN 1.3 schema accepts.
	 *
	 * @param array<string, mixed> $table The stored table.
	 *
	 * @return void
	 */
	#[DataProvider('tables')]
	public function testTheExportValidates(array $table): void {
		$doc = new DOMDocument();
		$this->assertTrue(condition: $doc->loadXML(source: (new DmnExport())->export(table: $table), options: LIBXML_NONET));

		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$valid  = self::validateAgainstVendoredSchema(doc: $doc);
		$errors = array_map(static fn ($error): string => trim($error->message) . ' (line ' . $error->line . ')', libxml_get_errors());
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		$this->assertTrue(condition: $valid, message: implode("\n", $errors));

	}//end testTheExportValidates()

	/**
	 * A UNIQUE table with two inputs and one output exports as DMN 1.3 with one rule per stored rule, and validates.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#scenario-a-unique-table-exports-and-validates
	 *
	 * @return void
	 */
	public function testAUniqueTableWithTwoInputsAndOneOutputExportsAndValidates(): void {
		$table = [
			'key'       => 'parking-fine',
			'name'      => 'Parkeerboete',
			'hitPolicy' => 'UNIQUE',
			'inputs'    => [['name' => 'zone', 'type' => 'string'], ['name' => 'minuten', 'type' => 'number']],
			'outputs'   => [['name' => 'boete', 'type' => 'number']],
			'rules'     => [
				['id' => 'kort', 'inputEntries' => ['"centrum"', '< 15'], 'outputEntries' => [0]],
				['id' => 'lang', 'inputEntries' => ['"centrum"', '>= 15'], 'outputEntries' => [75]],
				['id' => 'buiten', 'inputEntries' => ['not("centrum")', ''], 'outputEntries' => [40]],
			],
		];

		$doc = new DOMDocument();
		$this->assertTrue(condition: $doc->loadXML(source: (new DmnExport())->export(table: $table), options: LIBXML_NONET));
		$xpath = new DOMXPath(document: $doc);
		$xpath->registerNamespace(prefix: 'd', namespace: DmnExport::NS_DMN);

		$this->assertSame(expected: 'UNIQUE', actual: $xpath->evaluate(expression: 'string(//d:decisionTable/@hitPolicy)'));
		$this->assertSame(expected: 2, actual: $xpath->query(expression: '//d:decisionTable/d:input')->length);
		$this->assertSame(expected: 1, actual: $xpath->query(expression: '//d:decisionTable/d:output')->length);
		$this->assertSame(expected: 3, actual: $xpath->query(expression: '//d:decisionTable/d:rule')->length);

		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$valid  = self::validateAgainstVendoredSchema(doc: $doc);
		$errors = array_map(static fn ($error): string => trim($error->message), libxml_get_errors());
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		$this->assertTrue(condition: $valid, message: implode("\n", $errors));

	}//end testAUniqueTableWithTwoInputsAndOneOutputExportsAndValidates()

	/**
	 * Every hit policy, every column type, empty cells, annotations, output values, a key starting with a digit.
	 *
	 * @return array<string, array{array<string, mixed>}> The cases.
	 */
	public static function tables(): array {
		$base = [
			'key'         => 'enforcement-intervention',
			'name'        => 'Handhavingsinterventie',
			'description' => 'Welke interventie past bij de overtreding.',
			'hitPolicy'   => 'UNIQUE',
			'inputs'      => [
				['name' => 'ernst', 'type' => 'string'],
				['name' => 'bedrag', 'type' => 'number'],
				['name' => 'aantal', 'type' => 'integer'],
				['name' => 'herhaald', 'type' => 'boolean'],
				['name' => 'datum', 'type' => 'date'],
				['name' => 'vrij'],
			],
			'outputs'     => [
				['name' => 'interventie', 'type' => 'string', 'values' => ['bestuursdwang', 'waarschuwing']],
				['name' => 'boete', 'type' => 'number'],
			],
			'rules'       => [
				['id' => 'gering', 'inputEntries' => ['"gering"', '[0..25000]', '< 3', 'false', '', ''], 'outputEntries' => ['waarschuwing', 0]],
				['id' => 'ernstig', 'inputEntries' => ['"ernstig"', '', '', 'true', '', ''], 'outputEntries' => ['bestuursdwang', 2500.5], 'description' => 'altijd'],
			],
		];

		$cases = [];
		foreach (['UNIQUE', 'FIRST', 'PRIORITY', 'ANY', 'COLLECT'] as $policy) {
			$cases[$policy] = [array_merge($base, ['hitPolicy' => $policy])];
		}

		$cases['no rules, no description'] = [array_merge(array_diff_key($base, ['description' => true]), ['rules' => []])];
		$cases['a key starting with a digit'] = [array_merge($base, ['key' => '2026-tarieven'])];

		return $cases;

	}//end tables()
}//end class
