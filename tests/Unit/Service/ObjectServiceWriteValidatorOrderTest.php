<?php

/**
 * The write validators run after JSON Schema has accepted, through the real prepareObjectForSave().
 *
 * REQ-SHV-003 and REQ-SHV-017 on the engine side, with a stub validator on the
 * pipeline instead of SHACL: a JSON Schema refusal reaches no validator, a
 * validator's refusal refuses the write, and an accepted write runs every
 * validator once with the write's facts.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Exception\WriteValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriteContext;
use OCA\OpenRegister\Kernel\Contracts\Core\WriteValidationOutcome;
use OCA\OpenRegister\Kernel\Contracts\Core\WriteValidatorInterface;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectCallerServices;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use OCA\OpenRegister\Service\Object\WriteValidatorPipeline;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\IAppContainer;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @covers \OCA\OpenRegister\Service\ObjectService
 * @covers \OCA\OpenRegister\Service\Object\WriteValidatorPipeline
 */
class ObjectServiceWriteValidatorOrderTest extends TestCase {

	/**
	 * The contexts the stub validator was called with.
	 *
	 * @var array<int, ObjectWriteContext>
	 */
	private array $seen = [];

	/**
	 * Prepare a create of one object; JSON Schema refuses an object whose `age` is not an integer.
	 *
	 * @param array<string, mixed> $object The object as it would be saved.
	 *
	 * @return array<string, mixed> The prepared object.
	 */
	private function prepare(array $object): array {
		$schema = new Schema();
		$schema->hydrate(['id' => 9, 'slug' => 'persoon', 'title' => 'Persoon', 'hardValidation' => true, 'properties' => ['age' => ['type' => 'integer']]]);

		$handler = $this->createMock(SaveObject::class);
		foreach (['applyAlwaysDefaults', 'applyExpressionDefaults', 'seedLifecycleFieldOnCreate'] as $step) {
			$handler->method($step)->willReturnCallback(static fn (Schema $schema, array $data): array => $data);
		}

		$validate = $this->createMock(ValidateObjectInterface::class);
		$validate->method('validateObject')->willReturnCallback(
			function (array $object): ValidationResult {
				$result = $this->createMock(ValidationResult::class);
				$result->method('isValid')->willReturn(is_int($object['age'] ?? 0));
				return $result;
			}
		);
		$validate->method('generateErrorMessage')->willReturn('age must be an integer');

		$pipeline = new WriteValidatorPipeline();
		$pipeline->register(validator: $this->stub());
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnMap([[WriteValidatorPipeline::class, $pipeline]]);

		$service = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
		$values  = [
			'currentSchema'      => $schema,
			'logger'             => $this->createMock(LoggerInterface::class),
			'saveHandler'        => $handler,
			'validateHandler'    => $validate,
			'dateTimeNormalizer' => $this->createMock(DateTimeNormalizer::class),
			'container'          => $container,
			'caller'             => new ObjectCallerServices(
				userSession: $this->createMock(IUserSession::class),
				userManager: $this->createMock(IUserManager::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
		];
		foreach ($values as $property => $value) {
			(new ReflectionProperty(ObjectService::class, $property))->setValue($service, $value);
		}

		return (new ReflectionMethod(ObjectService::class, 'prepareObjectForSave'))
			->invoke($service, $object, ['uuid' => null, 'isCreate' => true]);
	}//end prepare()

	/**
	 * A validator that records its calls and refuses an object whose `name` is `forbidden`.
	 *
	 * @return WriteValidatorInterface The stub.
	 */
	private function stub(): WriteValidatorInterface {
		$seen = &$this->seen;

		return new class($seen) implements WriteValidatorInterface {
			/**
			 * @param array<int, ObjectWriteContext> $seen The calls, by reference.
			 */
			public function __construct(private array &$seen) {
			}

			/** @return string The key. */
			public function key(): string {
				return 'test';
			}

			/**
			 * @param ObjectWriteContext $context The write.
			 *
			 * @return WriteValidationOutcome The outcome.
			 */
			public function validate(ObjectWriteContext $context): WriteValidationOutcome {
				$this->seen[] = $context;
				if (($context->object['name'] ?? null) === 'forbidden') {
					return WriteValidationOutcome::refusal(entries: [['property' => 'name', 'keyword' => 'test:forbidden', 'message' => 'Not this name.']]);
				}

				return WriteValidationOutcome::accept();
			}
		};
	}//end stub()

	/**
	 * Scenario "A JSON Schema failure returns the existing body": no validator runs.
	 *
	 * @return void
	 */
	public function testJsonSchemaFailureSkipsTheValidators(): void {
		try {
			$this->prepare(['age' => 'twelve', 'name' => 'forbidden']);
			$this->fail('JSON Schema should refuse the object.');
		} catch (ValidationException $e) {
			$this->assertSame('age must be an integer', $e->getMessage());
		}

		$this->assertSame([], $this->seen);
	}//end testJsonSchemaFailureSkipsTheValidators()

	/**
	 * Once JSON Schema accepts, a validator's refusal refuses the write.
	 *
	 * @return void
	 */
	public function testAValidatorRefusalRefusesTheWrite(): void {
		try {
			$this->prepare(['age' => 12, 'name' => 'forbidden']);
			$this->fail('The validator should refuse the object.');
		} catch (WriteValidationException $e) {
			$this->assertSame('test_violation', $e->getError());
			$this->assertSame('name', $e->getEntries()[0]['property']);
		}

		$this->assertCount(1, $this->seen);
	}//end testAValidatorRefusalRefusesTheWrite()

	/**
	 * An accepted write runs every validator once, with the object and the write's facts.
	 *
	 * @return void
	 */
	public function testAnAcceptedWriteRunsTheValidatorsOnce(): void {
		$this->assertSame(['age' => 12, 'name' => 'Ada'], $this->prepare(['age' => 12, 'name' => 'Ada']));

		$this->assertCount(1, $this->seen);
		$this->assertSame(['age' => 12, 'name' => 'Ada'], $this->seen[0]->object);
		$this->assertSame(9, $this->seen[0]->schemaId);
		$this->assertTrue($this->seen[0]->isCreate());
		$this->assertFalse($this->seen[0]->draft);
	}//end testAnAcceptedWriteRunsTheValidatorsOnce()
}//end class
