<?php

/**
 * Unit tests for SchemaSlugMove.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Service\Schema\SchemaSlugMove;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins how one slug move rewrites a reference and the former slugs.
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
 */
#[CoversClass(SchemaSlugMove::class)]
final class SchemaSlugMoveTest extends TestCase {

	/**
	 * A bare reference and a path ending in the old slug are rewritten.
	 *
	 * @return void
	 */
	public function testABareOrPathReferenceToTheOldSlugIsRewritten(): void {
		$move = new SchemaSlugMove(from: 'melding', to: 'signaal');

		$this->assertSame('signaal', $move->renamed(reference: 'melding'));
		$this->assertSame('#/components/schemas/signaal', $move->renamed(reference: '#/components/schemas/melding'));
	}//end testABareOrPathReferenceToTheOldSlugIsRewritten()

	/**
	 * A reference that does not name the old slug, or is not a string, stays as it is.
	 *
	 * @return void
	 */
	public function testAnyOtherReferenceIsLeftAlone(): void {
		$move = new SchemaSlugMove(from: 'melding', to: 'signaal');

		$this->assertNull($move->renamed(reference: 'oudemelding'));
		$this->assertNull($move->renamed(reference: '#/components/schemas/meldingen'));
		$this->assertNull($move->renamed(reference: 42));
		$this->assertNull($move->renamed(reference: null));
	}//end testAnyOtherReferenceIsLeftAlone()

	/**
	 * The old slug joins the former slugs at the end, once, and the new slug leaves them.
	 *
	 * @return void
	 */
	public function testTheFormerSlugsGainTheOldSlugAndLoseTheNewOne(): void {
		$move = new SchemaSlugMove(from: 'melding', to: 'signaal');

		$this->assertSame(['melding'], $move->formerSlugsAfter(former: []));
		$this->assertSame(['oud', 'melding'], $move->formerSlugsAfter(former: ['melding', 'signaal', 'oud', 3]));
	}//end testTheFormerSlugsGainTheOldSlugAndLoseTheNewOne()
}//end class
