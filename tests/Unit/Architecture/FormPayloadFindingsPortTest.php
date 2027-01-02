<?php

/**
 * The form submit (Processes) reaches Core's payload findings through a Kernel port.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\FormPayloadFindingsInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Form\FormPayloadFindings;
use OCA\OpenRegister\Service\Form\FormSubmitKeeping;
use OCA\OpenRegister\Service\Form\FormSubmitRefusals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * FormSubmitKeeping and FormSubmitRefusals type against the port, and Core binds it.
 */
final class FormPayloadFindingsPortTest extends TestCase {

	/**
	 * The Processes classes that take the findings, with their parameter.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function callers(): array {
		return [
			'submit keeping' => [FormSubmitKeeping::class, 'findings'],
			'submit refusals' => [FormSubmitRefusals::class, 'findings'],
		];
	}//end callers()

	/**
	 * The caller's constructor names the port, not the Core class.
	 *
	 * @param class-string $class     The caller.
	 * @param string       $parameter The constructor parameter.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testCallerTypesAgainstThePort(string $class, string $parameter): void {
		$types = [];
		foreach ((new ReflectionClass($class))->getConstructor()->getParameters() as $each) {
			$types[$each->getName()] = $each->getType()->getName();
		}

		$this->assertSame(expected: FormPayloadFindingsInterface::class, actual: $types[$parameter] ?? null);
	}//end testCallerTypesAgainstThePort()

	/**
	 * Core's class implements the port and Core's binding map names it.
	 *
	 * @return void
	 */
	public function testPortIsImplementedAndBound(): void {
		$this->assertInstanceOf(expected: FormPayloadFindingsInterface::class, actual: new FormPayloadFindings());
		$this->assertSame(expected: FormPayloadFindings::class, actual: CoreServiceBindings::bindings()[FormPayloadFindingsInterface::class] ?? null);
	}//end testPortIsImplementedAndBound()
}//end class
