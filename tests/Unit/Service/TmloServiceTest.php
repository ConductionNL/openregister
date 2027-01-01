<?php

/**
 * TmloService Unit Tests
 *
 * Tests for TMLO metadata service including:
 * - Populate defaults from schema/register configuration
 * - Validate archival status transitions
 * - Validate TMLO field values
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Edepot\MdtoXmlGenerator;
use OCA\OpenRegister\Service\TmloService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for TmloService
 */
#[CoversClass(\OCA\OpenRegister\Service\TmloService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
class TmloServiceTest extends TestCase {

	/**
	 * The TmloService under test
	 *
	 * @var TmloService
	 */
	private TmloService $service;

	/**
	 * Mock register mapper
	 *
	 * @var RegisterMapper
	 */
	private RegisterMapper $registerMapper;

	/**
	 * Mock schema mapper
	 *
	 * @var SchemaMapper
	 */
	private SchemaMapper $schemaMapper;

	/**
	 * Mock logger
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Set up test fixtures
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new TmloService(
			$this->logger,
			$this->createMock(MdtoXmlGenerator::class)
		);
	}//end setUp()

	/**
	 * Test isTmloEnabled returns true when register has tmloEnabled=true.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-register-toggle/spec.md#requirement-register-level-tmlo-toggle
	 */
	public function testIsTmloEnabledTrue(): void {
		$register = new Register();
		$register->setConfiguration(['tmloEnabled' => true]);

		$this->assertTrue($this->service->isTmloEnabled($register));
	}//end testIsTmloEnabledTrue()

	/**
	 * Test isTmloEnabled returns false when tmloEnabled is not set.
	 *
	 * @return void
	 */
	public function testIsTmloEnabledFalse(): void {
		$register = new Register();
		$register->setConfiguration([]);

		$this->assertFalse($this->service->isTmloEnabled($register));
	}//end testIsTmloEnabledFalse()

	/**
	 * Test isTmloEnabled returns false when tmloEnabled is explicitly false.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-register-toggle/spec.md#requirement-register-level-tmlo-toggle
	 */
	public function testIsTmloEnabledExplicitlyFalse(): void {
		$register = new Register();
		$register->setConfiguration(['tmloEnabled' => false]);

		$this->assertFalse($this->service->isTmloEnabled($register));
	}//end testIsTmloEnabledExplicitlyFalse()

	/**
	 * Test populateDefaults sets archiefstatus to actief by default.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-register-toggle/spec.md#requirement-register-level-tmlo-toggle
	 * @spec openspec/specs/tmlo-register-toggle/spec.md#requirement-schema-level-tmlo-defaults
	 */
	public function testPopulateDefaultsSetsArchiefstatusActief(): void {
		$register = new Register();
		$register->setConfiguration(['tmloEnabled' => true]);

		$schema = new Schema();
		$schema->setConfiguration([]);

		$object = new ObjectEntity();

		$result = $this->service->populateDefaults($object, new RegisterSchema(register: $register, schema: $schema));
		$tmlo = $result->getTmlo();

		$this->assertEquals('actief', $tmlo['archiefstatus']);
		// Without schema defaults every other TMLO field is present and empty.
		$others = array_diff_key($tmlo, ['archiefstatus' => true]);
		$this->assertNotSame([], $others, 'the other TMLO fields are present');
		$this->assertSame([], array_filter($others, static fn (mixed $value): bool => $value !== null), 'and every one of them is null');
	}//end testPopulateDefaultsSetsArchiefstatusActief()

	/**
	 * Test populateDefaults merges schema defaults.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-register-toggle/spec.md#requirement-schema-level-tmlo-defaults
	 */
	public function testPopulateDefaultsMergesSchemaDefaults(): void {
		$register = new Register();
		$register->setConfiguration(['tmloEnabled' => true]);


		$schema = new Schema();
		$schema->setConfiguration([
				'tmloDefaults' => [
					'classification' => '1.1',
					'archiefnominatie' => 'vernietigen',
					'bewaarTermijn' => 'P7Y',
				],
			]);


		$object = new ObjectEntity();

		$result = $this->service->populateDefaults($object, new RegisterSchema(register: $register, schema: $schema));
		$tmlo = $result->getTmlo();

		$this->assertEquals('1.1', $tmlo['classification']);
		$this->assertEquals('vernietigen', $tmlo['archiefnominatie']);
		$this->assertEquals('P7Y', $tmlo['bewaarTermijn']);
		$this->assertEquals('actief', $tmlo['archiefstatus']);
	}//end testPopulateDefaultsMergesSchemaDefaults()

	/**
	 * Test populateDefaults does not override explicit values.
	 *
	 * @return void
	 */
	public function testPopulateDefaultsDoesNotOverrideExplicitValues(): void {
		$register = new Register();
		$register->setConfiguration(['tmloEnabled' => true]);

		$schema = new Schema();
		$schema->setConfiguration([
				'tmloDefaults' => [
					'classification' => '1.1',
				],
			]);

		$object = new ObjectEntity();
		$object->setTmlo(['classification' => '2.2']);

		$result = $this->service->populateDefaults($object, new RegisterSchema(register: $register, schema: $schema));
		$tmlo = $result->getTmlo();

		$this->assertEquals('2.2', $tmlo['classification']);
	}//end testPopulateDefaultsDoesNotOverrideExplicitValues()

	/**
	 * Test populateDefaults does nothing when TMLO is disabled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-register-toggle/spec.md#requirement-register-level-tmlo-toggle
	 */
	public function testPopulateDefaultsSkipsWhenDisabled(): void {
		$register = new Register();
		$register->setConfiguration(['tmloEnabled' => false]);

		$schema = new Schema();
		$object = new ObjectEntity();

		$result = $this->service->populateDefaults($object, new RegisterSchema(register: $register, schema: $schema));
		$tmlo = $result->getTmlo();

		$this->assertEmpty($tmlo);
	}//end testPopulateDefaultsSkipsWhenDisabled()

	/**
	 * Test populateDefaults calculates archiefactiedatum from bewaarTermijn.
	 *
	 * @return void
	 */
	public function testPopulateDefaultsCalculatesArchiefactiedatum(): void {
		$register = new Register();
		$register->setConfiguration(['tmloEnabled' => true]);


		$schema = new Schema();
		$schema->setConfiguration([
				'tmloDefaults' => [
					'bewaarTermijn' => 'P1Y',
				],
			]);


		$object = new ObjectEntity();

		$result = $this->service->populateDefaults($object, new RegisterSchema(register: $register, schema: $schema));
		$tmlo = $result->getTmlo();

		$this->assertNotNull($tmlo['archiefactiedatum']);
		// Should be approximately 1 year from now.
		$expectedDate = (new \DateTime())->modify('+1 year')->format('Y-m-d');
		$this->assertEquals($expectedDate, $tmlo['archiefactiedatum']);
	}//end testPopulateDefaultsCalculatesArchiefactiedatum()

	/**
	 * Test validateFieldValues accepts valid archiefnominatie.
	 *
	 * @return void
	 */
	public function testValidateFieldValuesAcceptsValidArchiefnominatie(): void {
		$errors = $this->service->validateFieldValues([
			'archiefnominatie' => 'blijvend_bewaren',
		]);

		$this->assertEmpty($errors);
	}//end testValidateFieldValuesAcceptsValidArchiefnominatie()

	/**
	 * Test validateFieldValues rejects invalid archiefnominatie.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-validation/spec.md#scenario-invalid-archiefnominatie-value-rejected
	 */
	public function testValidateFieldValuesRejectsInvalidArchiefnominatie(): void {
		$errors = $this->service->validateFieldValues([
			'archiefnominatie' => 'invalid_value',
		]);

		$this->assertNotEmpty($errors);
		$this->assertStringContainsString('archiefnominatie', $errors[0]);
	}//end testValidateFieldValuesRejectsInvalidArchiefnominatie()

	/**
	 * Test validateFieldValues rejects invalid bewaarTermijn.
	 *
	 * @return void
	 */
	public function testValidateFieldValuesRejectsInvalidDuration(): void {
		$errors = $this->service->validateFieldValues([
			'bewaarTermijn' => 'not-a-duration',
		]);

		$this->assertNotEmpty($errors);
		$this->assertStringContainsString('bewaarTermijn', $errors[0]);
	}//end testValidateFieldValuesRejectsInvalidDuration()

	/**
	 * Test validateFieldValues accepts valid ISO-8601 duration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-validation/spec.md#scenario-valid-iso-8601-duration-accepted
	 */
	public function testValidateFieldValuesAcceptsValidDuration(): void {
		$errors = $this->service->validateFieldValues([
			'bewaarTermijn' => 'P10Y',
		]);

		$this->assertEmpty($errors);
	}//end testValidateFieldValuesAcceptsValidDuration()

	/**
	 * Test validateStatusTransition allows actief to semi_statisch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-validation/spec.md#scenario-valid-transition-from-actief-to-semi_statisch
	 */
	public function testValidateTransitionActiefToSemiStatisch(): void {
		$errors = $this->service->validateStatusTransition(
			['archiefstatus' => 'semi_statisch'],
			'actief'
		);

		$this->assertEmpty($errors);
	}//end testValidateTransitionActiefToSemiStatisch()

	/**
	 * Test validateStatusTransition rejects actief to overgebracht.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-validation/spec.md#scenario-invalid-direct-transition-from-actief-to-overgebracht
	 */
	public function testValidateTransitionActiefToOvergebrachtRejected(): void {
		$errors = $this->service->validateStatusTransition(
			['archiefstatus' => 'overgebracht'],
			'actief'
		);

		$this->assertNotEmpty($errors);
		$this->assertStringContainsString('not allowed', $errors[0]);
	}//end testValidateTransitionActiefToOvergebrachtRejected()

	/**
	 * Test validateStatusTransition to overgebracht requires classificatie.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-validation/spec.md#scenario-transition-to-overgebracht-with-missing-fields
	 */
	public function testValidateTransitionToOvergebrachtRequiresFields(): void {
		$errors = $this->service->validateStatusTransition(
			[
				'archiefstatus' => 'overgebracht',
				'archiefnominatie' => 'blijvend_bewaren',
				'archiefactiedatum' => '2025-01-01',
				// classificatie is missing.
			],
			'semi_statisch'
		);

		$this->assertNotEmpty($errors);
		$this->assertStringContainsString('classification', $errors[0]);
	}//end testValidateTransitionToOvergebrachtRequiresFields()

	/**
	 * Test validateStatusTransition to vernietigd requires vernietigen nominatie.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-validation/spec.md#scenario-transition-to-vernietigd-with-wrong-archiefnominatie
	 */
	public function testValidateTransitionToVernietigdRequiresVernietiginNominatie(): void {
		$errors = $this->service->validateStatusTransition(
			[
				'archiefstatus' => 'vernietigd',
				'archiefnominatie' => 'blijvend_bewaren',
				'archiefactiedatum' => '2025-01-01',
				'classification' => '1.1',
				'vernietigingsCategorie' => 'cat1',
			],
			'semi_statisch'
		);

		$this->assertNotEmpty($errors);
		$this->assertStringContainsString('vernietigen', $errors[0]);
	}//end testValidateTransitionToVernietigdRequiresVernietiginNominatie()

	/**
	 * Test validateStatusTransition returns empty when no status change.
	 *
	 * @return void
	 */
	public function testValidateTransitionNoChangeReturnsEmpty(): void {
		$errors = $this->service->validateStatusTransition(
			['archiefstatus' => 'actief'],
			'actief'
		);

		$this->assertEmpty($errors);
	}//end testValidateTransitionNoChangeReturnsEmpty()

	/**
	 * Test valid transition to overgebracht with all required fields.
	 *
	 * @return void
	 */
	public function testValidTransitionToOvergebracht(): void {
		$errors = $this->service->validateStatusTransition(
			[
				'archiefstatus' => 'overgebracht',
				'archiefnominatie' => 'blijvend_bewaren',
				'archiefactiedatum' => '2025-06-01',
				'classification' => '1.1',
			],
			'semi_statisch'
		);

		$this->assertEmpty($errors);
	}//end testValidTransitionToOvergebracht()

	/**
	 * Test calculateArchiefactiedatum with valid duration.
	 *
	 * @return void
	 */
	public function testCalculateArchiefactiedatumValid(): void {
		$result = $this->service->calculateArchiveActionDate('P7Y');
		$this->assertNotNull($result);

		$expected = (new \DateTime())->modify('+7 years')->format('Y-m-d');
		$this->assertEquals($expected, $result);
	}//end testCalculateArchiefactiedatumValid()

	/**
	 * Test calculateArchiefactiedatum with invalid duration.
	 *
	 * @return void
	 */
	public function testCalculateArchiefactiedatumInvalid(): void {
		$result = $this->service->calculateArchiveActionDate('invalid');
		$this->assertNull($result);
	}//end testCalculateArchiefactiedatumInvalid()

	/**
	 * Test getSchemaDefaults returns tmloDefaults from schema configuration.
	 *
	 * @return void
	 */
	public function testGetSchemaDefaults(): void {
		$schema = new Schema();
		$schema->setConfiguration([
				'tmloDefaults' => [
					'classification' => '1.1',
					'bewaarTermijn' => 'P5Y',
				],
			]);


		$defaults = $this->service->getSchemaDefaults($schema);

		$this->assertEquals('1.1', $defaults['classification']);
		$this->assertEquals('P5Y', $defaults['bewaarTermijn']);
	}//end testGetSchemaDefaults()

	/**
	 * Test getSchemaDefaults returns empty array when no tmloDefaults.
	 *
	 * @return void
	 */
	public function testGetSchemaDefaultsEmpty(): void {
		$schema = new Schema();
		$schema->setConfiguration([]);

		$defaults = $this->service->getSchemaDefaults($schema);

		$this->assertEmpty($defaults);
	}//end testGetSchemaDefaultsEmpty()

}//end class
