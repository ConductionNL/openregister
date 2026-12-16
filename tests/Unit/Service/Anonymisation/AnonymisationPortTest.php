<?php

/**
 * The anonymisation backend answers the Compliance AnonymisationInterface port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Kernel\Contracts\AnonymisationMethodsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AnonymisationInterface;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\Anonymisation\BackendMethodsInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendState;
use PHPUnit\Framework\TestCase;

/**
 * The port's effective method is the resolved state's, and its literals are the backend's.
 */
class AnonymisationPortTest extends TestCase {

	/**
	 * The backend service is the port.
	 *
	 * @return void
	 */
	public function testTheBackendServiceIsThePort(): void {
		$this->assertTrue(is_subclass_of(AnonymisationBackendService::class, AnonymisationInterface::class));
	}

	/**
	 * The method literals are the backend literals.
	 *
	 * @return void
	 */
	public function testTheMethodLiteralsAreTheBackendLiterals(): void {
		$this->assertSame(BackendMethodsInterface::METHODS, AnonymisationInterface::METHODS);
		$this->assertSame(AnonymisationMethodsInterface::METHOD_OPENANONYMISER, AnonymisationInterface::METHOD_OPENANONYMISER);
		$this->assertSame('openanonymiser', AnonymisationInterface::METHOD_OPENANONYMISER);
	}

	/**
	 * The effective method is the resolved states.
	 *
	 * @return void
	 */
	public function testTheEffectiveMethodIsTheResolvedStates(): void {
		$service = $this->getMockBuilder(AnonymisationBackendService::class)
			->disableOriginalConstructor()
			->onlyMethods(['getState'])
			->getMock();
		$service->expects($this->once())->method('getState')->willReturn(
			new BackendState(true, AnonymisationMethodsInterface::METHOD_AUTO, AnonymisationMethodsInterface::METHOD_PRESIDIO, [])
		);

		$this->assertSame(AnonymisationMethodsInterface::METHOD_PRESIDIO, $service->effectiveMethod());
	}
}
