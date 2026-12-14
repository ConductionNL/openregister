<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\AllErrorsAllOfKeyword;
use OCA\OpenRegister\Service\Form\AllErrorsAllOfKeywordParser;
use OCA\OpenRegister\Service\Form\AllErrorsObjectSchema;
use OCA\OpenRegister\Service\Form\AllErrorsSchemaParser;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Info\SchemaInfo;
use Opis\JsonSchema\Keywords\AllOfKeyword;
use Opis\JsonSchema\SchemaLoader;
use Opis\JsonSchema\ValidationContext;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

/**
 * The all-errors overrides the form validator uses, called directly: the allOf keyword
 * and the object schema report every failing branch and keyword group, unless the
 * validator stops at the first error, when they answer as opis does.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class AllErrorsKeywordsDirectTest extends TestCase {

	private static function validate(array $schema, mixed $data, bool $stopAtFirst): ?ValidationError {
		$schema = json_decode((string)json_encode(['$schema' => 'https://json-schema.org/draft/2020-12/schema', '$id' => 'urn:test:form'] + $schema));
		$validator = new Validator(null, 10, $stopAtFirst);
		$validator->setParser(new AllErrorsSchemaParser());
		$validator->resolver()->registerRaw($schema, 'urn:test:form');
		return $validator->validate(json_decode((string)json_encode($data)), 'urn:test:form')->error();
	}//end validate()

	/**
	 * @return list<string>
	 */
	private static function leaves(?ValidationError $error): array {
		if ($error === null) {
			return [];
		}
		if ($error->subErrors() === []) {
			return [$error->keyword()];
		}
		$out = [];
		foreach ($error->subErrors() as $sub) {
			$out = array_merge($out, self::leaves($sub));
		}
		return $out;
	}//end leaves()

	public function testAllOfReportsEveryFailingBranch(): void {
		$schema = ['allOf' => [['required' => ['a']], true, ['required' => ['b']]]];

		$error = self::validate($schema, ['x' => 1], false);
		$this->assertSame('allOf', $error?->keyword());
		$this->assertSame(['required', 'required'], self::leaves($error));
		$this->assertNull(self::validate($schema, ['a' => 1, 'b' => 2], false));
	}//end testAllOfReportsEveryFailingBranch()

	/**
	 * A false branch is its own error beside the other failing branches. Opis's parser refuses
	 * `false` inside allOf, so only a keyword built directly (AllErrorsAllOfKeyword::of) carries one.
	 *
	 * @return void
	 */
	public function testAFalseBranchIsItsOwnErrorBesideTheOtherFailingBranches(): void {
		$loader = new SchemaLoader(new AllErrorsSchemaParser());
		$schema = $loader->loadObjectSchema(json_decode('{"$schema":"https://json-schema.org/draft/2020-12/schema","type":"object"}'));
		$keyword = AllErrorsAllOfKeyword::of(new AllOfKeyword([false, json_decode('{"required":["a"]}')]));

		$error = $keyword->validate(new ValidationContext(json_decode('{"x":1}'), $loader, null, null, [], null, 10, false), $schema);
		$this->assertSame('allOf', $error?->keyword());
		$this->assertSame(['allOf', 'required'], self::leaves($error));
		$this->assertSame(['index' => 0], $error->subErrors()[0]->args());
		$this->assertSame('The data should match all schemas', $error->subErrors()[0]->message());

		$only = $keyword->validate(new ValidationContext(json_decode('{"a":1}'), $loader, null, null, [], null, 10, false), $schema);
		$this->assertSame(['allOf'], self::leaves($only), 'false fails even data every other branch accepts');
	}//end testAFalseBranchIsItsOwnErrorBesideTheOtherFailingBranches()

	/**
	 * The branch errors keep the branches' order, whether a branch is `false` or a schema.
	 *
	 * @return void
	 */
	public function testBranchErrorsKeepTheBranchOrder(): void {
		$loader = new SchemaLoader(new AllErrorsSchemaParser());
		$schema = $loader->loadObjectSchema(json_decode('{"$schema":"https://json-schema.org/draft/2020-12/schema","type":"object"}'));
		$keyword = AllErrorsAllOfKeyword::of(new AllOfKeyword([json_decode('{"required":["a"]}'), false, true, json_decode('{"required":["b"]}')]));

		$error = $keyword->validate(new ValidationContext(json_decode('{"x":1}'), $loader, null, null, [], null, 10, false), $schema);
		$this->assertSame(['required', 'allOf', 'required'], self::leaves($error));
		$this->assertSame(['index' => 1], $error->subErrors()[1]->args());
		$only = $keyword->validate(new ValidationContext(json_decode('{"a":1,"b":2}'), $loader, null, null, [], null, 10, false), $schema);
		$this->assertSame(['allOf'], self::leaves($only), 'only the false branch fails once a and b are present');
	}//end testBranchErrorsKeepTheBranchOrder()

	public function testStoppingAtTheFirstErrorReportsOneBranch(): void {
		$error = self::validate(['allOf' => [['required' => ['a']], ['required' => ['b']]]], ['x' => 1], true);
		$this->assertCount(1, self::leaves($error));
	}//end testStoppingAtTheFirstErrorReportsOneBranch()

	public function testAnObjectSchemaReportsEveryFailingKeywordGroup(): void {
		$schema = ['type' => 'object', 'required' => ['name'], 'properties' => ['age' => ['type' => 'integer']]];

		$all = self::validate($schema, ['age' => 'old'], false);
		$this->assertEqualsCanonicalizing(['required', 'type'], self::leaves($all));
		$this->assertSame(['type'], self::leaves(self::validate($schema, ['name' => 'Sanne', 'age' => 'old'], false)));
		$this->assertNull(self::validate($schema, ['name' => 'Sanne', 'age' => 41], false));
		$this->assertCount(1, self::leaves(self::validate($schema, ['age' => 'old'], true)));

		// Groups: the type's keywords, then allOf after them; stopping at the first error reads one group.
		$grouped = ['type' => 'object', 'required' => ['name'], 'allOf' => [['required' => ['age']]]];
		$this->assertSame(['required', 'required'], self::leaves(self::validate($grouped, ['x' => 1], false)));
		$this->assertCount(1, self::leaves(self::validate($grouped, ['x' => 1], true)));
	}//end testAnObjectSchemaReportsEveryFailingKeywordGroup()

	/**
	 * An integer is checked against the number keywords too: its JSON super type's group runs beside its own.
	 *
	 * @return void
	 */
	public function testAnIntegerIsCheckedAgainstTheNumberKeywords(): void {
		$schema = ['minimum' => 5];

		$this->assertSame(['minimum'], self::leaves(self::validate($schema, 3, false)));
		$this->assertSame(['minimum'], self::leaves(self::validate($schema, 3.5, false)));
		$this->assertNull(self::validate($schema, 6, false));
		$this->assertNull(self::validate($schema, 'drie', false), 'a string is not held to the number keywords');
	}//end testAnIntegerIsCheckedAgainstTheNumberKeywords()

	public function testOfKeepsTheBranchesAndTheParserSwapsTheKeyword(): void {
		$this->assertInstanceOf(AllErrorsAllOfKeyword::class, AllErrorsAllOfKeyword::of(new AllOfKeyword([true])));

		$parser = new AllErrorsSchemaParser();
		$info = new SchemaInfo(json_decode('{"allOf":[{"type":"string"}]}'), null);
		$this->assertInstanceOf(AllErrorsAllOfKeyword::class, (new AllErrorsAllOfKeywordParser('allOf'))->parse($info, $parser, new \stdClass()));
		$this->assertNull((new AllErrorsAllOfKeywordParser('allOf'))->parse(new SchemaInfo(json_decode('{"type":"string"}'), null), $parser, new \stdClass()));
	}//end testOfKeepsTheBranchesAndTheParserSwapsTheKeyword()

	public function testTheParserGivesAnObjectSchemaTheAllErrorsClass(): void {
		$schema = (new SchemaLoader(new AllErrorsSchemaParser()))->loadObjectSchema(json_decode('{"$schema":"https://json-schema.org/draft/2020-12/schema","type":"object","required":["a"]}'));
		$this->assertInstanceOf(AllErrorsObjectSchema::class, $schema);
	}//end testTheParserGivesAnObjectSchemaTheAllErrorsClass()

	/**
	 * doValidate called directly: one failing group answers its own error, two answer a wrapper, none answers null.
	 *
	 * @return void
	 */
	public function testDoValidateWrapsOnlyWhenMoreThanOneGroupFails(): void {
		$loader = new SchemaLoader(new AllErrorsSchemaParser());
		$schema = $loader->loadObjectSchema(json_decode('{"$schema":"https://json-schema.org/draft/2020-12/schema","type":"object","required":["name"],"allOf":[{"required":["age"]}]}'));
		$this->assertInstanceOf(AllErrorsObjectSchema::class, $schema);

		$both = $schema->doValidate(new ValidationContext(json_decode('{"x":1}'), $loader, null, null, [], null, 10, false));
		$this->assertSame('', $both?->keyword());
		$this->assertSame('Data must match schema', $both?->message());
		$this->assertCount(2, $both->subErrors());

		$one = $schema->doValidate(new ValidationContext(json_decode('{"name":"Sanne"}'), $loader, null, null, [], null, 10, false));
		$this->assertSame('allOf', $one?->keyword());

		$this->assertNull($schema->doValidate(new ValidationContext(json_decode('{"name":"Sanne","age":41}'), $loader, null, null, [], null, 10, false)));

		$first = $schema->doValidate(new ValidationContext(json_decode('{"x":1}'), $loader, null, null, [], null, 10, true));
		$this->assertSame('required', $first?->keyword(), 'stopping at the first error leaves the parent\'s order');
	}//end testDoValidateWrapsOnlyWhenMoreThanOneGroupFails()
}//end class
