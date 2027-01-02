<?php

/**
 * Unit tests for ObjectUrlShapes.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Reference;

use OCA\OpenRegister\Service\Reference\ObjectUrlShapes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins that every URL the shapes build is one they recognise, and what they refuse.
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */
#[CoversClass(ObjectUrlShapes::class)]
final class ObjectUrlShapesTest extends TestCase {

	private const BASE = 'https://cloud.example.com';

	private const UUID = '550e8400-e29b-41d4-a716-446655440000';

	/**
	 * One URL per shape, in the order of object-url-shapes.json.
	 *
	 * @return void
	 */
	public function testItBuildsOneUrlPerShape(): void {
		$urls = (new ObjectUrlShapes())->urls(
			baseUrl: self::BASE,
			placeholders: ['{registerId}' => '5', '{schemaId}' => '12', '{uuid}' => self::UUID]
		);

		$this->assertSame(
			[
				self::BASE . '/apps/openregister/#/registers/5/schemas/12/objects/' . self::UUID,
				self::BASE . '/apps/openregister/api/objects/5/12/' . self::UUID,
				self::BASE . '/apps/openregister/api/v1/objects/5/12/' . self::UUID,
				self::BASE . '/apps/openregister/objects/5/12/' . self::UUID,
			],
			$urls
		);
	}//end testItBuildsOneUrlPerShape()

	/**
	 * Every built URL parses back to the same register, schema and uuid.
	 *
	 * @return void
	 */
	public function testEveryBuiltUrlParsesBack(): void {
		$shapes = new ObjectUrlShapes();
		$urls   = $shapes->urls(
			baseUrl: self::BASE,
			placeholders: ['{registerId}' => '7', '{schemaId}' => '9', '{uuid}' => self::UUID]
		);

		foreach ($urls as $url) {
			$this->assertSame(
				['registerId' => 7, 'schemaId' => 9, 'uuid' => self::UUID],
				$shapes->parse(baseUrl: self::BASE, referenceText: $url),
				$url
			);
		}
	}//end testEveryBuiltUrlParsesBack()

	/**
	 * The index.php front controller is accepted between the base and the path.
	 *
	 * @return void
	 */
	public function testItAcceptsTheIndexPhpPrefix(): void {
		$parsed = (new ObjectUrlShapes())->parse(
			baseUrl: self::BASE,
			referenceText: self::BASE . '/index.php/apps/openregister/objects/3/4/' . self::UUID
		);

		$this->assertSame(['registerId' => 3, 'schemaId' => 4, 'uuid' => self::UUID], $parsed);
	}//end testItAcceptsTheIndexPhpPrefix()

	/**
	 * Another host, a malformed uuid or an unknown path is not a reference.
	 *
	 * @return void
	 */
	public function testItRefusesWhatIsNotAReference(): void {
		$shapes = new ObjectUrlShapes();

		$this->assertNull($shapes->parse(baseUrl: self::BASE, referenceText: 'https://other.example.com/apps/openregister/objects/3/4/' . self::UUID));
		$this->assertNull($shapes->parse(baseUrl: self::BASE, referenceText: self::BASE . '/apps/openregister/objects/3/4/not-a-uuid'));
		$this->assertNull($shapes->parse(baseUrl: self::BASE, referenceText: self::BASE . '/apps/files/objects/3/4/' . self::UUID));
	}//end testItRefusesWhatIsNotAReference()
}//end class
