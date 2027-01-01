<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of RbacGroupCollector: groups from register, schema and
 * property authorization blocks (string rules, {group} rules, role
 * assignments), OAuth scopes, and the provisionable list (trimmed, deduped,
 * reserved principals and non-strings dropped, first-seen order).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Authorization\RbacGroupCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Authorization\RbacGroupCollector::class)]
final class RbacGroupCollectorDirectTest extends TestCase {

	public function testARuleIsAStringOrAGroupEntry(): void {
		$collector = new RbacGroupCollector();
		$this->assertSame('kcc', $collector->groupFromRule('kcc'));
		$this->assertSame('kcc', $collector->groupFromRule(['group' => 'kcc', 'match' => []]));
		$this->assertNull($collector->groupFromRule(['group' => ['kcc']]));
		$this->assertNull($collector->groupFromRule(['user' => 'bo']));
		$this->assertNull($collector->groupFromRule(5));
	}//end testARuleIsAStringOrAGroupEntry()

	public function testAnAuthorizationBlockYieldsRuleAndRoleGroups(): void {
		$collector = new RbacGroupCollector();
		$this->assertSame([], $collector->fromAuthorizationBlock(null));
		$this->assertSame([], $collector->fromAuthorizationBlock([]));
		$this->assertSame(
			['kcc', 'juristen', 'behandelaars', 'teamleiders', 'archief'],
			$collector->fromAuthorizationBlock([
				'read' => ['kcc', ['group' => 'juristen'], ['user' => 'bo']],
				'update' => 'public',
				'roles' => ['behandelaar' => ['behandelaars', 'teamleiders', 3], 'archivaris' => 'archief'],
			])
		);
		$this->assertSame([], $collector->fromAuthorizationBlock([7 => 'x']));
	}//end testAnAuthorizationBlockYieldsRuleAndRoleGroups()

	public function testSchemasCollectTheirOwnAndTheirPropertiesGroups(): void {
		$collector = new RbacGroupCollector();
		$schema = [
			'authorization' => ['read' => ['kcc']],
			'properties' => ['bsn' => ['authorization' => ['read' => ['privacy']]], 'title' => ['type' => 'string'], 'odd' => 'string'],
		];
		$this->assertSame(['kcc', 'privacy'], $collector->fromSchemaDefinition($schema));
		$this->assertSame(['kcc', 'privacy', 'b'], $collector->fromSchemaDefinitions([$schema, 'skip', ['authorization' => ['create' => ['b']]]]));
		$this->assertSame([], $collector->fromSchemaDefinitions('nope'));
		$this->assertSame([], $collector->fromAuthorizationOwners(null));
	}//end testSchemasCollectTheirOwnAndTheirPropertiesGroups()

	public function testScopesAreTheStringKeysOfTheAuthorizationCodeFlow(): void {
		$collector = new RbacGroupCollector();
		$scopes = ['kcc' => 'KCC', 0 => 'x', 'beheer' => ''];
		$document = ['components' => ['securitySchemes' => ['oauth2' => ['flows' => ['authorizationCode' => ['scopes' => $scopes]]]]]];
		$this->assertSame(['kcc', 'beheer'], $collector->fromScopeMap($document));
		$this->assertSame([], $collector->fromScopeMap(['components' => []]));
	}//end testScopesAreTheStringKeysOfTheAuthorizationCodeFlow()

	public function testProvisionableIsTrimmedDedupedAndWithoutReservedPrincipals(): void {
		$collector = new RbacGroupCollector();
		$this->assertSame(
			['kcc', 'juristen', 'Admin'],
			$collector->provisionable([' kcc ', 'admin', 'public', 'authenticated', '', '  ', 'juristen', 'kcc', 4, null, 'Admin', 'juristen'])
		);
	}//end testProvisionableIsTrimmedDedupedAndWithoutReservedPrincipals()

	public function testADocumentCombinesRegistersSchemasAndScopes(): void {
		$document = [
			'components' => [
				'registers' => ['zaken' => ['authorization' => ['read' => ['kcc', 'admin']]]],
				'schemas' => ['zaak' => ['authorization' => ['update' => [['group' => 'juristen']]]]],
				'securitySchemes' => ['oauth2' => ['flows' => ['authorizationCode' => ['scopes' => ['beheer' => 'Beheer', 'kcc' => 'KCC']]]]],
			],
		];
		$this->assertSame(['kcc', 'juristen', 'beheer'], (new RbacGroupCollector())->fromDocument($document));
		$this->assertSame([], (new RbacGroupCollector())->fromDocument([]));
	}//end testADocumentCombinesRegistersSchemasAndScopes()
}//end class
