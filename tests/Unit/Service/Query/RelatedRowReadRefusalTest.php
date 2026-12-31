<?php

/**
 * The refusal to filter or sort on a property the caller may not read.
 *
 * Sorting or filtering on a withheld property leaks its value through the order
 * or the result count, so a withheld sort is always refused and a withheld
 * filter is refused unless the guard allows that exact value. The refusal steps
 * aside with RBAC off and in a system context, where no read rule applies.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Service\Query\PropertyReadGuard;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowReadRefusal;
use OCA\OpenRegister\Service\SystemOperationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowReadRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ExplicitRevealQueryException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrderParameter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
class RelatedRowReadRefusalTest extends TestCase {

	/**
	 * Sorting on a withheld property is refused: the order alone would reveal its values.
	 *
	 * @return void
	 */
	public function testASortOnAWithheldPropertyIsRefused(): void {
		$this->expectException(ExplicitRevealQueryException::class);
		$this->expectExceptionMessage("'code' cannot be filtered or sorted on.");

		$this->refusal(filterAllowed: true)->refuseUnreadableFilterOrSort(query: ['_order' => ['code' => 'ASC']], schema: $this->schema());
	}//end testASortOnAWithheldPropertyIsRefused()

	/**
	 * Filtering a withheld property on a value the guard does not allow is refused.
	 *
	 * @return void
	 */
	public function testAFilterOnAWithheldPropertyIsRefused(): void {
		$this->expectException(ExplicitRevealQueryException::class);
		$this->expectExceptionMessage("'code' cannot be filtered or sorted on.");

		$this->refusal(filterAllowed: false)->refuseUnreadableFilterOrSort(query: ['code' => 'A-1'], schema: $this->schema());
	}//end testAFilterOnAWithheldPropertyIsRefused()

	/**
	 * A filter value the guard allows on a withheld property passes.
	 *
	 * @return void
	 */
	public function testAnAllowedFilterValuePasses(): void {
		$this->refusal(filterAllowed: true)->refuseUnreadableFilterOrSort(query: ['code' => 'A-1'], schema: $this->schema());

		$this->addToAssertionCount(1);
	}//end testAnAllowedFilterValuePasses()

	/**
	 * Filtering and sorting on a readable property is never refused.
	 *
	 * @return void
	 */
	public function testAReadablePropertyPasses(): void {
		$this->refusal(filterAllowed: false)->refuseUnreadableFilterOrSort(query: ['title' => 'x', '_order' => ['title' => 'DESC']], schema: $this->schema());

		$this->addToAssertionCount(1);
	}//end testAReadablePropertyPasses()

	/**
	 * With RBAC switched off for the query, no read rule applies.
	 *
	 * @return void
	 */
	public function testRbacOffSkipsTheRefusal(): void {
		foreach ([false, 'false', '0', 0] as $off) {
			$this->refusal(filterAllowed: false)->refuseUnreadableFilterOrSort(query: ['_rbac' => $off, '_order' => ['code' => 'ASC']], schema: $this->schema());
		}

		$this->addToAssertionCount(1);
	}//end testRbacOffSkipsTheRefusal()

	/**
	 * In a system context, no read rule applies.
	 *
	 * @return void
	 */
	public function testASystemContextSkipsTheRefusal(): void {
		$refusal = $this->refusal(filterAllowed: false);
		$schema  = $this->schema();

		(new SystemOperationContext())->run(
			static fn () => $refusal->refuseUnreadableFilterOrSort(query: ['_order' => ['code' => 'ASC']], schema: $schema)
		);

		$this->addToAssertionCount(1);
	}//end testASystemContextSkipsTheRefusal()

	/**
	 * A schema without any property authorization has no read rule to enforce.
	 *
	 * @return void
	 */
	public function testASchemaWithoutReadRulesPasses(): void {
		$schema = new Schema();
		$schema->setProperties(['code' => ['type' => 'string']]);

		$this->refusal(filterAllowed: false)->refuseUnreadableFilterOrSort(query: ['_order' => ['code' => 'ASC']], schema: $schema);

		$this->addToAssertionCount(1);
	}//end testASchemaWithoutReadRulesPasses()

	/**
	 * A refusal whose guard withholds `code` and allows or refuses filtering it on a value.
	 *
	 * @param bool $filterAllowed What the guard answers for filtering `code` on a value.
	 *
	 * @return RelatedRowReadRefusal The refusal.
	 */
	private function refusal(bool $filterAllowed): RelatedRowReadRefusal {
		$guard = $this->createMock(PropertyReadGuard::class);
		$guard->method('mayRead')->willReturnCallback(static fn (Schema $schema, string $name): bool => $name !== 'code');
		$guard->method('mayFilterOnValue')->willReturn($filterAllowed);

		return new RelatedRowReadRefusal(
			access: new RelatedRowAccess(rbac: $this->createMock(MagicRbacHandler::class), logger: new NullLogger(), guard: $guard)
		);
	}//end refusal()

	/**
	 * A schema whose `code` property only admins may read.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'title' => ['type' => 'string'],
				'code'  => ['type' => 'string', 'authorization' => ['read' => ['admin']]],
			]
		);

		return $schema;
	}//end schema()
}//end class
