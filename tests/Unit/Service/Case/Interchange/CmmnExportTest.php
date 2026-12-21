<?php

/**
 * A case plan exports to CMMN 1.1 that the OMG schema accepts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-case-types-plan-exports-to-cmmn-11-xml-req-dmnx-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case\Interchange;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Service\Case\Interchange\CmmnExport;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CmmnExport.
 */
class CmmnExportTest extends TestCase {

	/**
	 * The vendored files and their SHA-256 sums (see schema/README.md).
	 *
	 * @var array<string, string>
	 */
	private const CHECKSUMS = [
		'CMMN11.xsd'          => '2f49c41a4c5ba23f4a88b709ac48fe7691e9b3b15b65b125d6be40d0753f2e28',
		'CMMN11CaseModel.xsd' => 'b66709f938e1024b368d4b53d5cb24ffb681f0db4ee71bd3163d77984a76ae55',
		'CMMNDI11.xsd'        => '50b03661f8b67d0e83b419357e710a3b72dc405d84c45e8ca7ef9e31c858f14d',
		'DC.xsd'              => '940c9e19fcdad75599b81ea95f196be464386054d2ff4a96c5f19132becef39b',
		'DI.xsd'              => 'c0a1cf841c00dbd8b81efd68eb7082cc5ca3b38c191e349aad3c146ae225b7b1',
	];

	/**
	 * A permit plan: one stage with two tasks and a milestone, a discretionary task, a repeatable task.
	 *
	 * @return array<string, mixed>
	 */
	public static function plan(): array {
		return [
			'objectUuid' => '7d1f0c2e-1111-4a2b-9c3d-000000000001',
			'items' => [
				['id' => 1, 'parentItemId' => null, 'position' => 0, 'key' => 'intake', 'type' => 'stage', 'name' => 'Intake', 'description' => 'Check the request', 'required' => true, 'discretionary' => false],
				['id' => 2, 'parentItemId' => 1, 'position' => 1, 'key' => 'review', 'type' => 'humanTask', 'name' => 'Review documents', 'required' => true, 'discretionary' => false, 'entryCriteria' => [['on' => 'object.updated']]],
				['id' => 3, 'parentItemId' => 1, 'position' => 0, 'key' => 'register', 'type' => 'processTask', 'name' => 'Register request', 'required' => true, 'discretionary' => false],
				['id' => 4, 'parentItemId' => 1, 'position' => 2, 'key' => 'complete', 'type' => 'milestone', 'name' => 'Request complete', 'required' => true, 'discretionary' => false],
				['id' => 5, 'parentItemId' => null, 'position' => 1, 'key' => 'advice', 'type' => 'humanTask', 'name' => 'Ask for advice', 'required' => false, 'discretionary' => true],
				['id' => 6, 'parentItemId' => null, 'position' => 2, 'key' => '2nd-check', 'type' => 'humanTask', 'name' => 'Second check', 'required' => false, 'discretionary' => false, 'repetition' => ['max' => 3]],
			],
		];
	}

	private function xpath(string $xml): DOMXPath {
		$doc = new DOMDocument();
		$this->assertTrue($doc->loadXML($xml, LIBXML_NONET));
		$xpath = new DOMXPath($doc);
		$xpath->registerNamespace('c', CmmnExport::NS_CMMN);

		return $xpath;
	}

	public function testTheVendoredSchemaSetIsUnedited(): void {
		foreach (self::CHECKSUMS as $name => $sum) {
			$this->assertSame($sum, hash_file('sha256', __DIR__ . '/schema/' . $name), $name . ' was edited');
		}
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function plans(): array {
		return [
			'a stage with two tasks and a milestone' => [self::plan()],
			'an empty plan' => [['objectUuid' => 'x', 'items' => []]],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('plans')]
	public function testTheExportValidatesAgainstTheCmmnSchema(array $plan): void {
		$doc = new DOMDocument();
		$doc->loadXML((new CmmnExport())->export(plan: $plan, name: 'Omgevingsvergunning'), LIBXML_NONET);

		// A booted Nextcloud (lib/base.php) installs an external entity loader
		// that refuses every entity, so the schema and its includes would not
		// load in a full-server PHPUnit leg. Allow exactly the files in the
		// local schema directory for this one validation, then restore it.
		$schemaDir      = realpath(__DIR__ . '/schema');
		$previousLoader = libxml_get_external_entity_loader();
		libxml_set_external_entity_loader(
			static function (?string $publicId, string $systemId) use ($schemaDir): ?string {
				$path = realpath($systemId);
				if ($path === false || str_starts_with($path, $schemaDir . DIRECTORY_SEPARATOR) === false) {
					return null;
				}

				return $path;
			}
		);

		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		try {
			$valid = $doc->schemaValidate(__DIR__ . '/schema/CMMN11.xsd', LIBXML_NONET);
		} finally {
			libxml_set_external_entity_loader($previousLoader);
		}

		$errors = array_map(static fn ($error): string => trim($error->message) . ' (line ' . $error->line . ')', libxml_get_errors());
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		$this->assertTrue($valid, implode("\n", $errors));
	}

	/**
	 * One casePlanModel with one stage holding two task plan items and a milestone (the schema check is testTheExportValidatesAgainstTheCmmnSchema).
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#scenario-a-plan-with-one-stage-exports
	 */
	public function testOneStageWithTwoTaskPlanItemsAndAMilestone(): void {
		$xpath = $this->xpath((new CmmnExport())->export(plan: self::plan(), name: 'Omgevingsvergunning'));

		$this->assertSame(1.0, $xpath->evaluate('count(//c:case/c:casePlanModel)'));
		$this->assertSame(1.0, $xpath->evaluate('count(//c:casePlanModel/c:stage)'));
		$this->assertSame('Intake', $xpath->evaluate('string(//c:casePlanModel/c:stage/@name)'));
		$this->assertSame(3.0, $xpath->evaluate('count(//c:casePlanModel/c:stage/c:planItem)'));
		$this->assertSame(1.0, $xpath->evaluate('count(//c:casePlanModel/c:stage/c:humanTask)'));
		$this->assertSame(1.0, $xpath->evaluate('count(//c:casePlanModel/c:stage/c:processTask)'));
		$this->assertSame(1.0, $xpath->evaluate('count(//c:casePlanModel/c:stage/c:milestone)'));
		// Position order inside the stage: register, review, complete.
		$this->assertSame('Register request', $xpath->evaluate('string(//c:casePlanModel/c:stage/c:planItem[1]/@name)'));
		$this->assertSame('Check the request', $xpath->evaluate('string(//c:casePlanModel/c:stage/c:documentation)'));
	}

	public function testDiscretionaryRequiredAndRepeatable(): void {
		$xpath = $this->xpath((new CmmnExport())->export(plan: self::plan()));

		$this->assertSame('Ask for advice', $xpath->evaluate('string(//c:casePlanModel/c:planningTable/c:discretionaryItem/@name)'));
		$this->assertSame(0.0, $xpath->evaluate('count(//c:casePlanModel/c:planItem[@name="Ask for advice"])'));
		$this->assertSame(1.0, $xpath->evaluate('count(//c:planItem[@name="Second check"]/c:itemControl/c:repetitionRule)'));
		$this->assertSame(0.0, $xpath->evaluate('count(//c:planItem[@name="Second check"]/c:itemControl/c:requiredRule)'));
		$this->assertSame(1.0, $xpath->evaluate('count(//c:planItem[@name="Review documents"]/c:itemControl/c:requiredRule)'));
		// Each plan item refers to a definition that exists.
		foreach ($xpath->query('//c:planItem|//c:discretionaryItem') as $item) {
			$ref = $item->getAttribute('definitionRef');
			$this->assertSame(1.0, $xpath->evaluate('count(//*[@id="' . $ref . '"])'), $ref);
		}
	}

	public function testCriteriaRideInExtensionElementsNotDropped(): void {
		$xpath = $this->xpath((new CmmnExport())->export(plan: self::plan()));
		$xpath->registerNamespace('o', CmmnExport::NS_EXTENSION);

		$copy = json_decode($xpath->evaluate('string(//c:planItem[@name="Review documents"]/c:extensionElements/o:criteria)'), true);
		$this->assertSame(['entryCriteria' => [['on' => 'object.updated']]], $copy);
	}
}
