<?php

/**
 * SchemaReferencePaths: rewriting the slug references of a schema's properties and restoring them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Service\Schema\SchemaReferencePaths;
use OCA\OpenRegister\Service\Schema\SchemaSlugMove;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins SchemaReferencePaths::rewrite() and restore().
 */
#[CoversClass(SchemaReferencePaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schema\SchemaSlugMove::class)]
class SchemaReferencePathsTest extends TestCase {

	/**
	 * A bare slug and a path ending in the slug are rewritten, on `$ref` and on `items.$ref`; anything else stays.
	 *
	 * @return void
	 */
	public function testRewriteChangesOnlyReferencesThatNameTheSlug(): void {
		$properties = [
			'melding'  => ['type' => 'object', '$ref' => 'melding'],
			'meldingen' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/melding']],
			'byId'     => ['$ref' => '42'],
			'similar'  => ['$ref' => 'oudemelding'],
			'title'    => 'not a property definition',
		];

		[$rewritten, $changes] = (new SchemaReferencePaths())->rewrite(properties: $properties, move: new SchemaSlugMove(from: 'melding', to: 'signaal'));

		$this->assertSame('signaal', $rewritten['melding']['$ref']);
		$this->assertSame('#/components/schemas/signaal', $rewritten['meldingen']['items']['$ref']);
		$this->assertSame('42', $rewritten['byId']['$ref']);
		$this->assertSame('oudemelding', $rewritten['similar']['$ref']);
		$this->assertSame('not a property definition', $rewritten['title']);
		$this->assertSame(
			[
				['path' => ['melding', '$ref'], 'was' => 'melding', 'now' => 'signaal'],
				['path' => ['meldingen', 'items', '$ref'], 'was' => '#/components/schemas/melding', 'now' => '#/components/schemas/signaal'],
			],
			$changes
		);
	}//end testRewriteChangesOnlyReferencesThatNameTheSlug()

	/**
	 * Properties without a reference to the slug come back unchanged, with no changes and no keys added.
	 *
	 * @return void
	 */
	public function testRewriteWithoutAMatchAddsNothing(): void {
		$properties = ['name' => ['type' => 'string'], 'tags' => ['type' => 'array', 'items' => ['type' => 'string']]];

		[$rewritten, $changes] = (new SchemaReferencePaths())->rewrite(properties: $properties, move: new SchemaSlugMove(from: 'melding', to: 'signaal'));

		$this->assertSame($properties, $rewritten);
		$this->assertSame([], $changes);
	}//end testRewriteWithoutAMatchAddsNothing()

	/**
	 * A path that still holds the rewritten value is restored; a path changed since, or missing, is a conflict.
	 *
	 * @return void
	 */
	public function testRestorePutsBackOnlyWhatStillHoldsTheRewrite(): void {
		$properties = [
			'melding'   => ['$ref' => 'signaal'],
			'meldingen' => ['items' => ['$ref' => 'iets-anders']],
		];
		$reference  = [
			'schemaId' => 7,
			'paths'    => [
				['path' => ['melding', '$ref'], 'was' => 'melding', 'now' => 'signaal'],
				['path' => ['meldingen', 'items', '$ref'], 'was' => 'melding', 'now' => 'signaal'],
				['path' => ['verwijderd', '$ref'], 'was' => 'melding', 'now' => 'signaal'],
				['was' => 'melding', 'now' => 'signaal'],
			],
		];

		[$restored, $tally] = (new SchemaReferencePaths())->restore(properties: $properties, reference: $reference);

		$this->assertSame('melding', $restored['melding']['$ref']);
		$this->assertSame('iets-anders', $restored['meldingen']['items']['$ref']);
		$this->assertArrayNotHasKey('verwijderd', $restored);
		$this->assertSame(['restored' => 1, 'conflicts' => 3], $tally);
	}//end testRestorePutsBackOnlyWhatStillHoldsTheRewrite()

	/**
	 * A record whose paths are not a list restores nothing and counts no conflict.
	 *
	 * @return void
	 */
	public function testRestoreWithoutARecordedListDoesNothing(): void {
		$properties = ['melding' => ['$ref' => 'signaal']];

		[$restored, $tally] = (new SchemaReferencePaths())->restore(properties: $properties, reference: ['schemaId' => 7, 'paths' => 'broken']);

		$this->assertSame($properties, $restored);
		$this->assertSame(['restored' => 0, 'conflicts' => 0], $tally);
	}//end testRestoreWithoutARecordedListDoesNothing()
}//end class
