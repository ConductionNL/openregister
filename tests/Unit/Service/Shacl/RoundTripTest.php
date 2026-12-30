<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use EasyRdf\Graph;
use PHPUnit\Framework\TestCase;

/**
 * A generated shape round-trips through the RDF importer (REQ-SHX-004).
 *
 * The generator half is in place: the served shape of the `persoon` schema is
 * the golden fixture ShapeGeneratorTest::testPersonSchemaBecomesAShape pins.
 * The importer half, mapping every expressible SHACL Core constraint back to
 * JSON Schema and keeping the rest as an attached slice, is lane L8 of the
 * shacl-validation change (ConductionNL/openregister#17109). Until it lands
 * this test checks the fixture it will import and is marked incomplete.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class RoundTripTest extends TestCase {
	private const SH = 'http://www.w3.org/ns/shacl#';

	public function testPersonSchemaRoundTrips(): void {
		$graph = new Graph();
		$graph->parse(data: (string) file_get_contents(__DIR__.'/fixtures/persoon-shape.ttl'), format: 'turtle');

		$shapes = $graph->allOfType(self::SH.'NodeShape');
		$this->assertNotSame(expected: [], actual: $shapes, message: 'the served persoon shape has a node shape to import');
		$paths = [];
		foreach ($shapes[0]->allResources('<'.self::SH.'property>') as $property) {
			$paths[] = $property->getResource('<'.self::SH.'path>')?->getUri();
		}

		$this->assertCount(expectedCount: 5, haystack: array_filter($paths), message: 'every property of the persoon schema has a property shape with a path');

		$this->markTestIncomplete(
			message: 'The importer half of the round trip waits on lane L8 of shacl-validation '
			.'(ConductionNL/openregister#17109): RdfShapeProperty and RdfShapeMapper are not on main yet.'
		);
	}//end testPersonSchemaRoundTrips()
}//end class
