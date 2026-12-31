<?php

/**
 * SchemaMapper: a dropped configuration key is named in the save's warnings, so an import reports it (#3985).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaSaveCheckState;
use OCA\OpenRegister\Tests\Support\CheckedSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @spec openspec/specs/annotation-validation-surfacing/spec.md#requirement-a-dropped-configuration-key-is-named-in-the-warnings-of-a-save-and-an-import
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\LinkedTypesRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaSaveCheckState::class)]
class SchemaMapperDroppedConfigurationWarningsTest extends TestCase {

	/**
	 * The warnings a save of $configuration leaves in the mapper's discarded list.
	 *
	 * @param array<string, mixed> $configuration The schema configuration.
	 *
	 * @return array<int, array{family: string, schema: string, messages: list<string>}>
	 */
	private function warningsFor(array $configuration): array {
		$schema = new Schema();
		$schema->setSlug('caseish');
		$schema->setConfiguration($configuration);
		CheckedSchema::settled($schema);

		$mapper = (new ReflectionClass(SchemaMapper::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(SchemaMapper::class, 'logger'))->setValue($mapper, new NullLogger());
		$state  = new SchemaSaveCheckState();
		$state->startSave();
		(new ReflectionProperty(SchemaMapper::class, 'saveChecks'))->setValue($mapper, $state);
		(new ReflectionMethod(SchemaMapper::class, 'logDroppedAnnotationKeys'))->invoke($mapper, $schema);

		return $mapper->discardedAnnotations();
	}//end warningsFor()

	public function testAPartlyUnknownLinkedTypesListIsAWarning(): void {
		$warnings = $this->warningsFor(['linkedTypes' => ['mail', 'nosuchintegration'], 'objectNameField' => 'title']);

		$this->assertCount(1, $warnings);
		$this->assertSame('configuration', $warnings[0]['family']);
		$this->assertSame('caseish', $warnings[0]['schema']);
		$this->assertStringContainsString('"linkedTypes"', $warnings[0]['messages'][0]);
	}//end testAPartlyUnknownLinkedTypesListIsAWarning()

	public function testAnUnknownAnnotationKeyIsAWarning(): void {
		$warnings = $this->warningsFor(['x-openregister-no-such-thing' => true]);

		$this->assertCount(1, $warnings);
		$this->assertStringContainsString('"x-openregister-no-such-thing"', $warnings[0]['messages'][0]);
	}//end testAnUnknownAnnotationKeyIsAWarning()

	public function testAKeptConfigurationHasNoWarning(): void {
		$this->assertSame([], $this->warningsFor(['linkedTypes' => ['mail', 'deck'], 'tmloDefaults' => ['bewaartermijn' => 'P10Y']]));
	}//end testAKeptConfigurationHasNoWarning()
}//end class
