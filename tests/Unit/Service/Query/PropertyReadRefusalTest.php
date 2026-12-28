<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Service\Query\PropertyReadRefusal;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A filter or sort on a property the caller may not read is refused.
 *
 * @covers \OCA\OpenRegister\Service\Query\PropertyReadRefusal
 * @uses \OCA\OpenRegister\Db\Schema
 */
final class PropertyReadRefusalTest extends TestCase {

	private RelatedRowAccess&MockObject $access;

	private PropertyReadRefusal $refusal;

	/**
	 * Build the refusal over a mocked access check.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->access  = $this->createMock(RelatedRowAccess::class);
		$this->refusal = new PropertyReadRefusal(access: $this->access);
	}//end setUp()

	/**
	 * A schema whose `salary` carries a read rule.
	 *
	 * @return Schema
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties([
			'name'   => ['type' => 'string'],
			'salary' => ['type' => 'number', 'authorization' => ['read' => [['group' => 'hr']]]],
		]);
		return $schema;
	}//end schema()

	/**
	 * A filter on a withheld property is refused, naming it.
	 *
	 * @return void
	 */
	public function testAFilterOnAWithheldPropertyIsRefused(): void {
		$this->access->method('mayReadProperty')->willReturnCallback(static fn (Schema $schema, string $property): bool => $property !== 'salary');
		$this->access->method('mayFilterOnValue')->willReturn(false);

		$this->expectException(ExplicitRevealQueryException::class);
		$this->expectExceptionMessage("'salary' cannot be filtered or sorted on.");
		$this->refusal->refuse(query: ['salary' => 5000], schema: self::schema());
	}//end testAFilterOnAWithheldPropertyIsRefused()

	/**
	 * A sort on a withheld property is refused even when the filter value would be admitted.
	 *
	 * @return void
	 */
	public function testASortOnAWithheldPropertyIsRefused(): void {
		$this->access->method('mayReadProperty')->willReturn(false);
		$this->access->method('mayFilterOnValue')->willReturn(true);

		$this->expectException(ExplicitRevealQueryException::class);
		$this->refusal->refuse(query: ['_order' => ['salary' => 'desc']], schema: self::schema());
	}//end testASortOnAWithheldPropertyIsRefused()

	/**
	 * An exact filter the access rules admit passes, and so does a readable property.
	 *
	 * @return void
	 */
	public function testAnAdmittedFilterAndAReadablePropertyPass(): void {
		$this->access->method('mayReadProperty')->willReturnCallback(static fn (Schema $schema, string $property): bool => $property === 'name');
		$this->access->method('mayFilterOnValue')->willReturn(true);

		$this->refusal->refuse(query: ['salary' => 5000, 'name' => 'Ada', '_order' => ['name' => 'asc']], schema: self::schema());
		$this->addToAssertionCount(1);
	}//end testAnAdmittedFilterAndAReadablePropertyPass()

	/**
	 * With RBAC off, or no property carrying a read rule, nothing is asked.
	 *
	 * @return void
	 */
	public function testNothingIsAskedWhenReadRulesDoNotApply(): void {
		$this->access->expects($this->never())->method('mayReadProperty');

		foreach ([false, 'false', '0', 0] as $off) {
			$this->refusal->refuse(query: ['salary' => 5000, '_rbac' => $off], schema: self::schema());
		}

		$plain = new Schema();
		$plain->setProperties(['name' => ['type' => 'string']]);
		$this->refusal->refuse(query: ['name' => 'Ada'], schema: $plain);
	}//end testNothingIsAskedWhenReadRulesDoNotApply()
}//end class
