<?php

/**
 * ObjectMetadataFieldsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL\SchemaGenerator;

use GraphQL\Type\Definition\ListOfType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\ObjectMetadataFields;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/graphql-api/spec.md
 * @spec openspec/specs/row-field-level-security/spec.md
 */
#[CoversClass(ObjectMetadataFields::class)]
final class ObjectMetadataFieldsTest extends TestCase {

	/**
	 * The fields over named stand-in scalars, for a signed-in caller or an anonymous one.
	 *
	 * @param bool $signedIn Whether somebody is signed in.
	 *
	 * @return ObjectMetadataFields
	 */
	private function fields(bool $signedIn = true): ObjectMetadataFields {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->createMock(IUser::class) : null);

		return new ObjectMetadataFields(
			['UUID' => Type::id(), 'DateTime' => Type::string(), 'JSON' => Type::boolean()],
			$session
		);
	}

	/**
	 * A stand-in audit trail entry type.
	 *
	 * @return ObjectType
	 */
	private function auditType(): ObjectType {
		return new ObjectType(['name' => 'AuditTrailEntry', 'fields' => ['id' => Type::int()]]);
	}

	public function testTheLeadingFieldsOpenWithIdentityThenOwnerAndAuditTrail(): void {
		$leading = $this->fields()->leading($this->auditType());

		$this->assertSame(['_uuid', '_register', '_schema', '_created', '_updated', '_owner', '_auditTrail'], array_keys($leading));
		$this->assertSame(Type::id(), $leading['_uuid']['type']);
		$this->assertSame(Type::int(), $leading['_register']['type']);
		$this->assertSame(Type::int(), $leading['_schema']['type']);
		$this->assertSame(Type::string(), $leading['_created']['type']);
		$this->assertSame(Type::string(), $leading['_owner']['type']);
	}

	public function testTheOwnerIsGivenToASignedInCaller(): void {
		$resolve = $this->fields(signedIn: true)->leading($this->auditType())['_owner']['resolve'];

		$this->assertSame('ada', $resolve(['_owner' => 'ada']));
		$this->assertNull($resolve([]));
	}

	public function testTheOwnerIsHiddenFromAnAnonymousCaller(): void {
		$resolve = $this->fields(signedIn: false)->leading($this->auditType())['_owner']['resolve'];

		$this->assertNull($resolve(['_owner' => 'ada']));
	}

	public function testTheAuditTrailIsAListOfEntriesThatAlwaysAnswersNull(): void {
		$audit = $this->auditType();
		$field = $this->fields()->leading($audit)['_auditTrail'];

		$this->assertInstanceOf(ListOfType::class, $field['type']);
		$this->assertSame($audit, $field['type']->getWrappedType());
		$this->assertSame(10, $field['args']['last']['defaultValue']);
		$this->assertNull($field['resolve'](['_auditTrail' => [['id' => 1]]]));
	}

	public function testUsedByIsTheJsonScalar(): void {
		$usedBy = $this->fields()->usedBy();

		$this->assertSame(Type::boolean(), $usedBy['type']);
		$this->assertStringContainsString('reverse relationships', $usedBy['description']);
	}
}
