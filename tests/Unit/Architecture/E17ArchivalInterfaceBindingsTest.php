<?php

/**
 * The archival and e-Depot interfaces lane E17 added are bound and implemented.
 *
 * Each interface here was added next to a class that a lib file in another
 * component named directly. The outside caller now types against the
 * interface; the component's registrar aliases it to the same class, so every
 * caller still gets the one shared instance. A missing alias is a runtime 500
 * that no other unit test sees, so this test pins the binding and the
 * implementation.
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

use OCA\OpenRegister\Service\Archival\ArchivalNominationService;
use OCA\OpenRegister\Service\Archival\ArchivalNominationTriggerInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewReminderInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewService;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\Edepot\EdepotTransferAttemptInterface;
use OCA\OpenRegister\Service\Edepot\EdepotTransferService;
use OCA\OpenRegister\Service\Edepot\TransferListRunInterface;
use OCA\OpenRegister\Service\Edepot\TransferListService;
use OCA\OpenRegister\Service\Edepot\TransferRecordService;
use OCA\OpenRegister\Service\Edepot\TransferRecordStoreInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class E17ArchivalInterfaceBindingsTest extends TestCase {

	/**
	 * Interface => [the class it is bound to, the registrar that binds it].
	 *
	 * @var array<class-string, array{class-string, class-string}>
	 */
	private const BINDINGS = [
		ArchivalNominationTriggerInterface::class => [ArchivalNominationService::class, ComplianceServiceBindings::class],
		DestructionReviewReminderInterface::class => [DestructionReviewService::class, ComplianceServiceBindings::class],
		EdepotTransferAttemptInterface::class => [EdepotTransferService::class, ComplianceServiceBindings::class],
		TransferListRunInterface::class => [TransferListService::class, ComplianceServiceBindings::class],
		TransferRecordStoreInterface::class => [TransferRecordService::class, ComplianceServiceBindings::class],
	];

	/**
	 * One case per interface.
	 *
	 * @return array<string, array{class-string, class-string, class-string}>
	 */
	public static function bindings(): array {
		$cases = [];
		foreach (self::BINDINGS as $interface => [$class, $registrar]) {
			$cases[$interface] = [$interface, $class, $registrar];
		}

		return $cases;
	}//end bindings()

	/**
	 * The class implements the interface.
	 *
	 * @param class-string $interface The interface.
	 * @param class-string $class     The class it is bound to.
	 *
	 * @return void
	 */
	#[DataProvider('bindings')]
	public function testTheClassImplementsTheInterface(string $interface, string $class, string $registrar): void {
		$this->assertTrue(interface_exists($interface), $interface . ' exists');
		$this->assertTrue(is_subclass_of($class, $interface), $class . ' implements ' . $interface);
	}//end testTheClassImplementsTheInterface()

	/**
	 * The registrar binds the interface to the class.
	 *
	 * @param class-string $interface The interface.
	 * @param class-string $class     The class it is bound to.
	 * @param class-string $registrar The registrar of the class's component.
	 *
	 * @return void
	 */
	#[DataProvider('bindings')]
	public function testTheRegistrarBindsTheInterface(string $interface, string $class, string $registrar): void {
		$this->assertSame($class, \OCA\OpenRegister\Tests\Unit\BindingMapOf::of($registrar)[$interface] ?? null, $interface . ' is bound in ' . $registrar);
	}//end testTheRegistrarBindsTheInterface()
}//end class
