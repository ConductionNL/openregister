<?php

/**
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SystemOwnedProperties;
use PHPUnit\Framework\TestCase;

/**
 * A client may not set a system-owned property on create nor change it on update.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-owned-property-is-written-only-by-the-backend
 */
final class SystemOwnedPropertiesTest extends TestCase {

	/**
	 * A schema with one system-owned property (`status`) and one ordinary one (`title`).
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'status' => ['type' => 'string', SystemOwnedProperties::KEYWORD => true],
				'title'  => ['type' => 'string'],
			]
		);
		return $schema;
	}//end schema()

	/**
	 * Only properties carrying the keyword are system-owned.
	 *
	 * @return void
	 */
	public function testOfNamesOnlyTheMarkedProperties(): void {
		self::assertSame(['status'], (new SystemOwnedProperties())->of(schema: $this->schema()));
	}//end testOfNamesOnlyTheMarkedProperties()

	/**
	 * On a create, a value is a violation and null or absence is not.
	 *
	 * @return void
	 */
	public function testACreateMaySendNullButNotAValue(): void {
		$rule = new SystemOwnedProperties();

		$violations = $rule->violations(schema: $this->schema(), payload: ['status' => 'done', 'title' => 'x'], stored: null);
		self::assertCount(1, $violations);
		self::assertSame('status', $violations[0]['property']);

		self::assertSame([], $rule->violations(schema: $this->schema(), payload: ['status' => null], stored: null));
		self::assertSame([], $rule->violations(schema: $this->schema(), payload: ['title' => 'x'], stored: null));
	}//end testACreateMaySendNullButNotAValue()

	/**
	 * On an update, sending back the stored value is not a change; another value is.
	 *
	 * @return void
	 */
	public function testAnUpdateMaySendBackTheStoredValueOnly(): void {
		$rule   = new SystemOwnedProperties();
		$stored = ['status' => 'open', 'title' => 'x'];

		self::assertSame([], $rule->violations(schema: $this->schema(), payload: ['status' => 'open'], stored: $stored));
		self::assertCount(1, $rule->violations(schema: $this->schema(), payload: ['status' => 'done'], stored: $stored));
		self::assertCount(1, $rule->violations(schema: $this->schema(), payload: ['status' => 'done'], stored: ['title' => 'x']));
		self::assertSame([], $rule->violations(schema: $this->schema(), payload: ['status' => null], stored: ['title' => 'x']));
	}//end testAnUpdateMaySendBackTheStoredValueOnly()
}//end class
