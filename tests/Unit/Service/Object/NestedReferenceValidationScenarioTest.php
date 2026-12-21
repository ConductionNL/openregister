<?php

/**
 * A `$ref` on a property of an object inside an array validates as a UUID, not as an unresolvable URI.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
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

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidationLookups;
use OCA\OpenRegister\Service\Object\ValidationSchemaSource;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The voordracht shape of the nested-reference-validation spec, through the real Opis validator.
 */
class NestedReferenceValidationScenarioTest extends TestCase {
	private const PERSON_A = '11111111-1111-4111-8111-111111111111';
	private const PERSON_B = '22222222-2222-4222-8222-222222222222';

	private ValidateObject $handler;

	/**
	 * Build the validator with real schema preparation and real Opis; only storage is mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('getBaseUrl')->willReturn('http://localhost:8080');

		$this->handler = new ValidateObject(
			schemas: new ValidationSchemaSource(config: $this->createMock(IAppConfig::class), schemaMapper: $this->createMock(SchemaMapper::class), urlGenerator: $urlGenerator),
			lookups: new ValidationLookups(objectMapper: $this->createMock(MagicMapper::class), userManager: $this->createMock(IUserManager::class)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * A schema entity carrying only a slug.
	 *
	 * @param string $slug The slug.
	 *
	 * @return Schema
	 */
	private function schema(string $slug): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setTitle('Test Schema');
		return $schema;
	}//end schema()

	/**
	 * The voordracht schema: candidates[] objects whose person is a `$ref` string.
	 *
	 * @return object
	 */
	private function voordracht(): object {
		return json_decode(
			json_encode(
				[
					'type' => 'object',
					'properties' => [
						'title' => ['type' => 'string'],
						'candidates' => [
							'type' => 'array',
							'items' => [
								'type' => 'object',
								'properties' => [
									'person' => ['type' => 'string', '$ref' => 'person-schema-slug', 'format' => 'uuid'],
									'rank' => ['type' => 'integer'],
								],
							],
						],
					],
				]
			)
		);
	}//end voordracht()

	/**
	 * The error text of a failed result, or '' when it is valid.
	 *
	 * @param ValidationResult $result The result.
	 *
	 * @return string
	 */
	private function errors(ValidationResult $result): string {
		if ($result->isValid() === true) {
			return '';
		}

		return $this->handler->generateErrorMessage($result);
	}//end errors()

	/**
	 * A valid person UUID inside candidates[] validates, with no unresolved-reference error.
	 *
	 * @spec openspec/specs/nested-reference-validation/spec.md#scenario-a-valid-uuid-in-a-nested-array-of-objects-ref-property-is-accepted
	 *
	 * @return void
	 */
	public function testAValidNestedPersonUuidIsAccepted(): void {
		$result = $this->handler->validateObject(
			['title' => 'Voordracht 2027', 'candidates' => [['person' => self::PERSON_A, 'rank' => 1]]],
			$this->schema('voordracht'),
			$this->voordracht()
		);

		$this->assertTrue($result->isValid(), 'a nested $ref uuid must validate: '.$this->errors($result));
		$this->assertStringNotContainsString('Unresolved reference', $this->errors($result));
	}//end testAValidNestedPersonUuidIsAccepted()

	/**
	 * Two candidates validate independently: a bad person on one is refused, the other is not blamed.
	 *
	 * @spec openspec/specs/nested-reference-validation/spec.md#scenario-the-same-nested-shape-continues-to-work-for-a-second-level-array-regression-guard
	 *
	 * @return void
	 */
	public function testTwoNestedReferencesValidateIndependently(): void {
		$both = $this->handler->validateObject(
			['candidates' => [['person' => self::PERSON_A], ['person' => self::PERSON_B]]],
			$this->schema('voordracht'),
			$this->voordracht()
		);
		$this->assertTrue($both->isValid(), 'two valid nested references must validate: '.$this->errors($both));

		$secondBad = $this->handler->validateObject(
			['candidates' => [['person' => self::PERSON_A], ['person' => 'not-a-person']]],
			$this->schema('voordracht'),
			$this->voordracht()
		);
		$this->assertFalse($secondBad->isValid(), 'a non-UUID nested reference must be refused');
		$this->assertSame(['candidates', 1, 'person'], $this->leafPath($secondBad));

		$firstBad = $this->handler->validateObject(
			['candidates' => [['person' => 'not-a-person'], ['person' => self::PERSON_B]]],
			$this->schema('voordracht'),
			$this->voordracht()
		);
		$this->assertFalse($firstBad->isValid(), 'a non-UUID nested reference must be refused');
		$this->assertSame(['candidates', 0, 'person'], $this->leafPath($firstBad));
	}//end testTwoNestedReferencesValidateIndependently()

	/**
	 * A top-level scalar `$ref` and an array of `$ref` strings both still validate (and refuse a non-UUID).
	 *
	 * @spec openspec/specs/nested-reference-validation/spec.md#scenario-existing-single-level-ref-support-is-unaffected
	 *
	 * @return void
	 */
	public function testSingleLevelReferencesAreUnaffected(): void {
		$scalar = json_decode(json_encode(['type' => 'object', 'properties' => ['assignee' => ['type' => 'string', '$ref' => 'person', 'format' => 'uuid']]]));
		$list   = json_decode(json_encode(['type' => 'object', 'properties' => ['members' => ['type' => 'array', 'items' => ['$ref' => 'person', 'format' => 'uuid']]]]));

		$scalarOk = $this->handler->validateObject(['assignee' => self::PERSON_A], $this->schema('task'), $scalar);
		$this->assertTrue($scalarOk->isValid(), 'a top-level $ref uuid must validate: '.$this->errors($scalarOk));
		$this->assertFalse($this->handler->validateObject(['assignee' => 'nobody'], $this->schema('task'), clone $scalar)->isValid());

		$listOk = $this->handler->validateObject(['members' => [self::PERSON_A, self::PERSON_B]], $this->schema('team'), $list);
		$this->assertTrue($listOk->isValid(), 'an array of $ref uuids must validate: '.$this->errors($listOk));
		$this->assertFalse(
			$this->handler->validateObject(['members' => [self::PERSON_A, 'nobody']], $this->schema('team'), json_decode(json_encode(['type' => 'object', 'properties' => ['members' => ['type' => 'array', 'items' => ['$ref' => 'person', 'format' => 'uuid']]]])))->isValid()
		);
	}//end testSingleLevelReferencesAreUnaffected()

	/**
	 * The data path of the deepest error.
	 *
	 * @param ValidationResult $result A failed result.
	 *
	 * @return array<int, int|string>
	 */
	private function leafPath(ValidationResult $result): array {
		$error = $result->error();
		while ($error->subErrors() !== []) {
			$error = $error->subErrors()[0];
		}

		return $error->data()->fullPath();
	}//end leafPath()
}//end class
