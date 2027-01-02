<?php

/**
 * Unit test for evaluating a schema's administered validations on a write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rules\AdministeredValidationEvaluation;
use OCA\OpenRegister\Service\Rules\AdministeredValidations;
use OCA\OpenRegister\Service\Rules\NamedConditionLibrary;
use OCA\OpenRegister\Service\Rules\Support\AdministeredValidationChecks;
use OCA\OpenRegister\Service\Rules\ValidatedWrite;
use OCA\OpenRegister\Service\Rules\ValidationInput;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The schema's `x-openregister-validations` annotation is read only when it is a non-empty
 * list, and a write is evaluated against it with the schema's named conditions, the reader's
 * language and the object's organisation.
 */
#[CoversClass(AdministeredValidationEvaluation::class)]
#[UsesClass(AdministeredValidationChecks::class)]
#[UsesClass(ValidatedWrite::class)]
#[UsesClass(ValidationInput::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class AdministeredValidationEvaluationTest extends TestCase {

	/**
	 * The validations engine.
	 *
	 * @var AdministeredValidations&MockObject
	 */
	private AdministeredValidations&MockObject $validations;

	/**
	 * The named condition library.
	 *
	 * @var NamedConditionLibrary&MockObject
	 */
	private NamedConditionLibrary&MockObject $conditions;

	/**
	 * The unit under test.
	 *
	 * @var AdministeredValidationEvaluation
	 */
	private AdministeredValidationEvaluation $evaluation;

	/**
	 * Build the unit with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->validations = $this->createMock(AdministeredValidations::class);
		$this->conditions = $this->createMock(NamedConditionLibrary::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('getLanguageCode')->willReturn('nl');

		$this->evaluation = new AdministeredValidationEvaluation(
			checks: new AdministeredValidationChecks(validations: $this->validations, conditions: $this->conditions, l10n: $l10n)
		);
	}//end setUp()

	/**
	 * A schema with the given configuration.
	 *
	 * @param array<string, mixed> $configuration The schema configuration.
	 *
	 * @return Schema
	 */
	private function schema(array $configuration): Schema {
		$schema = new Schema();
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	/**
	 * No schema, no annotation, an empty list or a non-list all declare nothing.
	 *
	 * @return void
	 */
	public function testDeclaredOnIsNullWithoutAList(): void {
		$this->assertNull($this->evaluation->declaredOn(schema: null));
		$this->assertNull($this->evaluation->declaredOn(schema: $this->schema(configuration: [])));
		$this->assertNull($this->evaluation->declaredOn(schema: $this->schema(configuration: [AdministeredValidations::ANNOTATION => []])));
		$this->assertNull($this->evaluation->declaredOn(schema: $this->schema(configuration: [AdministeredValidations::ANNOTATION => 'required'])));
	}//end testDeclaredOnIsNullWithoutAList()

	/**
	 * A non-empty list is returned as declared.
	 *
	 * @return void
	 */
	public function testDeclaredOnReturnsTheList(): void {
		$declared = [['name' => 'einddatum-na-begindatum', 'when' => 'endsAfterStart']];

		$this->assertSame(
			$declared,
			$this->evaluation->declaredOn(schema: $this->schema(configuration: [AdministeredValidations::ANNOTATION => $declared]))
		);
	}//end testDeclaredOnReturnsTheList()

	/**
	 * A write is evaluated with the schema's annotation, its named conditions, the language and the organisation.
	 *
	 * @return void
	 */
	public function testEvaluatePassesTheWriteContext(): void {
		$declared = [['name' => 'einddatum-na-begindatum', 'when' => 'endsAfterStart']];
		$conditions = ['endsAfterStart' => ['>' => [['var' => 'end'], ['var' => 'start']]]];
		$schema = $this->schema(configuration: [
			AdministeredValidations::ANNOTATION => $declared,
			NamedConditionLibrary::ANNOTATION   => $conditions,
		]);
		$object = new ObjectEntity();
		$object->setOrganisation('org-1');
		$document = ['start' => '2026-01-01', 'end' => '2025-01-01'];
		$failures = [['name' => 'einddatum-na-begindatum', 'message' => 'De einddatum ligt voor de begindatum']];

		$this->conditions->expects($this->once())
			->method('libraryFrom')
			->with($conditions)
			->willReturn(['endsAfterStart' => 'compiled']);
		$this->validations->expects($this->once())
			->method('evaluate')
			->with(
				$declared,
				$this->callback(static function (ValidationInput $input) use ($document): bool {
					return $input->document === $document
						&& $input->library === ['endsAfterStart' => 'compiled']
						&& $input->language === 'nl'
						&& $input->organisation === 'org-1';
				})
			)
			->willReturn($failures);

		$this->assertSame($failures, $this->evaluation->evaluate(write: new ValidatedWrite(object: $object, schema: $schema), document: $document));
	}//end testEvaluatePassesTheWriteContext()

	/**
	 * A schema without named conditions hands null to the library.
	 *
	 * @return void
	 */
	public function testEvaluateWithoutConditions(): void {
		$this->conditions->expects($this->once())->method('libraryFrom')->with(null)->willReturn([]);
		$this->validations->expects($this->once())->method('evaluate')->with(null, $this->isInstanceOf(ValidationInput::class))->willReturn([]);

		$this->assertSame([], $this->evaluation->evaluate(write: new ValidatedWrite(object: new ObjectEntity(), schema: $this->schema(configuration: [])), document: []));
	}//end testEvaluateWithoutConditions()
}//end class
