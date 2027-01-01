<?php

/**
 * A JSON-LD page: its target and the related document IRIs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

use Error;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdPage;
use OCA\OpenRegister\Service\JsonLd\JsonLdTarget;
use PHPUnit\Framework\TestCase;

/**
 * A page keeps the target it renders and the document IRI of each related object.
 */
final class JsonLdPageTest extends TestCase {

	/**
	 * A target over a register and schema with the given ids.
	 *
	 * @param int $registerId The register's id.
	 * @param int $schemaId   The schema's id.
	 *
	 * @return JsonLdTarget The target.
	 */
	private function target(int $registerId, int $schemaId): JsonLdTarget {
		$register = new Register();
		$register->setId($registerId);
		$schema = new Schema();
		$schema->setId($schemaId);

		return new JsonLdTarget(register: $register, schema: $schema);
	}//end target()

	/**
	 * The page carries the same target, and the IRIs keyed by uuid in their order.
	 *
	 * @return void
	 */
	public function testKeepsItsTargetAndTheRelatedIrisByUuid(): void {
		$target = $this->target(registerId: 3, schemaId: 7);
		$iris   = [
			'uuid-b' => 'https://example.org/register/b',
			'uuid-a' => 'https://example.org/register/a',
		];

		$page = new JsonLdPage(target: $target, relatedIris: $iris);

		$this->assertSame(expected: $target, actual: $page->target);
		$this->assertSame(expected: 3, actual: $page->target->register->getId());
		$this->assertSame(expected: 7, actual: $page->target->schema->getId());
		$this->assertSame(expected: $iris, actual: $page->relatedIris);
		$this->assertSame(expected: ['uuid-b', 'uuid-a'], actual: array_keys($page->relatedIris));
	}//end testKeepsItsTargetAndTheRelatedIrisByUuid()

	/**
	 * A page whose objects name no relations has no related IRIs.
	 *
	 * @return void
	 */
	public function testAPageWithoutRelationsHasNoRelatedIris(): void {
		$page = new JsonLdPage(target: $this->target(registerId: 1, schemaId: 2), relatedIris: []);

		$this->assertSame(expected: [], actual: $page->relatedIris);
	}//end testAPageWithoutRelationsHasNoRelatedIris()

	/**
	 * The related IRIs cannot be swapped once the page is built, so every node of a page renders the same relations.
	 *
	 * @return void
	 */
	public function testTheRelatedIrisCannotChangeAfterwards(): void {
		$page = new JsonLdPage(target: $this->target(registerId: 1, schemaId: 2), relatedIris: ['a' => 'https://example.org/a']);

		$this->expectException(Error::class);
		$page->relatedIris = [];
	}//end testTheRelatedIrisCannotChangeAfterwards()

	/**
	 * The target cannot be swapped once the page is built.
	 *
	 * @return void
	 */
	public function testTheTargetCannotChangeAfterwards(): void {
		$page = new JsonLdPage(target: $this->target(registerId: 1, schemaId: 2), relatedIris: []);

		$this->expectException(Error::class);
		$page->target = $this->target(registerId: 4, schemaId: 5);
	}//end testTheTargetCannotChangeAfterwards()
}//end class
