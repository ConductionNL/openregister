<?php

declare(strict_types=1);

/**
 * ValidationOperationsHandler tally and summary unit tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSchemaValidatorInterface;
use OCA\OpenRegister\Service\Settings\ValidationOperationsHandler;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The per-object tally, report opening and summary of ValidationOperationsHandler.
 *
 * validateAllObjects() never reaches these helpers (its ObjectService is always null),
 * so they are driven directly.
 */
#[CoversClass(\OCA\OpenRegister\Service\Settings\ValidationOperationsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ValidationOperationsHandlerTallyTest extends TestCase {

	/** @var ObjectSchemaValidatorInterface&MockObject */
	private ObjectSchemaValidatorInterface $writer;

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemaMapper;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private ValidationOperationsHandler $handler;

	/**
	 * Build the handler with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->writer = $this->createMock(ObjectSchemaValidatorInterface::class);
		$this->schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->handler = new ValidationOperationsHandler(
			$this->writer,
			$this->schemaMapper,
			$this->logger,
			$this->createMock(ContainerInterface::class)
		);
	}//end setUp()

	/**
	 * Invoke a private method of the handler.
	 *
	 * @param string $method The method name
	 * @param array  $args   The arguments, by position
	 *
	 * @return mixed The method's return value.
	 */
	private function call(string $method, array $args) {
		$reflection = new ReflectionMethod(ValidationOperationsHandler::class, $method);
		return $reflection->invokeArgs($this->handler, $args);
	}//end call()

	/**
	 * A small object double with the getters the handler reads.
	 *
	 * @param string|null $name The object's name, or null
	 *
	 * @return object The object double.
	 */
	private function object(?string $name): object {
		return new class($name) {
			/**
			 * @param string|null $name The name
			 */
			public function __construct(private ?string $name) {
			}

			/** @return string */
			public function getUuid(): string {
				return 'uuid-1';
			}

			/** @return string|null */
			public function getName(): ?string {
				return $this->name;
			}

			/** @return string */
			public function getRegister(): string {
				return '3';
			}

			/** @return string */
			public function getSchema(): string {
				return '7';
			}

			/** @return array */
			public function getObject(): array {
				return ['title' => 'x'];
			}
		};
	}//end object()

	/**
	 * A fresh report for the given number of objects.
	 *
	 * @param int $total The object count
	 *
	 * @return array The opened report.
	 */
	private function openReport(int $total): array {
		return $this->call('openReport', [$total]);
	}//end openReport()

	/**
	 * Opening a report zeroes every counter and records the total.
	 *
	 * @return void
	 */
	public function testOpenReportZeroesCountersAndRecordsTheTotal(): void {
		$this->assertSame(
			['total_objects' => 4, 'valid_objects' => 0, 'invalid_objects' => 0, 'validation_errors' => [], 'summary' => []],
			$this->openReport(4)
		);
	}//end testOpenReportZeroesCountersAndRecordsTheTotal()

	/**
	 * A valid object counts as valid and adds no error entry.
	 *
	 * @return void
	 */
	public function testAValidObjectIsCountedValid(): void {
		$schema = new Schema();
		$this->schemaMapper->expects($this->once())->method('find')->with('7')->willReturn($schema);
		$this->writer->expects($this->once())->method('validate')
			->with(['title' => 'x'], $schema)
			->willReturn(new ValidationResult(null));

		$report = $this->openReport(1);
		$reflection = new ReflectionMethod(ValidationOperationsHandler::class, 'tallyObject');
		$args = [&$report, $this->object('Name')];
		$reflection->invokeArgs($this->handler, $args);

		$this->assertSame(1, $report['valid_objects']);
		$this->assertSame(0, $report['invalid_objects']);
		$this->assertSame([], $report['validation_errors']);
	}//end testAValidObjectIsCountedValid()

	/**
	 * An invalid object is counted invalid with an entry carrying the validator's error.
	 *
	 * @return void
	 */
	public function testAnInvalidObjectIsCountedWithItsError(): void {
		$error = $this->createMock(ValidationError::class);
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->writer->method('validate')->willReturn(new ValidationResult($error));

		$report = $this->openReport(1);
		$reflection = new ReflectionMethod(ValidationOperationsHandler::class, 'tallyObject');
		$args = [&$report, $this->object('Name')];
		$reflection->invokeArgs($this->handler, $args);

		$this->assertSame(0, $report['valid_objects']);
		$this->assertSame(1, $report['invalid_objects']);
		$this->assertSame(
			[['object_id' => 'uuid-1', 'object_name' => 'Name', 'register' => '3', 'schema' => '7', 'errors' => $error]],
			$report['validation_errors']
		);
	}//end testAnInvalidObjectIsCountedWithItsError()

	/**
	 * A validation that throws is logged and counted invalid; a nameless object is named by its uuid.
	 *
	 * @return void
	 */
	public function testAThrowingValidationIsLoggedAndCountedInvalid(): void {
		$this->schemaMapper->method('find')->willThrowException(new RuntimeException('schema gone'));
		$this->logger->expects($this->once())->method('warning')
			->with('[ValidationOperationsHandler] Validating an object threw', $this->arrayHasKey('exception'));

		$report = $this->openReport(1);
		$reflection = new ReflectionMethod(ValidationOperationsHandler::class, 'tallyObject');
		$args = [&$report, $this->object(null)];
		$reflection->invokeArgs($this->handler, $args);

		$this->assertSame(1, $report['invalid_objects']);
		$this->assertSame(
			[['object_id' => 'uuid-1', 'object_name' => 'uuid-1', 'register' => '3', 'schema' => '7', 'errors' => ['Validation failed: schema gone']]],
			$report['validation_errors']
		);
	}//end testAThrowingValidationIsLoggedAndCountedInvalid()

	/**
	 * The summary rounds the success rate to two decimals and reports the errors.
	 *
	 * @return void
	 */
	public function testSummaryRoundsTheSuccessRateAndCountsErrors(): void {
		$report = [
			'total_objects' => 3,
			'valid_objects' => 2,
			'invalid_objects' => 1,
			'validation_errors' => [['object_id' => 'a']],
		];

		$this->assertSame(
			['validation_success_rate' => 66.67, 'has_errors' => true, 'error_count' => 1],
			$this->call('summarise', [$report])
		);
	}//end testSummaryRoundsTheSuccessRateAndCountsErrors()

	/**
	 * With no objects the summary keeps the full success rate and reports no errors.
	 *
	 * @return void
	 */
	public function testSummaryOfAnEmptyReportIsAFullSuccess(): void {
		$this->assertSame(
			['validation_success_rate' => 100, 'has_errors' => false, 'error_count' => 0],
			$this->call('summarise', [$this->openReport(0)])
		);
	}//end testSummaryOfAnEmptyReportIsAFullSuccess()
}//end class
