<?php

/**
 * Direct tests for lib/Db branches no unit test executed (statement-level pcov over
 * tests/Unit, 7 Dec 2026): Schema's calendar-provider guards and the JSON-text
 * configuration its top-level folds read, the relative-time save check's walk into
 * nested conditions, and the stored-moment reader's fallbacks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and Entity __call use positional args.

use DateTime;
use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\RelativeTimeCalendarCheck;
use OCA\OpenRegister\Db\StoredMomentTrait;
use OCA\OpenRegister\Service\Rules\RelativeTimeEvaluation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use OCA\OpenRegister\Db\Schema\VocabularyEntries;

#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\RelativeTimeCalendarCheck::class)]
#[CoversTrait(\OCA\OpenRegister\Db\StoredMomentTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\NamedConditionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionLibrary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\VocabularyEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\DeclaredRuleDescriptors::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class DbStatementBranchesDirectTest extends TestCase {

	/**
	 * A schema without a configuration has no calendar provider.
	 *
	 * @return void
	 */
	public function testNoConfigurationMeansNoCalendarProvider(): void {
		$schema = new Schema();

		$this->assertNull($schema->getConfiguration());
		$this->assertNull($schema->getCalendarProviderConfig());
	}//end testNoConfigurationMeansNoCalendarProvider()

	/**
	 * A calendar provider that is not a block (a bare flag) is no provider, even when truthy: the save drops it.
	 *
	 * @return void
	 */
	public function testACalendarProviderThatIsNotABlockIsNone(): void {
		$schema = new Schema();
		$schema->hydrate(['configuration' => ['calendarProvider' => true]]);

		$this->assertNull($schema->getCalendarProviderConfig());
	}//end testACalendarProviderThatIsNotABlockIsNone()

	/**
	 * A top-level `exportable` folds into a configuration given as JSON text, keeping its keys.
	 *
	 * @return void
	 */
	public function testExportableFoldsIntoAConfigurationGivenAsText(): void {
		$schema = new Schema();
		$schema->hydrate(['exportable' => true, 'configuration' => '{"linkedTypes":["mail"]}']);

		$configuration = $schema->getConfiguration();
		$this->assertTrue($configuration['exportable']);
		$this->assertSame(['mail'], $configuration['linkedTypes']);
	}//end testExportableFoldsIntoAConfigurationGivenAsText()

	/**
	 * A top-level `linkRoles` folds into a configuration given as JSON text; an entry the text already has wins.
	 *
	 * @return void
	 */
	public function testVocabulariesFoldIntoAConfigurationGivenAsText(): void {
		$schema = new Schema();
		$schema->hydrate([
			'linkRoles' => ['owner'],
			'partyKinds' => [['key' => 'org', 'roles' => ['lead']]],
			'configuration' => '{"partyKinds":[{"key":"person","roles":["owner"]}]}',
		]);

		$this->assertSame(['owner'], array_column((new VocabularyEntries())->configuredVocabulary(configuration: $schema->getConfiguration(), config: 'linkRoles'), 'key'));
		$this->assertSame(['person'], array_column((new VocabularyEntries())->configuredVocabulary(configuration: $schema->getConfiguration(), config: 'partyKinds'), 'key'));
	}//end testVocabulariesFoldIntoAConfigurationGivenAsText()

	/**
	 * A configuration text that is not JSON and carries only a fold stays without a configuration.
	 *
	 * @return void
	 */
	public function testAVocabularyBesideUnreadableTextIsNotFolded(): void {
		$schema = new Schema();
		$schema->hydrate(['linkRoles' => ['owner'], 'configuration' => '{not json']);

		$this->assertNull($schema->getConfiguration());
		$this->assertSame([], (new VocabularyEntries())->configuredVocabulary(configuration: $schema->getConfiguration(), config: 'linkRoles'));
	}//end testAVocabularyBesideUnreadableTextIsNotFolded()

	/**
	 * A `$age` nested inside a composite condition is found and refuses the save, naming where it sits.
	 *
	 * @return void
	 */
	public function testANestedRelativeTimeConditionRefusesTheSave(): void {
		$age        = ['$age' => ['field' => 'opened', 'unit' => 'fortnights', 'gt' => 2]];
		$evaluation = $this->createMock(RelativeTimeEvaluation::class);
		$evaluation->expects($this->once())
			->method('refusalAtSave')
			->with($age)
			->willReturn('unknown unit "fortnights"');

		$schema = $this->schemaWithCondition(expression: ['and' => ['plain text', 42, ['or' => [$age]]]]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('$age: "$condition:stale": unknown unit "fortnights"');
		(new RelativeTimeCalendarCheck(time: $evaluation))->check(schema: $schema);
	}//end testANestedRelativeTimeConditionRefusesTheSave()

	/**
	 * Nested conditions with nothing to refuse let the save through; the evaluation behind a Closure is asked once per `$age`.
	 *
	 * @return void
	 */
	public function testNestedConditionsWithoutARefusalPass(): void {
		$evaluation = $this->createMock(RelativeTimeEvaluation::class);
		$evaluation->expects($this->exactly(2))->method('refusalAtSave')->willReturn(null);

		$schema = $this->schemaWithCondition(expression: [
			'and' => [
				['$age' => ['field' => 'opened', 'unit' => 'days', 'gt' => 2]],
				['not' => ['$age' => ['field' => 'closed', 'unit' => 'days', 'lt' => 1]]],
				'scalar',
			],
		]);

		(new RelativeTimeCalendarCheck(time: static fn (): RelativeTimeEvaluation => $evaluation))->check(schema: $schema);
		$this->addToAssertionCount(1);
	}//end testNestedConditionsWithoutARefusalPass()

	/**
	 * A stored moment that already is a DateTime is returned as it is.
	 *
	 * @return void
	 */
	public function testAStoredDateTimeIsReturnedAsItIs(): void {
		$moment = new DateTime('2026-12-07 10:00:00');

		$this->assertSame($moment, $this->storedMoment(value: $moment));
	}//end testAStoredDateTimeIsReturnedAsItIs()

	/**
	 * A stored text that does not parse as a moment reads as none; blank and non-text read as none.
	 *
	 * @return void
	 */
	public function testAnUnparsableStoredMomentReadsAsNone(): void {
		$this->assertNull($this->storedMoment(value: 'not a moment at all'));
		$this->assertNull($this->storedMoment(value: '   '));
		$this->assertNull($this->storedMoment(value: 1733565600));
		$this->assertEquals(new DateTime('2026-12-07 10:00:00'), $this->storedMoment(value: '2026-12-07 10:00:00'));
	}//end testAnUnparsableStoredMomentReadsAsNone()

	/**
	 * A schema whose named-condition library holds one expression, `stale`.
	 *
	 * @param array $expression The condition expression.
	 *
	 * @return Schema
	 */
	private function schemaWithCondition(array $expression): Schema {
		$schema = new Schema();
		$schema->hydrate([
			'slug' => 'case',
			'configuration' => ['x-openregister-conditions' => ['stale' => ['expression' => $expression]]],
		]);

		return $schema;
	}//end schemaWithCondition()

	/**
	 * The trait's private reader, through a class that uses it.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return DateTime|null
	 */
	private function storedMoment(mixed $value): ?DateTime {
		$reader = new class {
			use StoredMomentTrait;
		};

		return (new ReflectionMethod($reader, 'storedMoment'))->invoke($reader, $value);
	}//end storedMoment()
}//end class
