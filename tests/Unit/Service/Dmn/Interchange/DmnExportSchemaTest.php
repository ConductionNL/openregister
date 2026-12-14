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
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The vendored DMN 1.3 schema set, and exports checked against it.
 */
class DmnExportSchemaTest extends TestCase {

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
	 * Resolve external entities to the vendored schema files only.
	 *
	 * Nextcloud's bootstrap installs an entity loader that returns null for
	 * everything, so under the server (CI) even DMN13.xsd itself and its
	 * xsd:import of DMNDI13.xsd / DI.xsd / DC.xsd fail to load. This loader
	 * serves those four files from schema/ and refuses everything else, so no
	 * resolution ever touches the network.
	 *
	 * @return callable(): void Puts the previous loader back.
	 */
	private static function resolveVendoredSchemasOnly(): callable {
		$previous = null;
		if (function_exists('libxml_get_external_entity_loader') === true) {
			$previous = libxml_get_external_entity_loader();
		}

		libxml_set_external_entity_loader(
			static function (?string $publicId, string $systemId, array $context): ?string {
				$path = parse_url($systemId, PHP_URL_PATH);
				$name = basename(is_string($path) === true ? $path : $systemId);
				if (array_key_exists($name, self::CHECKSUMS) === true) {
					return self::schema(name: $name);
				}

				return null;
			}
		);

		return static function () use ($previous): void {
			libxml_set_external_entity_loader($previous);
		};

	}//end resolveVendoredSchemasOnly()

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
		$restore = self::resolveVendoredSchemasOnly();
		try {
			$valid = $doc->schemaValidate(self::schema(name: 'DMN13.xsd'), LIBXML_NONET);
		} finally {
			$restore();
		}

		$errors = array_map(static fn ($error): string => trim($error->message) . ' (line ' . $error->line . ')', libxml_get_errors());
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		$this->assertTrue(condition: $valid, message: implode("\n", $errors));

	}//end testTheExportValidates()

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
