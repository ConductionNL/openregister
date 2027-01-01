<?php

declare(strict_types=1);

/**
 * PersonLinkRoles Unit Tests.
 *
 * The roles a person can hold on an object come from the schema's `linkRoles` vocabulary; a role
 * outside a declared vocabulary is refused with a 400 naming the allowed keys, and a schema
 * without one accepts any role.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\PersonLinkRoles;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PersonLinkRoles.
 */
class PersonLinkRolesTest extends TestCase {

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * The roles under test.
	 *
	 * @var PersonLinkRoles
	 */
	private PersonLinkRoles $roles;

	/**
	 * Schema 1 declares two roles, schema 2 none, schema 3 does not exist.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->schemas->method('find')->willReturnCallback(
			static function (int $id): Schema {
				if ($id === 3) {
					throw new DoesNotExistException('no schema');
				}

				$schema = new Schema();
				if ($id === 1) {
					$schema->setConfiguration(['linkRoles' => ['owner', ['key' => 'reviewer', 'label' => 'Reviewer']]]);
				}

				return $schema;
			}
		);
		$this->roles = new PersonLinkRoles($this->schemas);
	}//end setUp()

	/**
	 * The vocabulary is the schema's linkRoles, normalised to key and label.
	 *
	 * @return void
	 */
	public function testVocabulary(): void {
		$keys = array_column($this->roles->vocabulary(1), 'key');

		$this->assertSame(['owner', 'reviewer'], $keys);
	}//end testVocabulary()

	/**
	 * No schema, a schema without roles and a missing schema have no vocabulary.
	 *
	 * @return void
	 */
	public function testNoVocabulary(): void {
		$this->assertSame([], $this->roles->vocabulary(null));
		$this->assertSame([], $this->roles->vocabulary(2));
		$this->assertSame([], $this->roles->vocabulary(3));
	}//end testNoVocabulary()

	/**
	 * The role a payload names is trimmed, and an empty or missing role is null.
	 *
	 * @return void
	 */
	public function testTheRoleIsTrimmedAndEmptyIsNull(): void {
		$this->assertSame('owner', $this->roles->roleOf(['role' => '  owner ']));
		$this->assertNull($this->roles->roleOf(['role' => '   ']));
		$this->assertNull($this->roles->roleOf([]));
	}//end testTheRoleIsTrimmedAndEmptyIsNull()

	/**
	 * A role in the vocabulary, no role at all, and any role on a schema without a vocabulary are allowed.
	 *
	 * @return void
	 */
	public function testAllowedRoles(): void {
		$this->roles->assertAllowed(1, 'reviewer');
		$this->roles->assertAllowed(1, null);
		$this->roles->assertAllowed(2, 'anything');
		$this->roles->assertAllowed(null, 'anything');

		$this->addToAssertionCount(1);
	}//end testAllowedRoles()

	/**
	 * A role outside a declared vocabulary is refused with a 400 naming the allowed keys.
	 *
	 * @return void
	 */
	public function testRoleOutsideTheVocabularyIsRefused(): void {
		try {
			$this->roles->assertAllowed(1, 'Owner');
			$this->fail('A role outside the vocabulary was accepted');
		} catch (Exception $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertSame('Role "Owner" is not one of: owner, reviewer', $e->getMessage());
		}
	}//end testRoleOutsideTheVocabularyIsRefused()
}//end class
