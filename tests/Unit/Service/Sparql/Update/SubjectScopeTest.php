<?php

/**
 * Unit tests for SubjectScope and GraphScope.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\IriTarget;
use OCA\OpenRegister\Service\Sparql\ObjectRef;
use OCA\OpenRegister\Service\Sparql\SchemaRef;
use OCA\OpenRegister\Service\Sparql\Update\GraphScope;
use OCA\OpenRegister\Service\Sparql\Update\NodeShape;
use OCA\OpenRegister\Service\Sparql\Update\ObjectPatch;
use OCA\OpenRegister\Service\Sparql\Update\SchemaTarget;
use OCA\OpenRegister\Service\Sparql\Update\SubjectScope;
use OCA\OpenRegister\Service\Sparql\Update\UpdateRefusal;
use PHPUnit\Framework\TestCase;

/**
 * SubjectScope reads its subject from its first triple; GraphScope keeps the graph's inputs.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
class SubjectScopeTest extends TestCase {

	/**
	 * An IRI subject is named by its IRI and is not blank.
	 *
	 * @return void
	 */
	public function testIriSubject(): void {
		$graph   = new GraphScope(insert: true, register: 'bag', schemas: []);
		$subject = ['type' => 'iri', 'value' => 'https://s.example/1'];
		$scope   = new SubjectScope(graph: $graph, triples: [[$subject, ['type' => 'iri', 'value' => 'p'], ['type' => 'literal', 'value' => 'x']]]);
		$this->assertSame(expected: $subject, actual: $scope->subject());
		$this->assertSame(expected: 'https://s.example/1', actual: $scope->iri());
		$this->assertFalse(condition: $scope->isBlank());
		$this->assertTrue(condition: $scope->graph->insert);
		$this->assertSame(expected: 'bag', actual: $scope->graph->register);
		$this->assertSame(expected: [], actual: $scope->graph->schemas);
	}//end testIriSubject()

	/**
	 * A blank-node subject is blank and is named by its label.
	 *
	 * @return void
	 */
	public function testBlankSubject(): void {
		$scope = new SubjectScope(graph: new GraphScope(insert: false, register: 'bag', schemas: []), triples: [[['type' => 'bnode', 'value' => 'b0'], [], []]]);
		$this->assertTrue(condition: $scope->isBlank());
		$this->assertStringContainsString(needle: 'b0', haystack: $scope->iri());
		$this->assertFalse(condition: $scope->graph->insert);
	}//end testBlankSubject()

	private const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';

	/**
	 * A scope in register bag with one schema, pand, for the given triples.
	 *
	 * @param list<array<int,array<string,mixed>>> $triples The subject's triples.
	 *
	 * @return SubjectScope
	 */
	private static function scope(array $triples): SubjectScope {
		$pand = new SchemaTarget(table: new SchemaRef(register: 'bag', schema: 'pand'), typeIri: 'https://t.example/Pand', shape: new NodeShape(predicates: [], properties: []));
		return new SubjectScope(graph: new GraphScope(insert: true, register: 'bag', schemas: ['pand' => $pand]), triples: $triples);
	}//end scope()

	/**
	 * A blank node's rdf:type picks the schema; an unknown or missing type is refused.
	 *
	 * @return void
	 */
	public function testTypedSchema(): void {
		$blank = ['type' => 'bnode', 'value' => 'b0'];
		$type  = ['type' => 'iri', 'value' => self::RDF_TYPE];
		$this->assertSame(expected: 'pand', actual: self::scope(triples: [[$blank, $type, ['type' => 'iri', 'value' => 'https://t.example/Pand']]])->typedSchema()->table->schema);
		foreach (['schema_not_in_register' => [[$blank, $type, ['type' => 'iri', 'value' => 'https://t.example/Weg']]], 'type_required' => [[$blank, ['type' => 'iri', 'value' => 'p'], $blank]]] as $refusal => $triples) {
			try {
				self::scope(triples: $triples)->typedSchema();
				$this->fail(message: 'expected ' . $refusal);
			} catch (UpdateRefusal $e) {
				$this->assertSame(expected: $refusal, actual: $e->refusal);
			}
		}
	}//end testTypedSchema()

	/**
	 * The schema of a named object comes from the register; another schema is refused.
	 *
	 * @return void
	 */
	public function testSchemaOfComesFromTheRegister(): void {
		$scope = self::scope(triples: [[['type' => 'iri', 'value' => 's'], [], []]]);
		$this->assertSame(expected: 'https://t.example/Pand', actual: $scope->schemaOf(target: new IriTarget(object: new ObjectRef(table: new SchemaRef(register: 'bag', schema: 'pand'), uuid: '1')))->typeIri);
		$this->expectException(exception: UpdateRefusal::class);
		$this->expectExceptionMessage(message: 'schema_not_in_register');
		$scope->schemaOf(target: new IriTarget(object: new ObjectRef(table: new SchemaRef(register: 'bag', schema: 'weg'), uuid: '1')));
	}//end testSchemaOfComesFromTheRegister()

	/**
	 * The visit carries the classified patch, shape and pointer with the subject's triples;
	 * the graph's walk carries insert or delete.
	 *
	 * @return void
	 */
	public function testVisitAndWalk(): void {
		$triples = [[['type' => 'iri', 'value' => 's'], [], []]];
		$scope   = self::scope(triples: $triples);
		$patch   = new ObjectPatch(target: new ObjectRef(table: new SchemaRef(register: 'bag', schema: 'pand'), uuid: '1'), create: false);
		$node    = new NodeShape(predicates: [], properties: []);
		$visit   = $scope->visit(classified: [$patch, $node, '/adres']);
		$this->assertSame(expected: $patch, actual: $visit->patch);
		$this->assertSame(expected: $node, actual: $visit->node);
		$this->assertSame(expected: '/adres', actual: $visit->pointer);
		$this->assertSame(expected: $triples, actual: $visit->triples);
		$walk = $scope->graph->walk(subjects: ['k' => $triples]);
		$this->assertTrue(condition: $walk->insert);
		$this->assertSame(expected: $triples, actual: $walk->triplesOf(key: 'k'));
	}//end testVisitAndWalk()
}//end class
