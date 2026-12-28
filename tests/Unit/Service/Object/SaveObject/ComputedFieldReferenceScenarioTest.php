<?php

/**
 * Scenario tests for cross-reference lookups, collection length and removed computed fields.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectWriterInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Service\MappingServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedPass;
use OCA\OpenRegister\Twig\MappingExtension;
use OCA\OpenRegister\Twig\MappingRuntime;
use OCA\OpenRegister\Twig\MappingRuntimeLoader;
use OCA\OpenRegister\Twig\MappingTwigInstallerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Twig\Environment;

/**
 * The spec's reference, collection-length and schema-change scenarios with the spec's own names.
 *
 * @covers \OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler
 */
class ComputedFieldReferenceScenarioTest extends TestCase {

	/**
	 * Run one pass over a schema, with a mapper that holds the given objects by UUID.
	 *
	 * @param array<string, mixed>                $properties The schema properties.
	 * @param array<string, mixed>                $data       The object data.
	 * @param array<string, array<string, mixed>> $stored     The referenced objects by UUID.
	 * @param string                              $evaluateOn The pass.
	 * @param array<int, string>                  $looked     Receives every UUID the mapper was asked for.
	 *
	 * @return array<string, mixed> The data after the pass.
	 */
	private function pass(array $properties, array $data, array $stored=[], string $evaluateOn='save', array &$looked=[]): array {
		$schema = new Schema();
		$schema->setProperties($properties);

		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('find')->willReturnCallback(
			function (...$args) use ($stored, &$looked): ObjectEntity {
				$identifier = $args['identifier'] ?? $args[0];
				$looked[]   = $identifier;
				$entity     = new ObjectEntity();
				$entity->setObject($stored[$identifier]);
				return $entity;
			}
		);

		$handler = new ComputedFieldHandler(
			objectMapper: $mapper,
			mappingTwig: $this->mappingTwig(),
			logger: $this->createMock(LoggerInterface::class)
		);

		return $handler->evaluateComputedFields($data, new ComputedPass(schema: $schema, evaluateOn: $evaluateOn));
	}//end pass()

	/**
	 * The orders schema: a klant reference and a computed klant name.
	 *
	 * @return array<string, mixed>
	 */
	private static function orders(): array {
		return [
			'klant'      => ['type' => 'string', 'format' => 'uuid'],
			'klant_naam' => ['type' => 'string', 'computed' => ['expression' => '{{ _ref.klant.naam }}', 'evaluateOn' => 'save']],
		];
	}//end orders()

	/**
	 * The klant's UUID is resolved through the mapper and its name becomes the computed value.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-lookup-a-property-from-a-referenced-object
	 *
	 * @return void
	 */
	public function testLookupAPropertyFromAReferencedObject(): void {
		$looked = [];
		$stored = $this->pass(
			properties: self::orders(),
			data: ['klant' => 'uuid-utrecht'],
			stored: ['uuid-utrecht' => ['naam' => 'Gemeente Utrecht']],
			looked: $looked
		);

		$this->assertSame(['uuid-utrecht'], $looked);
		$this->assertSame('Gemeente Utrecht', $stored['klant_naam']);
	}//end testLookupAPropertyFromAReferencedObject()

	/**
	 * A reference that is not set resolves to nothing, and the expression renders an empty value.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-null-reference-returns-empty-data
	 *
	 * @return void
	 */
	public function testNullReferenceReturnsEmptyData(): void {
		$looked = [];
		$stored = $this->pass(properties: self::orders(), data: ['klant' => null], looked: $looked);

		$this->assertSame([], $looked);
		$this->assertTrue(($stored['klant_naam'] ?? '') === '' || $stored['klant_naam'] === null);
	}//end testNullReferenceReturnsEmptyData()

	/**
	 * A nested value is readable when the referenced object stores it itself.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-nested-cross-reference-within-depth-limit
	 *
	 * @return void
	 */
	public function testANestedValueIsReadFromTheReferencedObjectItself(): void {
		$properties = [
			'klant'           => ['type' => 'string', 'format' => 'uuid'],
			'organisatie'     => ['type' => 'string', 'computed' => ['expression' => '{{ _ref.klant.organisatie_naam }}', 'evaluateOn' => 'save']],
		];
		$looked = [];
		$stored = $this->pass(
			properties: $properties,
			data: ['klant' => 'uuid-klant'],
			stored: ['uuid-klant' => ['organisatie_naam' => 'Stichting Noord', 'organisatie' => 'uuid-org']],
			looked: $looked
		);

		$this->assertSame(['uuid-klant'], $looked);
		$this->assertSame('Stichting Noord', $stored['organisatie']);
	}//end testANestedValueIsReadFromTheReferencedObjectItself()

	/**
	 * The reference held by a referenced object is not followed: one lookup, an empty value.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-cross-reference-exceeding-max_ref_depth
	 *
	 * @return void
	 */
	public function testAReferenceOfAReferencedObjectIsNotFollowed(): void {
		$properties = [
			'klant'        => ['type' => 'string', 'format' => 'uuid'],
			'organisatie'  => ['type' => 'string', 'computed' => ['expression' => '{{ _ref.klant.organisatie.naam }}', 'evaluateOn' => 'save']],
		];
		$looked = [];
		$stored = $this->pass(
			properties: $properties,
			data: ['klant' => 'uuid-klant'],
			stored: ['uuid-klant' => ['organisatie' => 'uuid-org'], 'uuid-org' => ['naam' => 'Stichting Noord']],
			looked: $looked
		);

		$this->assertSame(['uuid-klant'], $looked);
		$this->assertTrue(($stored['organisatie'] ?? '') === '' || $stored['organisatie'] === null);
	}//end testAReferenceOfAReferencedObjectIsNotFollowed()

	/**
	 * The length filter over an array of five UUIDs gives five.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-count-of-related-objects
	 *
	 * @return void
	 */
	public function testCountOfRelatedObjects(): void {
		$properties = [
			'taken'        => ['type' => 'array', 'items' => ['type' => 'string']],
			'aantal_taken' => ['type' => 'integer', 'computed' => ['expression' => '{{ taken|length }}', 'evaluateOn' => 'save']],
		];
		$uuids      = ['a-1', 'a-2', 'a-3', 'a-4', 'a-5'];

		$stored = $this->pass(properties: $properties, data: ['taken' => $uuids]);

		$this->assertSame(5, $stored['aantal_taken']);
	}//end testCountOfRelatedObjects()

	/**
	 * The schema of a project whose regels are references and whose totals read `_ref_list.regels`.
	 *
	 * @return array<string, mixed>
	 */
	private static function projectTotals(): array {
		$sum = '_ref_list.regels|map(r => r.bedrag)|reduce((c, v) => c + v, 0)';

		$average = $average;

		$count   = '_ref_list.regels|length';
		$average = '{{ ('.$count.') > 0 ? ('.$sum.') / ('.$count.') : 0 }}';

		return [
			'regels'  => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uuid']],
			'aantal'  => ['type' => 'integer', 'computed' => ['expression' => '{{ _ref_list.regels|length }}', 'evaluateOn' => 'save']],
			'totaal'  => ['type' => 'integer', 'computed' => ['expression' => '{{ '.$sum.' }}', 'evaluateOn' => 'save']],
			'gemiddeld' => ['type' => 'integer', 'computed' => ['expression' => $average, 'evaluateOn' => 'save']],
		];
	}//end projectTotals()

	/**
	 * SUM and AVG of a property across the referenced objects, through `_ref_list`.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-sum-of-a-property-across-related-objects
	 * @spec openspec/specs/computed-fields/spec.md#scenario-avg-of-a-property-across-related-objects
	 *
	 * @return void
	 */
	public function testSumAndAverageAcrossRelatedObjects(): void {
		$looked = [];
		$stored = $this->pass(
			properties: self::projectTotals(),
			data: ['regels' => ['r-1', 'r-2', 'r-3']],
			stored: ['r-1' => ['bedrag' => 10], 'r-2' => ['bedrag' => 20], 'r-3' => ['bedrag' => 60]],
			looked: $looked
		);

		$this->assertSame(['r-1', 'r-2', 'r-3'], array_values(array_unique($looked)));
		$this->assertSame(3, $stored['aantal']);
		$this->assertSame(90, $stored['totaal']);
		$this->assertSame(30, $stored['gemiddeld']);
	}//end testSumAndAverageAcrossRelatedObjects()

	/**
	 * An expression that does not read `_ref_list` looks up none of the referenced objects of an array.
	 *
	 * @return void
	 */
	public function testAnExpressionWithoutRefListLooksUpNoArrayReferences(): void {
		$properties = [
			'regels' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uuid']],
			'aantal' => ['type' => 'integer', 'computed' => ['expression' => '{{ regels|length }}', 'evaluateOn' => 'save']],
		];
		$looked = [];
		$stored = $this->pass(
			properties: $properties,
			data: ['regels' => ['r-1', 'r-2', 'r-3']],
			stored: ['r-1' => ['bedrag' => 10], 'r-2' => ['bedrag' => 20], 'r-3' => ['bedrag' => 60]],
			looked: $looked
		);

		$this->assertSame([], $looked);
		$this->assertSame(3, $stored['aantal']);
	}//end testAnExpressionWithoutRefListLooksUpNoArrayReferences()

	/**
	 * An empty collection gives 0 for COUNT, SUM and AVG, without a division by zero.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-empty-collection-returns-zero-for-aggregation
	 *
	 * @return void
	 */
	public function testEmptyCollectionReturnsZeroForAggregation(): void {
		$stored = $this->pass(properties: self::projectTotals(), data: ['regels' => []]);

		$this->assertSame(0, $stored['aantal']);
		$this->assertSame(0, $stored['totaal']);
		$this->assertSame(0, $stored['gemiddeld']);
	}//end testEmptyCollectionReturnsZeroForAggregation()

	/**
	 * A read-time computed field is evaluated for every object of a listing page.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-read-time-computed-field-in-bulk-listing
	 *
	 * @return void
	 */
	public function testReadTimeComputedFieldInBulkListing(): void {
		$properties = [
			'aantal'  => ['type' => 'integer'],
			'dubbel'  => ['type' => 'integer', 'computed' => ['expression' => '{{ aantal * 2 }}', 'evaluateOn' => 'read']],
		];

		for ($i = 1; $i <= 50; $i++) {
			$page = $this->pass(properties: $properties, data: ['aantal' => $i], evaluateOn: 'read');
			$this->assertSame($i * 2, $page['dubbel']);
		}
	}//end testReadTimeComputedFieldInBulkListing()

	/**
	 * The sandboxed environment allows generateUuid() and it returns a valid UUID.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-built-in-mapping-functions-available-in-computed-context
	 *
	 * @return void
	 */
	public function testBuiltInMappingFunctionsAvailableInComputedContext(): void {
		$properties = [
			'naam' => ['type' => 'string'],
			'uuid' => ['type' => 'string', 'computed' => ['expression' => '{{ generateUuid() }}', 'evaluateOn' => 'save']],
		];

		$stored = $this->pass(properties: $properties, data: ['naam' => 'x']);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', (string) $stored['uuid']);
	}//end testBuiltInMappingFunctionsAvailableInComputedContext()

	/**
	 * Once the computed attribute is gone the stored value stays and is no longer touched by a pass.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-computed-field-removed-from-schema
	 *
	 * @return void
	 */
	public function testComputedFieldRemovedFromSchema(): void {
		$properties = [
			'voornaam'      => ['type' => 'string'],
			'volledigeNaam' => ['type' => 'string'],
		];
		$data       = ['voornaam' => 'Jan', 'volledigeNaam' => 'Jan de Vries'];

		$stored = $this->pass(properties: $properties, data: $data);

		$this->assertSame($data, $stored);

		$edited = $this->pass(properties: $properties, data: ['volledigeNaam' => 'Handmatig'] + $data);
		$this->assertSame('Handmatig', $edited['volledigeNaam']);
	}//end testComputedFieldRemovedFromSchema()

	/**
	 * A read-time pass computes the value without any write: the mapper is only asked to read.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-read-time-computed-fields-are-not-audited
	 *
	 * @return void
	 */
	public function testReadTimeComputedFieldsAreNotAudited(): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'aantal' => ['type' => 'integer'],
				'dubbel' => ['type' => 'integer', 'computed' => ['expression' => '{{ aantal * 2 }}', 'evaluateOn' => 'read']],
			]
		);

		// Nothing the writer role offers (insert, update, delete, bulk save) may be called: no row, so no audit row.
		$mapper = $this->createMock(MagicMapperInterface::class);
		foreach ((new \ReflectionClass(MagicObjectWriterInterface::class))->getMethods() as $method) {
			$mapper->expects($this->never())->method($method->getName());
		}

		$handler = new ComputedFieldHandler(
			objectMapper: $mapper,
			mappingTwig: $this->mappingTwig(),
			logger: $this->createMock(LoggerInterface::class)
		);

		$first  = $handler->evaluateComputedFields(['aantal' => 4], new ComputedPass(schema: $schema, evaluateOn: 'read'));
		// The source data changes; the computed value follows on the next read, still without a write.
		$second = $handler->evaluateComputedFields(['aantal' => 5], new ComputedPass(schema: $schema, evaluateOn: 'read'));

		$this->assertSame(8, $first['dubbel']);
		$this->assertSame(10, $second['dubbel']);
	}//end testReadTimeComputedFieldsAreNotAudited()

	/**
	 * The mapping extension and a stand-in runtime loader, installed as the app does.
	 *
	 * @return MappingTwigInstallerInterface The installer.
	 */
	private function mappingTwig(): MappingTwigInstallerInterface {
		$installer = $this->createMock(MappingTwigInstallerInterface::class);
		$runtime   = new MappingRuntime(
			mappingService: $this->createMock(MappingServiceInterface::class),
			mappingMapper: $this->createMock(MappingMapperInterface::class)
		);
		$loader    = $this->createMock(MappingRuntimeLoader::class);
		$loader->method('load')->willReturnMap([[MappingRuntime::class, $runtime]]);
		$installer->method('installOn')->willReturnCallback(
			static function (Environment $twig) use ($loader): void {
				$twig->addExtension(new MappingExtension());
				$twig->addRuntimeLoader($loader);
			}
		);

		return $installer;
	}//end mappingTwig()
}//end class
