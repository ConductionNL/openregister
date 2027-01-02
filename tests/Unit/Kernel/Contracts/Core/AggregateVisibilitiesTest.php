<?php

/**
 * Unit tests for AggregateVisibilities.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregateVisibilities;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\AggregateVisibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Core\AggregateVisibilities::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacRuleChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AggregateVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class AggregateVisibilitiesTest extends TestCase {

	/**
	 * The builder answers Core's AggregateVisibility.
	 *
	 * @return void
	 */
	public function testOverBuildsTheAggregateVisibility(): void {
		$rbac = $this->createMock(type: PropertyRbacHandlerInterface::class);

		self::assertInstanceOf(expected: AggregateVisibility::class, actual: AggregateVisibilities::over(rbac: $rbac));
	}//end testOverBuildsTheAggregateVisibility()

	/**
	 * The check it builds asks the given handler about a governed property, and answers what it answers.
	 *
	 * @return void
	 */
	public function testTheCheckAsksTheGivenHandler(): void {
		$schema = new Schema();
		$schema->setProperties(['secret' => ['type' => 'string', 'authorization' => ['read' => ['auditors']]]]);

		$denies = $this->createMock(type: PropertyRbacHandlerInterface::class);
		$denies->expects(self::once())->method('canReadProperty')->willReturn(false);
		$admits = $this->createMock(type: PropertyRbacHandlerInterface::class);
		$admits->expects(self::once())->method('canReadProperty')->willReturn(true);

		self::assertFalse(condition: AggregateVisibilities::over(rbac: $denies)->maySummarise(schema: $schema, property: 'secret'));
		self::assertTrue(condition: AggregateVisibilities::over(rbac: $admits)->maySummarise(schema: $schema, property: 'secret'));
	}//end testTheCheckAsksTheGivenHandler()

	/**
	 * The holder cannot be instantiated.
	 *
	 * @return void
	 */
	public function testTheHolderIsNotInstantiable(): void {
		self::assertFalse(condition: (new ReflectionClass(AggregateVisibilities::class))->isInstantiable());
	}//end testTheHolderIsNotInstantiable()
}//end class
