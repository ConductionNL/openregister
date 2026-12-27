<?php

/**
 * The shipped DSAR registers: every policy-pack property is labelled, the denial ground is a generic key list.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use PHPUnit\Framework\TestCase;

/**
 * Reads lib/Settings/dsar_policy_pack_register.json and data_subject_request_register.json as shipped.
 */
class DsarRegisterJsonTest extends TestCase {
	/**
	 * One schema of a shipped register file.
	 *
	 * @param string $file   The register file under lib/Settings.
	 * @param string $schema The schema key.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(string $file, string $schema): array {
		$decoded = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/'.$file), true);
		$this->assertIsArray($decoded, $file.' must be valid JSON');
		$this->assertIsArray($decoded['components']['schemas'][$schema] ?? null, $schema.' must be declared in '.$file);

		return $decoded['components']['schemas'][$schema];
	}//end schema()

	/**
	 * Every property path under a schema node, descending into object properties and array items.
	 *
	 * @param array<string, mixed> $node The schema node.
	 * @param string               $path The path so far.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function propertiesOf(array $node, string $path): array {
		$found = [];
		foreach (($node['properties'] ?? []) as $name => $property) {
			$here         = $path.'.'.$name;
			$found[$here] = $property;
			$found        = array_merge($found, $this->propertiesOf(node: $property, path: $here));
			if (is_array($property['items'] ?? null) === true) {
				$found = array_merge($found, $this->propertiesOf(node: $property['items'], path: $here.'[]'));
			}
		}

		return $found;
	}//end propertiesOf()

	/**
	 * Every property of the policy pack, nested collection items included, carries a title and a description.
	 *
	 * @spec openspec/specs/dsar-policy-pack/spec.md#scenario-every-pack-property-is-human-labelled
	 *
	 * @return void
	 */
	public function testEveryPolicyPackPropertyIsHumanLabelled(): void {
		$properties = $this->propertiesOf(node: $this->schema(file: 'dsar_policy_pack_register.json', schema: 'dsarPolicyPack'), path: 'dsarPolicyPack');

		$nested = array_filter(array_keys($properties), static fn (string $path): bool => str_contains($path, '[]'));
		$this->assertNotSame([], $nested, 'the collections must declare item properties to label');

		foreach ($properties as $path => $property) {
			$this->assertNotSame('', trim((string)($property['title'] ?? '')), $path.' has no title');
			$this->assertNotSame('', trim((string)($property['description'] ?? '')), $path.' has no description');
		}
	}//end testEveryPolicyPackPropertyIsHumanLabelled()

	/**
	 * Every property of the extended data-subject-request case carries a title for its label and a description for its help text.
	 *
	 * @spec openspec/specs/dsar-case-entity/spec.md#scenario-every-added-property-is-human-labelled
	 *
	 * @return void
	 */
	public function testEveryCasePropertyIsHumanLabelled(): void {
		$case       = $this->schema(file: 'data_subject_request_register.json', schema: 'dataSubjectRequest');
		$properties = $this->propertiesOf(node: $case, path: 'dataSubjectRequest');

		foreach (['handler', 'receivedAt', 'dueAt', 'closedAt', 'dpiaRequired', 'denialGround', 'regulatorReference'] as $added) {
			$this->assertArrayHasKey('dataSubjectRequest.'.$added, $properties);
		}

		foreach ($properties as $path => $property) {
			$this->assertNotSame('', trim((string)($property['title'] ?? '')), $path.' has no title');
			$this->assertNotSame('', trim((string)($property['description'] ?? '')), $path.' has no description');
		}
	}//end testEveryCasePropertyIsHumanLabelled()

	/**
	 * The denial ground offers generic kebab-case keys only, with no statutory wording in the schema.
	 *
	 * @spec openspec/specs/dsar-case-entity/spec.md#scenario-denial-ground-is-a-config-driven-enum-not-hard-coded-wording
	 *
	 * @return void
	 */
	public function testDenialGroundIsAGenericKeyEnum(): void {
		$ground = ($this->schema(file: 'data_subject_request_register.json', schema: 'dataSubjectRequest')['properties']['denialGround'] ?? null);
		$this->assertIsArray($ground, 'dataSubjectRequest must declare denialGround');
		$this->assertIsArray($ground['enum'] ?? null, 'denialGround must be an enum declared in the schema');
		$this->assertNotSame([], $ground['enum']);

		foreach ($ground['enum'] as $key) {
			$this->assertMatchesRegularExpression('/^[a-z]+(-[a-z]+)*$/', $key, 'a denial ground is a generic key, not wording');
		}

		$this->assertDoesNotMatchRegularExpression(
			'/\b(art(\.|ikel|icle)?\s*\d|§|AVG|UAVG|GDPR\s+art)/i',
			(string)json_encode($ground['enum']),
			'no statutory citation may be baked into the allowed values'
		);
	}//end testDenialGroundIsAGenericKeyEnum()
}//end class
