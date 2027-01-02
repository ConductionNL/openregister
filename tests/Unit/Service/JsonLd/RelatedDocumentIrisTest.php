<?php

/**
 * Unit tests for RelatedDocumentIris.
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

use Exception;
use OCA\OpenRegister\Db\ObjectIndexLocator;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\JsonLd\RelatedDocumentIris;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
 */
class RelatedDocumentIrisTest extends TestCase {
	private ObjectIndexLocator&MockObject $index;
	private RelatedDocumentIris $iris;

	protected function setUp(): void {
		$this->index = $this->createMock(ObjectIndexLocator::class);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(
			static function (string|int $id): Register {
				$register = new Register();
				$register->setSlug('personen');
				return $register;
			}
		);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id): Schema {
				if ($id === 9) {
					throw new Exception('not readable');
				}

				$schema = new Schema();
				$schema->setSlug('persoon');
				return $schema;
			}
		);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $p): string => 'https://nc.test/api/objects/' . $p['register'] . '/' . $p['schema'] . '/' . $p['id']
		);

		$this->iris = new RelatedDocumentIris($this->index, $registers, $schemas, $urls);
	}

	public function testUuidsResolveToTheirShowRouteInOneBatch(): void {
		$this->index->method('isReadable')->willReturn(true);
		$this->index->expects($this->once())->method('locateUuids')
			->with(['a', 'b', 'c'], false, null)
			->willReturn(['openregister_table_1_2' => ['a', 'b'], 'openregister_table_1_9' => ['c']]);

		$this->assertSame(
			[
				'a' => 'https://nc.test/api/objects/personen/persoon/a',
				'b' => 'https://nc.test/api/objects/personen/persoon/b',
			],
			$this->iris->of(['a', 'b', 'c'])
		);
	}

	public function testAnIncompleteIndexResolvesNothing(): void {
		$this->index->method('isReadable')->willReturn(false);
		$this->index->expects($this->never())->method('locateUuids');

		$this->assertSame([], $this->iris->of(['a']));
	}
}
