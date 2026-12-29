<?php

/**
 * JsonLdPageTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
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
 * A page bundles its target with the related document IRIs, and neither can change afterwards.
 *
 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
 */
class JsonLdPageTest extends TestCase {

	/**
	 * The page hands back the very target and the IRIs, keyed by UUID, that it was built with.
	 *
	 * @return void
	 */
	public function testThePageKeepsItsTargetAndRelatedIris(): void {
		$target = new JsonLdTarget(register: new Register(), schema: new Schema());
		$iris   = [
			'7f1c0a52-0d5c-4c0e-9d1b-2f6a1b3c4d5e' => 'https://example.org/api/objects/r/s/7f1c0a52-0d5c-4c0e-9d1b-2f6a1b3c4d5e',
			'0b9e8d7c-6a5b-4c3d-2e1f-0a9b8c7d6e5f' => 'https://example.org/api/objects/r/s/0b9e8d7c-6a5b-4c3d-2e1f-0a9b8c7d6e5f',
		];

		$page = new JsonLdPage(target: $target, relatedIris: $iris);

		$this->assertSame($target, $page->target);
		$this->assertSame($target->register, $page->target->register);
		$this->assertSame($iris, $page->relatedIris);
	}//end testThePageKeepsItsTargetAndRelatedIris()

	/**
	 * A page without relations carries an empty IRI map.
	 *
	 * @return void
	 */
	public function testAPageWithoutRelationsHasNoIris(): void {
		$page = new JsonLdPage(target: new JsonLdTarget(register: new Register(), schema: new Schema()), relatedIris: []);

		$this->assertSame([], $page->relatedIris);
	}//end testAPageWithoutRelationsHasNoIris()

	/**
	 * The related IRIs cannot be swapped once the page is built, so every node of a page renders the same relations.
	 *
	 * @return void
	 */
	public function testTheRelatedIrisCannotChangeAfterwards(): void {
		$page = new JsonLdPage(target: new JsonLdTarget(register: new Register(), schema: new Schema()), relatedIris: ['a' => 'https://example.org/a']);

		$this->expectException(Error::class);
		$page->relatedIris = [];
	}//end testTheRelatedIrisCannotChangeAfterwards()

	/**
	 * The target cannot be swapped once the page is built.
	 *
	 * @return void
	 */
	public function testTheTargetCannotChangeAfterwards(): void {
		$page = new JsonLdPage(target: new JsonLdTarget(register: new Register(), schema: new Schema()), relatedIris: []);

		$this->expectException(Error::class);
		$page->target = new JsonLdTarget(register: new Register(), schema: new Schema());
	}//end testTheTargetCannotChangeAfterwards()
}//end class
