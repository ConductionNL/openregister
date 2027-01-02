<?php

/**
 * PropertyWriteRefusals: the write side of property-level authorization.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion and mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Lifecycle\StateFieldLists;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\PropertyWriteCheck;
use OCA\OpenRegister\Service\PropertyWriteRefusals;
use OCA\OpenRegister\Service\ProtectedCarryForward;
use OCA\OpenRegister\Service\SchemaProperty;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */
#[CoversClass(\OCA\OpenRegister\Service\PropertyWriteRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldLists::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ProtectedCarryForward::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldLists::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ProtectedCarryForward::class)]
class PropertyWriteRefusalsTest extends TestCase {

	/**
	 * A schema where `salary` and `notes` carry authorization rules and `title` does not.
	 *
	 * @return Schema
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'title' => ['type' => 'string'],
				'salary' => ['type' => 'number', 'authorization' => ['update' => ['hr']]],
				'notes' => ['type' => 'string', 'authorization' => ['read' => ['hr'], 'update' => ['hr']]],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * The refusals, with a handler that reads everything but `notes`, updates nothing governed, and is or is not an admin.
	 *
	 * @param bool          $admin  Whether the caller is an admin.
	 * @param array<string> $hidden The fields the object's state hides.
	 *
	 * @return PropertyWriteRefusals
	 */
	private function refusals(bool $admin=false, array $hidden=[]): PropertyWriteRefusals {
		$handler = $this->createMock(PropertyRbacHandler::class);
		$handler->method('isAdmin')->willReturn($admin);
		$handler->method('canReadProperty')->willReturnCallback(static fn (SchemaProperty $property): bool => $property->name !== 'notes');
		$handler->method('canUpdateProperty')->willReturn(false);

		$source = $this->createMock(FieldRulesSourceInterface::class);
		$source->method('resolve')->willReturn(new StateFieldRules(fields: new StateFieldLists(hidden: $hidden)));

		$rules = new PropertyRbacRules(
			conditionMatcher: $this->getMockBuilder(ConditionMatcher::class)->disableOriginalConstructor()->getMock(),
			stateFieldRules: $source
		);

		return new PropertyWriteRefusals(access: $handler, rules: $rules);
	}//end refusals()

	/**
	 * A governed property the caller submits with a new value is refused; an unchanged one and an ungoverned one are not.
	 *
	 * @return void
	 */
	public function testOnlyChangedGovernedPropertiesAreRefused(): void {
		$write = new PropertyWriteCheck(
			schema: self::schema(),
			request: new PropertyAccessRequest(object: ['salary' => 100, 'notes' => 'old']),
			incoming: ['title' => 'new', 'salary' => 200, 'notes' => 'old']
		);

		$this->assertSame(['salary'], $this->refusals()->getUnauthorizedProperties(write: $write));
		$this->assertSame([], $this->refusals(admin: true)->getUnauthorizedProperties(write: $write));
	}//end testOnlyChangedGovernedPropertiesAreRefused()

	/**
	 * A field the object's state hides is refused even for an admin, when its value changes.
	 *
	 * @return void
	 */
	public function testAStateHiddenFieldIsRefusedEvenForAnAdmin(): void {
		$write = new PropertyWriteCheck(
			schema: self::schema(),
			request: new PropertyAccessRequest(object: ['title' => 'a']),
			incoming: ['title' => 'b']
		);

		$this->assertSame(['title'], $this->refusals(admin: true, hidden: ['title'])->getUnauthorizedProperties(write: $write));
	}//end testAStateHiddenFieldIsRefusedEvenForAnAdmin()

	/**
	 * Governed stored values an update omits are carried forward; submitted ones are not.
	 *
	 * @return void
	 */
	public function testOmittedProtectedValuesAreCarriedForward(): void {
		$update = new ProtectedCarryForward(
			schema: self::schema(),
			incoming: ['title' => 'x', 'salary' => 1],
			stored: ['title' => 'y', 'salary' => 0, 'notes' => 'secret']
		);

		$this->assertSame(['notes'], $this->refusals()->collectOmittedProtectedProperties(update: $update));
		$this->assertSame([], $this->refusals(admin: true)->collectOmittedProtectedProperties(update: $update));
	}//end testOmittedProtectedValuesAreCarriedForward()

	/**
	 * The read-only hint lists governed properties the caller may read but not update.
	 *
	 * @return void
	 */
	public function testReadOnlyPropertiesAreReadableButNotUpdatable(): void {
		$this->assertSame(['salary'], $this->refusals()->readOnlyProperties(schema: self::schema()));
		$this->assertSame([], $this->refusals(admin: true)->readOnlyProperties(schema: self::schema()));
	}//end testReadOnlyPropertiesAreReadableButNotUpdatable()
}//end class
