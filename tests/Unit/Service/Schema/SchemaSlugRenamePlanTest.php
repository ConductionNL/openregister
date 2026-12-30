<?php

/**
 * Direct test of a schema slug rename: recognising the plan, refusing a bad one and rewriting references.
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

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Service\Schema\SchemaSlugMove;
use OCA\OpenRegister\Service\Schema\SchemaSlugRename;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins SchemaSlugRename::isSlugRename(), problems() and rewriteReferences(), and SchemaSlugMove::formerSlugsAfter().
 */
class SchemaSlugRenamePlanTest extends TestCase {

	/**
	 * A plan is a slug rename when any step is a renameSchema.
	 *
	 * @return void
	 */
	public function testIsSlugRename(): void {
		$this->assertTrue(SchemaSlugRename::isSlugRename([['op' => 'renameSchema', 'from' => 'a', 'to' => 'b']]));
		$this->assertTrue(SchemaSlugRename::isSlugRename([['op' => 'renameProperty'], ['op' => 'renameSchema']]));
		$this->assertFalse(SchemaSlugRename::isSlugRename([['op' => 'renameProperty']]));
		$this->assertFalse(SchemaSlugRename::isSlugRename(['renameSchema']));
		$this->assertFalse(SchemaSlugRename::isSlugRename([]));
	}//end testIsSlugRename()

	/**
	 * Plans and the problems they have.
	 *
	 * @return array<string, array{array, array<int, string>}>
	 */
	public static function plans(): array {
		$alone = 'A renameSchema transform must be the only transform in its plan.';
		$needs = 'renameSchema transform #0 requires "from" and "to".';
		$self = 'renameSchema transform #0 renames a slug to itself.';

		return [
			'a good rename' => [[['op' => 'renameSchema', 'from' => 'person', 'to' => 'persoon']], []],
			'keyed by name' => [['x' => ['op' => 'renameSchema', 'from' => 'person', 'to' => 'persoon']], []],
			'with another step' => [[['op' => 'renameSchema', 'from' => 'a', 'to' => 'b'], ['op' => 'renameProperty']], [$alone]],
			'empty plan' => [[], [$alone]],
			'no from' => [[['op' => 'renameSchema', 'to' => 'b']], [$needs]],
			'blank to' => [[['op' => 'renameSchema', 'from' => 'a', 'to' => '  ']], [$needs]],
			'non-text from' => [[['op' => 'renameSchema', 'from' => 5, 'to' => 'b']], [$needs]],
			'to itself' => [[['op' => 'renameSchema', 'from' => 'a', 'to' => 'a']], [$self]],
			'to itself with padding' => [[['op' => 'renameSchema', 'from' => 'a ', 'to' => ' a']], [$self]],
		];
	}//end plans()

	/**
	 * A rename must stand alone, name both slugs and change something.
	 *
	 * @param array             $plan     The migration plan.
	 * @param array<int,string> $problems The problems.
	 *
	 * @return void
	 */
	#[DataProvider('plans')]
	public function testProblems(array $plan, array $problems): void {
		$this->assertSame($problems, SchemaSlugRename::problems($plan));
	}//end testProblems()

	/**
	 * `$ref` and `items.$ref` naming the old slug, bare or as a path's last
	 * segment, are rewritten and reported; other references are not.
	 *
	 * @return void
	 */
	public function testRewriteReferences(): void {
		$properties = [
			'owner' => ['type' => 'object', '$ref' => 'person'],
			'members' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/person']],
			'company' => ['type' => 'object', '$ref' => 'organisation'],
			'contact' => ['type' => 'object', '$ref' => 'contactperson'],
			'title' => ['type' => 'string'],
			'legacy' => 'person',
		];

		[$rewritten, $changes] = SchemaSlugRename::rewriteReferences(properties: $properties, move: new SchemaSlugMove(from: 'person', to: 'persoon'));

		$this->assertSame('persoon', $rewritten['owner']['$ref']);
		$this->assertSame('#/components/schemas/persoon', $rewritten['members']['items']['$ref']);
		$this->assertSame('organisation', $rewritten['company']['$ref']);
		$this->assertSame('contactperson', $rewritten['contact']['$ref']);
		$this->assertSame(['type' => 'string'], $rewritten['title']);
		$this->assertSame('person', $rewritten['legacy']);
		$this->assertSame(
			[
				['path' => ['owner', '$ref'], 'was' => 'person', 'now' => 'persoon'],
				['path' => ['members', 'items', '$ref'], 'was' => '#/components/schemas/person', 'now' => '#/components/schemas/persoon'],
			],
			$changes
		);
	}//end testRewriteReferences()

	/**
	 * Nothing to rewrite gives the properties back unchanged and no changes.
	 *
	 * @return void
	 */
	public function testNothingToRewrite(): void {
		$properties = ['owner' => ['$ref' => 'organisation', 'items' => 'person']];
		$this->assertSame([$properties, []], SchemaSlugRename::rewriteReferences(properties: $properties, move: new SchemaSlugMove(from: 'person', to: 'persoon')));
	}//end testNothingToRewrite()

	/**
	 * The old slug joins the former slugs once, at the end; the new slug leaves them.
	 *
	 * @return void
	 */
	public function testFormerSlugsAfter(): void {
		$this->assertSame(['person'], (new SchemaSlugMove(from: 'person', to: 'persoon'))->formerSlugsAfter(former: []));
		$this->assertSame(['mens', 'person'], (new SchemaSlugMove(from: 'person', to: 'persoon'))->formerSlugsAfter(former: ['person', 'mens', 'persoon', 7]));
	}//end testFormerSlugsAfter()
}//end class
