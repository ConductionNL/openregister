<?php

/**
 * The unique-hint annotation validator is a contract the Core area owns and Search implements, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Quality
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

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Quality;

use OCA\OpenRegister\Kernel\Contracts\Core\UniqueHintAnnotationValidatorInterface;
use OCA\OpenRegister\Search\Service\Quality\UniqueHintAnnotationValidator;
use OCA\OpenRegister\Search\Service\SearchAnnotationValidators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class UniqueHintAnnotationValidatorContractTest extends TestCase {

	/**
	 * The validator implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheValidatorKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Quality\\UniqueHintAnnotationValidatorInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(UniqueHintAnnotationValidator::class, UniqueHintAnnotationValidatorInterface::class));
		$this->assertTrue(is_subclass_of(UniqueHintAnnotationValidator::class, $former));
	}//end testTheValidatorKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, keeps its two methods and is bound to the validator.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheValidator(): void {
		$contract = new ReflectionClass(UniqueHintAnnotationValidatorInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['nominated', 'validate'], $methods);

		$bindings = json_decode((string) file_get_contents(__DIR__.'/../../../../../lib/Search/search-wiring-bindings.json'), true);
		$this->assertSame(UniqueHintAnnotationValidator::class, $bindings[UniqueHintAnnotationValidatorInterface::class] ?? null);
		$this->assertInstanceOf(UniqueHintAnnotationValidatorInterface::class, SearchAnnotationValidators::uniqueHint());
	}//end testTheContractIsACoreContractBoundToTheValidator()
}//end class
