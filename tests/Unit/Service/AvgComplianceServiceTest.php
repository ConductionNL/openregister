<?php

/**
 * AvgComplianceService: which schemas hold personal data without a processing
 * activity on the schema or its register, and the totals of a compliance run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\AvgComplianceService;
use OCA\OpenRegister\Service\UnclassifiedProcessing;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#automated-pii-detection
 */
#[CoversClass(AvgComplianceService::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
final class AvgComplianceServiceTest extends TestCase {

	/** @var array<string, Register> */
	private array $registers = [];

	/** @var array<string, Schema> */
	private array $schemas = [];

	private LoggerInterface $logger;

	private UnclassifiedProcessing $unclassified;

	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->unclassified = $this->createMock(UnclassifiedProcessing::class);
	}

	/**
	 * A query builder whose fluent calls return itself and whose query answers the rows, or throws.
	 *
	 * @param array<int, array<string, mixed>>|RuntimeException $rows The aggregated rows, or the failure.
	 */
	private function db(array|RuntimeException $rows): IDBConnection {
		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'selectAlias', 'from', 'innerJoin', 'where', 'groupBy'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('count')->willReturn($this->createMock(IQueryFunction::class));
		$qb->method('func')->willReturn($func);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));

		if ($rows instanceof RuntimeException) {
			$qb->method('executeQuery')->willThrowException($rows);
		} else {
			$result = $this->createMock(IResult::class);
			$result->method('fetchAll')->willReturn($rows);
			$qb->method('executeQuery')->willReturn($result);
		}

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		return $db;
	}

	private function catalog(): SchemaCatalogInterface {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(
			fn (string|int $id): Register => $this->registers[(string)$id] ?? throw new DoesNotExistException('no register ' . $id)
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			fn (string|int $id): Schema => $this->schemas[(string)$id] ?? throw new DoesNotExistException('no schema ' . $id)
		);

		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);
		return $catalog;
	}

	/**
	 * @param array<int, array<string, mixed>>|RuntimeException $rows
	 */
	private function service(array|RuntimeException $rows): AvgComplianceService {
		return new AvgComplianceService(
			db: $this->db(rows: $rows),
			catalog: $this->catalog(),
			logger: $this->logger,
			unclassified: $this->unclassified,
		);
	}

	/**
	 * @param array<string, mixed> $configuration
	 */
	private function addSchema(string $id, string $title, array $configuration = []): void {
		$schema = new Schema();
		$schema->setTitle($title);
		$schema->setConfiguration($configuration);
		$this->schemas[$id] = $schema;
	}

	/**
	 * @param array<string, mixed> $configuration
	 */
	private function addRegister(string $id, array $configuration = []): void {
		$register = new Register();
		$register->setConfiguration($configuration);
		$this->registers[$id] = $register;
	}

	public function testSchemaWithPiiAndNoAnnotationIsAnIssue(): void {
		$this->addRegister(id: '1');
		$this->addSchema(id: '7', title: 'Persons');

		$issues = $this->service(rows: [['register_id' => 1, 'schema_id' => 7, 'pii_count' => '12']])->findUnannotatedSchemasWithPii();

		$this->assertSame(
			[
				[
					'registerId' => '1',
					'schemaId' => '7',
					'schemaTitle' => 'Persons',
					'piiCount' => 12,
					'registerHasAnnotation' => false,
					'schemaHasAnnotation' => false,
				],
			],
			$issues
		);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function attributedConfigurations(): array {
		return [
			'legacy annotation' => [[AvgComplianceService::ANNOTATION_KEY => 'klantcontact']],
			'dialect default'   => [[AvgComplianceService::DIALECT_KEY => ['attribution' => ['default' => 'klantcontact']]]],
		];
	}

	/**
	 * @param array<string, mixed> $configuration
	 */
	#[DataProvider('attributedConfigurations')]
	public function testAnAnnotatedSchemaIsNoIssue(array $configuration): void {
		$this->addRegister(id: '1');
		$this->addSchema(id: '7', title: 'Persons', configuration: $configuration);

		$this->assertSame([], $this->service(rows: [['register_id' => '1', 'schema_id' => '7', 'pii_count' => 3]])->findUnannotatedSchemasWithPii());
	}

	/**
	 * @param array<string, mixed> $configuration
	 */
	#[DataProvider('attributedConfigurations')]
	public function testAnAnnotatedRegisterCoversItsSchemas(array $configuration): void {
		$this->addRegister(id: '1', configuration: $configuration);
		$this->addSchema(id: '7', title: 'Persons');

		$this->assertSame([], $this->service(rows: [['register_id' => '1', 'schema_id' => '7', 'pii_count' => 3]])->findUnannotatedSchemasWithPii());
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function unattributedConfigurations(): array {
		return [
			'empty legacy annotation'   => [[AvgComplianceService::ANNOTATION_KEY => '']],
			'non-string legacy'         => [[AvgComplianceService::ANNOTATION_KEY => ['klantcontact']]],
			'dialect without default'   => [[AvgComplianceService::DIALECT_KEY => ['attribution' => []]]],
			'dialect with empty default' => [[AvgComplianceService::DIALECT_KEY => ['attribution' => ['default' => '']]]],
			'dialect attribution string' => [[AvgComplianceService::DIALECT_KEY => ['attribution' => 'klantcontact']]],
			'dialect not an array'      => [[AvgComplianceService::DIALECT_KEY => 'klantcontact']],
		];
	}

	/**
	 * @param array<string, mixed> $configuration
	 */
	#[DataProvider('unattributedConfigurations')]
	public function testAnIncompleteAnnotationDoesNotCount(array $configuration): void {
		$this->addRegister(id: '1', configuration: $configuration);
		$this->addSchema(id: '7', title: 'Persons', configuration: $configuration);

		$issues = $this->service(rows: [['register_id' => '1', 'schema_id' => '7', 'pii_count' => 2]])->findUnannotatedSchemasWithPii();

		$this->assertCount(1, $issues);
		$this->assertSame('7', $issues[0]['schemaId']);
	}

	public function testRowsWithoutARegisterOrSchemaAreSkipped(): void {
		$this->addSchema(id: '7', title: 'Persons');

		$issues = $this->service(
			rows: [
				['register_id' => null, 'schema_id' => '7', 'pii_count' => 4],
				['register_id' => '1', 'schema_id' => '', 'pii_count' => 4],
				['pii_count' => 4],
			]
		)->findUnannotatedSchemasWithPii();

		$this->assertSame([], $issues);
	}

	public function testAMissingSchemaIsAnIssueWithoutATitle(): void {
		$issues = $this->service(rows: [['register_id' => '9', 'schema_id' => '99', 'pii_count' => 1]])->findUnannotatedSchemasWithPii();

		$this->assertCount(1, $issues);
		$this->assertSame('', $issues[0]['schemaTitle']);
		$this->assertSame('9', $issues[0]['registerId']);
		$this->assertSame(1, $issues[0]['piiCount']);
	}

	public function testOnlyTheUnannotatedRowsOfManyAreReported(): void {
		$this->addRegister(id: '1');
		$this->addRegister(id: '2', configuration: [AvgComplianceService::ANNOTATION_KEY => 'hr']);
		$this->addSchema(id: '7', title: 'Persons');
		$this->addSchema(id: '8', title: 'Employees');
		$this->addSchema(id: '9', title: 'Contacts', configuration: [AvgComplianceService::ANNOTATION_KEY => 'kcc']);

		$issues = $this->service(
			rows: [
				['register_id' => '1', 'schema_id' => '7', 'pii_count' => 5],
				['register_id' => '2', 'schema_id' => '8', 'pii_count' => 6],
				['register_id' => '1', 'schema_id' => '9', 'pii_count' => 7],
			]
		)->findUnannotatedSchemasWithPii();

		$this->assertSame(['7'], array_column($issues, 'schemaId'));
	}

	public function testAFailingAggregationIsLoggedAndReportsNothing(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Failed to aggregate PII by schema'),
			['error' => 'database gone']
		);

		$this->assertSame([], $this->service(rows: new RuntimeException('database gone'))->findUnannotatedSchemasWithPii());
	}

	public function testCountUnclassifiedProcessingPassesTheCountThrough(): void {
		$this->unclassified->method('count')->willReturn(42);

		$this->assertSame(42, $this->service(rows: [])->countUnclassifiedProcessing());
	}

	public function testAFailingUnclassifiedCountIsLoggedAndZero(): void {
		$this->unclassified->method('count')->willThrowException(new RuntimeException('no table'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Failed to count unclassified processing'),
			['error' => 'no table']
		);

		$this->assertSame(0, $this->service(rows: [])->countUnclassifiedProcessing());
	}

	public function testRunAllChecksReportsIssuesAndTotals(): void {
		$this->addRegister(id: '1');
		$this->addSchema(id: '7', title: 'Persons');
		$this->addSchema(id: '8', title: 'Cases');
		$this->unclassified->method('count')->willReturn(3);

		$report = $this->service(
			rows: [
				['register_id' => '1', 'schema_id' => '7', 'pii_count' => 5],
				['register_id' => '1', 'schema_id' => '8', 'pii_count' => 1],
			]
		)->runAllChecks();

		$this->assertSame(['unannotatedSchemasWithPii', 'unclassifiedProcessing'], array_keys($report['totals']));
		$this->assertSame(2, $report['totals']['unannotatedSchemasWithPii']);
		$this->assertSame(3, $report['totals']['unclassifiedProcessing']);
		$this->assertSame(['7', '8'], array_column($report['issues']['unannotatedSchemasWithPii'], 'schemaId'));
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $report['generated']));
	}
}
