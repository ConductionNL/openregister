<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use GraphQL\Language\Parser;
use GraphQL\Language\AST\FieldNode;
use OCA\OpenRegister\Search\Service\GraphQL\ListMultiplierReader;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/graphql-api/spec.md#requirement-query-complexity-analysis-must-prevent-resource-abuse
 */
class ListMultiplierReaderTest extends TestCase {

	private function field(string $args): FieldNode {
		$doc = Parser::parse('{ items' . $args . ' { id } }');
		return $doc->definitions[0]->selectionSet->selections[0];
	}

	public function testNoFirstArgumentGivesOne(): void {
		$this->assertSame(1, (new ListMultiplierReader())->forField(field: $this->field(''), variables: null));
	}

	public function testIntLiteralIsTheMultiplierAtLeastOne(): void {
		$reader = new ListMultiplierReader();
		$this->assertSame(25, $reader->forField(field: $this->field('(first: 25)'), variables: null));
		$this->assertSame(1, $reader->forField(field: $this->field('(first: 0)'), variables: null));
	}

	public function testVariableIsResolvedAgainstQueryVariables(): void {
		$reader = new ListMultiplierReader();
		$field = $this->field('(first: $n)');
		$this->assertSame(7, $reader->forField(field: $field, variables: ['n' => '7']));
		$this->assertSame(1, $reader->forField(field: $field, variables: ['n' => 'x']));
		$this->assertSame(1, $reader->forField(field: $field, variables: null));
	}
}
