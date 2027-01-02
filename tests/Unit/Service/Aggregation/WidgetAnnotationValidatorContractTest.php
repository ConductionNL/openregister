<?php

/**
 * The widget annotation check is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Kernel\Contracts\Core\WidgetAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Aggregation\WidgetAnnotationValidator;
use OCA\OpenRegister\Service\CoreServiceBindings;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * @coversNothing
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class WidgetAnnotationValidatorContractTest extends TestCase {

	/**
	 * The validator implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheValidatorKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Aggregation\\WidgetAnnotationValidatorInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(WidgetAnnotationValidator::class, WidgetAnnotationValidatorInterface::class));
		$this->assertTrue(is_subclass_of(WidgetAnnotationValidator::class, $former));
	}//end testTheValidatorKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, declares only validate(), and Core binds it to the validator.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheValidator(): void {
		$contract = new ReflectionClass(WidgetAnnotationValidatorInterface::class);
		$names    = array_map(static fn (ReflectionMethod $method): string => $method->getName(), $contract->getMethods());

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['validate'], $names);
		$this->assertSame(WidgetAnnotationValidator::class, CoreServiceBindings::BINDINGS[WidgetAnnotationValidatorInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheValidator()
}//end class
