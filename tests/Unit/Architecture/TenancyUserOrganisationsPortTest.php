<?php

/**
 * The processing log's controller reaches the user's organisations through a Kernel port.
 *
 * The processing log controller and its access check only list the signed-in
 * user's organisations. They hold TenancyUserOrganisationsInterface (Kernel)
 * instead of Core's OrganisationServiceInterface, and Core's map binds the port
 * to the organisation service, which keeps one instance. A caller that types
 * against the Core interface again brings the cross-area reference back, and a
 * port without its binding is a runtime 500; this test pins both.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Controller\ProcessingLogController;
use OCA\OpenRegister\Controller\Support\ProcessingLogAccess;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyUserOrganisationsInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\OrganisationService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

#[CoversNothing]
final class TenancyUserOrganisationsPortTest extends TestCase {

	/**
	 * The callers and the constructor parameter that takes the port.
	 *
	 * @return array<string, array{class-string, string}>
	 */
	public static function callers(): array {
		return [
			'processing log controller' => [ProcessingLogController::class, 'organisationService'],
			'processing log access' => [ProcessingLogAccess::class, 'organisationService'],
		];
	}//end callers()

	/**
	 * The caller's constructor takes the Kernel port.
	 *
	 * @param class-string $caller    The calling class.
	 * @param string       $parameter The constructor parameter.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testTheCallerTakesTheKernelPort(string $caller, string $parameter): void {
		$types = [];
		foreach ((new ReflectionMethod(objectOrMethod: $caller, method: '__construct'))->getParameters() as $candidate) {
			$type = $candidate->getType();
			if ($type instanceof ReflectionNamedType) {
				$types[$candidate->getName()] = $type->getName();
			}
		}

		$this->assertSame(expected: TenancyUserOrganisationsInterface::class, actual: $types[$parameter] ?? null);
	}//end testTheCallerTakesTheKernelPort()

	/**
	 * Core's map binds the port to the organisation service, which implements it.
	 *
	 * @return void
	 */
	public function testThePortIsBoundToTheOrganisationService(): void {
		$this->assertSame(
			expected: OrganisationService::class,
			actual: CoreServiceBindings::BINDINGS[TenancyUserOrganisationsInterface::class] ?? null
		);
		$this->assertTrue(condition: is_subclass_of(object_or_class: OrganisationService::class, class: TenancyUserOrganisationsInterface::class));
	}//end testThePortIsBoundToTheOrganisationService()

	/**
	 * The port takes no cache flag: a caller of the contract cannot bypass the cache.
	 *
	 * @return void
	 */
	public function testThePortTakesNoFlag(): void {
		$method = new ReflectionMethod(objectOrMethod: TenancyUserOrganisationsInterface::class, method: 'getUserOrganisations');

		$this->assertSame(expected: 0, actual: $method->getNumberOfParameters());
	}//end testThePortTakesNoFlag()
}//end class
