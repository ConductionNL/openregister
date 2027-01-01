<?php

/**
 * A change to a referenced object refreshes the materialised values that read
 * the changed field: a case type that starts listing flows re-saves its cases,
 * so their `hasStartableFlows` follows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\ReferencedCalculationRefresher;
use OCP\IUserSession;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Calculation\ReferencedCalculationRefresher::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\PropertyCalculations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\ReferencePointer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\ReferencedChange::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Calculation\MaterialisedReferenceReads::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Calculation\ReferencingSchemaLoader::class)]
class ReferencedCalculationRefresherTest extends TestCase {

	/**
	 * The case type schema.
	 *
	 * @return Schema
	 */
	private static function caseTypeSchema(): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('caseType');
		return $schema;
	}//end caseTypeSchema()

	/**
	 * The case schema, reading `@ref.caseType.startableFlows` in a materialised calculation.
	 *
	 * @return Schema
	 */
	private static function caseSchema(): Schema {
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('case');
		$schema->setProperties(['title' => ['type' => 'string'], 'caseType' => ['type' => 'string'], 'statusHistory' => ['type' => 'string']]);
		$schema->setConfiguration([
			'x-openregister-references'   => [
				'caseType' => ['schema' => 'caseType', 'mode' => 'relatedObject', 'field' => 'caseType'],
			],
			'x-openregister-calculations' => [
				'hasStartableFlows' => [
					'materialise' => true,
					'expression'  => ['ne' => [['prop' => '@ref.caseType.startableFlows'], null]],
				],
			],
		]);
		return $schema;
	}//end caseSchema()

	/**
	 * A refresher over a register with the two schemas and one case of the type.
	 *
	 * @param ObjectService    $service The object service the re-saves go through.
	 * @param MagicMapper|null $rows    The referrer lookup, a fresh mock when null.
	 *
	 * @return ReferencedCalculationRefresher
	 */
	private function refresher(ObjectService $service, ?MagicMapper $rows=null): ReferencedCalculationRefresher {
		$register = new Register();
		$register->setId(7);
		$register->setSchemas([1, 2]);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(
			callback: static function (string|int $id): Schema {
				if ((string) $id === '2') {
					return self::caseSchema();
				}

				return self::caseTypeSchema();
			}
		);
		$schemas->method('findMultipleOptimized')->willReturnCallback(
			callback: static fn (array $ids): array => array_map(
				static fn (int $id): Schema => ($id === 2 ? self::caseSchema() : self::caseTypeSchema()),
				array_combine($ids, $ids)
			)
		);
		$schemas->method('findAllWithConfigurationKey')->willReturnCallback(
			callback: static fn (string $key): array => array_values(
				array_filter(
					[self::caseTypeSchema(), self::caseSchema()],
					static fn (Schema $schema): bool => array_key_exists($key, ($schema->getConfiguration() ?? []))
				)
			)
		);

		$case = new ObjectEntity();
		$case->setUuid('case-1');
		$case->setRegister('7');
		$case->setSchema('2');
		// As the read hands it back: the JSON the string-typed statusHistory holds, decoded.
		$case->setObject(['title' => 'Zaak', 'caseType' => 'type-1', 'statusHistory' => [['status' => 'ontvangen']]]);

		$rows ??= $this->createMock(MagicMapper::class);
		$rows->method('findAllInRegisterSchemaTable')->willReturnCallback(
			callback: static function (RegisterSchema $table, ListQuery $listing) use ($case): array {
				$args = [$table->register, $table->schema, $listing->limitOrNull(), $listing->offset, ($listing->filters === [] ? null : $listing->filters), $listing->sort];
				if (in_array(['caseType' => 'type-1'], $args, true) === true) {
					return [$case];
				}

				return [];
			}
		);

		$types     = new \OCA\OpenRegister\Service\Object\SchemaTypeConverter();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($id === \OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface::class ? $types : $service)
		);

		return new ReferencedCalculationRefresher(
			new \OCA\OpenRegister\Db\SchemaCatalog(registers: $registers, schemas: $schemas, tables: $rows),
			$container,
			new NullLogger()
		);
	}//end refresher()

	/**
	 * A case type version.
	 *
	 * @param array<string, mixed> $data Its data.
	 *
	 * @return ObjectEntity
	 */
	private static function caseType(array $data): ObjectEntity {
		$type = new ObjectEntity();
		$type->setUuid('type-1');
		$type->setRegister('7');
		$type->setSchema('1');
		$type->setObject($data);
		return $type;
	}//end caseType()

	/**
	 * The case type starts listing flows: its case is re-saved.
	 *
	 * @e2e computed-fields::a-case-type-starts-listing-flows
	 *
	 * @return void
	 */
	public function testAChangedReadFieldReSavesTheReferringObjects(): void {
		$service = $this->createMock(ObjectService::class);
		$service->expects($this->once())->method('saveObject')->with(
			$this->callback(static fn (array $object): bool => ($object['caseType'] ?? null) === 'type-1')
		);

		$saved = $this->refresher(service: $service)->refresh(
			updated: self::caseType(data: ['title' => 'Woo', 'startableFlows' => ['flow-1']]),
			old: self::caseType(data: ['title' => 'Woo'])
		);

		$this->assertSame(1, $saved);
	}//end testAChangedReadFieldReSavesTheReferringObjects()

	/**
	 * The re-saved case's own expression turns true once its case type lists a flow.
	 *
	 * @e2e computed-fields::a-case-type-starts-listing-flows
	 *
	 * @return void
	 */
	public function testTheCaseExpressionIsTrueOnceTheCaseTypeListsFlows(): void {
		$expression = self::caseSchema()->getConfiguration()['x-openregister-calculations']['hasStartableFlows']['expression'];
		$session    = $this->createMock(IUserSession::class);
		$evaluator  = new CalculationEvaluator(new PlaceholderResolver($session));

		$before = $evaluator->evaluate(['@ref' => ['caseType' => ['title' => 'Woo']]], $expression);
		$after  = $evaluator->evaluate(['@ref' => ['caseType' => ['title' => 'Woo', 'startableFlows' => ['flow-1']]]], $expression);

		$this->assertFalse($before);
		$this->assertTrue($after);
	}//end testTheCaseExpressionIsTrueOnceTheCaseTypeListsFlows()

	/**
	 * The re-save hands a decoded string-typed value back as the stored JSON string.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function testTheReSaveRestoresDecodedStringTypedValues(): void {
		$service = $this->createMock(ObjectService::class);
		$service->expects($this->once())->method('saveObject')->with(
			$this->callback(static fn (array $object): bool => ($object['statusHistory'] ?? null) === '[{"status":"ontvangen"}]')
		);

		$this->refresher(service: $service)->refresh(
			updated: self::caseType(data: ['title' => 'Woo', 'startableFlows' => ['flow-1']]),
			old: self::caseType(data: ['title' => 'Woo'])
		);
	}//end testTheReSaveRestoresDecodedStringTypedValues()

	/**
	 * A change to a field no calculation reads re-saves nothing.
	 *
	 * @return void
	 */
	public function testAChangeNoCalculationReadsReSavesNothing(): void {
		$service = $this->createMock(ObjectService::class);
		$service->expects($this->never())->method('saveObject');

		$saved = $this->refresher(service: $service)->refresh(
			updated: self::caseType(data: ['title' => 'Woo-verzoek', 'startableFlows' => ['flow-1']]),
			old: self::caseType(data: ['title' => 'Woo', 'startableFlows' => ['flow-1']])
		);

		$this->assertSame(0, $saved);
	}//end testAChangeNoCalculationReadsReSavesNothing()

	/**
	 * The guard: when no materialised `@ref` reads the changed field, no
	 * referring object is even looked up, let alone saved.
	 *
	 * @return void
	 */
	public function testAnUnreadChangeLooksNothingUp(): void {
		$service = $this->createMock(ObjectService::class);
		$service->expects($this->never())->method('saveObject');
		$rows = $this->createMock(MagicMapper::class);
		$rows->expects($this->never())->method('findAllInRegisterSchemaTable');

		$saved = $this->refresher(service: $service, rows: $rows)->refresh(
			updated: self::caseType(data: ['title' => 'Woo-verzoek']),
			old: self::caseType(data: ['title' => 'Woo'])
		);

		$this->assertSame(0, $saved);
	}//end testAnUnreadChangeLooksNothingUp()

	/**
	 * The dependency names the pointing field and the fields read through it.
	 *
	 * @return void
	 */
	public function testTheDependencyNamesThePointingFieldAndTheFieldsRead(): void {
		$refresher = $this->refresher(service: $this->createMock(ObjectService::class));

		$this->assertSame(
			['caseType' => ['startableFlows']],
			$refresher->dependencies(schema: self::caseSchema(), target: self::caseTypeSchema())
		);
		$this->assertSame([], $refresher->dependencies(schema: self::caseTypeSchema(), target: self::caseSchema()));
	}//end testTheDependencyNamesThePointingFieldAndTheFieldsRead()
}//end class
