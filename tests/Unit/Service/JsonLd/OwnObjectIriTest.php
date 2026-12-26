<?php

/**
 * Unit tests for OwnObjectIri.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

use OCA\OpenRegister\Service\JsonLd\OwnObjectIri;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
 */
class OwnObjectIriTest extends TestCase {
	private const DOC = 'https://nc.example.org/index.php/apps/openregister/api/objects/personen/persoon/550e8400';

	private OwnObjectIri $iris;

	protected function setUp(): void {
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $params): string => 'https://nc.example.org/index.php/apps/openregister/api/objects/'
				. $params['register'] . '/' . $params['schema'] . '/' . $params['id']
		);
		$this->iris = new OwnObjectIri($urlGenerator);
	}

	public function testDocumentAndThingIriReduceToTheSameUuid(): void {
		$this->assertSame('550e8400', $this->iris->uuidOf(self::DOC));
		$this->assertSame('550e8400', $this->iris->uuidOf(self::DOC . '#this'));
	}

	public function testForeignAndMalformedIrisGiveNull(): void {
		$this->assertNull($this->iris->uuidOf('https://elsewhere.example/apps/openregister/api/objects/personen/persoon/550e8400'));
		$this->assertNull($this->iris->uuidOf(self::DOC . '#other'));
		$this->assertNull($this->iris->uuidOf(self::DOC . '#this/adres'));
		$this->assertNull($this->iris->uuidOf(self::DOC . '?_version=2'));
		$this->assertNull($this->iris->uuidOf('https://nc.example.org/index.php/apps/openregister/api/objects/personen/550e8400'));
		$this->assertNull($this->iris->uuidOf(self::DOC . '/extra'));
		$this->assertNull($this->iris->uuidOf('550e8400'));
	}
}
