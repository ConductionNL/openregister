<?php

/**
 * RelationshipGrantDeclarationFaultsTest: the exact faults of a block and how a sound one is read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\DeclarationNames;
use OCA\OpenRegister\Service\Rbac\RelationshipGrantDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Every fault of a block, in order, and the names a sound block is read with.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(RelationshipGrantDeclaration::class)]
#[UsesClass(DeclarationNames::class)]
final class RelationshipGrantDeclarationFaultsTest extends TestCase {

	/**
	 * A block with a fault in every part lists each, types first, then roles, then fields.
	 *
	 * @return void
	 */
	public function testEveryFaultIsListedInOrder(): void {
		$block = [
			'types' => ['' => ['read'], 'a' => 'read', 'b' => ['read', 'manage', 'manage'], 'c' => ['read']],
			'actsAs' => [],
			'recordRoles' => ['ok', 3],
			'fields' => ['kind' => 'x', 'to' => 5, 'from' => 'van'],
		];

		$this->assertSame(
			[
				'`types.` must be a non-empty list of verbs',
				'`types.a` must be a non-empty list of verbs',
				'`types.b` may not include manage: a relationship is not a route to administration',
				'`actsAs` must be a non-empty list of the party roles through which a user acts for a party',
				'`recordRoles` must be a list of party roles',
				'`fields.kind` is not one of from, to, type, start, end',
				'`fields.to` must name a property',
			],
			RelationshipGrantDeclaration::errorsOf(block: $block)
		);
	}//end testEveryFaultIsListedInOrder()

	/**
	 * A missing or empty type map is one fault; an empty field map is none.
	 *
	 * @return void
	 */
	public function testTheMapsThemselvesAreChecked(): void {
		$types = '`types` must map each relationship type to the verbs it grants';
		$this->assertSame([$types], RelationshipGrantDeclaration::errorsOf(block: ['actsAs' => ['self']]));
		$this->assertSame([$types], RelationshipGrantDeclaration::errorsOf(block: ['types' => [], 'actsAs' => ['self']]));
		$this->assertSame([], RelationshipGrantDeclaration::errorsOf(block: ['types' => ['x' => ['read']], 'actsAs' => ['self'], 'fields' => []]));
		$this->assertSame(['the declaration must be an object'], RelationshipGrantDeclaration::errorsOf(block: 'x'));
		$this->assertSame(['the declaration must be an object'], RelationshipGrantDeclaration::errorsOf(block: []));
	}//end testTheMapsThemselvesAreChecked()

	/**
	 * A sound block is read with trimmed, distinct names and trimmed field properties.
	 *
	 * @return void
	 */
	public function testASoundBlockIsReadTrimmedAndDistinct(): void {
		$declaration = RelationshipGrantDeclaration::fromBlock(
			block: [
				'types' => [' gemachtigde ' => [' read', 'read ', 'update']],
				'actsAs' => ['self', ' self '],
				'recordRoles' => [' aanvrager '],
				'fields' => ['from' => ' van '],
			]
		);

		$this->assertNotNull($declaration);
		$this->assertSame(['gemachtigde' => ['read', 'update']], $declaration->types);
		$this->assertSame(['self'], $declaration->actsAs);
		$this->assertSame(['aanvrager'], $declaration->recordRoles);
		$this->assertSame('van', $declaration->fields['from']);
		$this->assertSame('toContact', $declaration->fields['to']);
		$this->assertSame(['read', 'update'], $declaration->verbsFor(type: ' gemachtigde '));
		$this->assertSame([], $declaration->verbsFor(type: 'other'));
		$this->assertNull(RelationshipGrantDeclaration::fromBlock(block: null));
	}//end testASoundBlockIsReadTrimmedAndDistinct()
}//end class
