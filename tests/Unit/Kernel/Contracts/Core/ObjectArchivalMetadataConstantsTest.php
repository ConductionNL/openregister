<?php

/**
 * ObjectArchivalMetadataInterface: the default archival status is the literal the archival metadata service uses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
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

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectArchivalMetadataInterface;
use OCA\OpenRegister\Service\TmloService;
use OCA\OpenRegister\Kernel\Contracts\Core\TmloServiceInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The port's constant is a literal, equal to today's value of the service constant, and the service answers the port.
 */
#[CoversNothing]
final class ObjectArchivalMetadataConstantsTest extends TestCase {

	/**
	 * The port's active status is the literal "actief".
	 *
	 * @return void
	 */
	public function testTheActiveStatusIsTheLiteral(): void {
		$this->assertSame(expected: 'actief', actual: ObjectArchivalMetadataInterface::STATUS_ACTIVE);
	}//end testTheActiveStatusIsTheLiteral()

	/**
	 * The port's active status equals the archival metadata service's own constant.
	 *
	 * @return void
	 */
	public function testTheActiveStatusEqualsTheServiceConstant(): void {
		$this->assertSame(expected: TmloServiceInterface::ARCHIEFSTATUS_ACTIEF, actual: ObjectArchivalMetadataInterface::STATUS_ACTIVE);
		$this->assertSame(expected: TmloService::ARCHIEFSTATUS_ACTIEF, actual: TmloService::STATUS_ACTIVE);
	}//end testTheActiveStatusEqualsTheServiceConstant()

	/**
	 * The service interface extends the port, so a TmloServiceInterface answers the save path's questions.
	 *
	 * @return void
	 */
	public function testTheServiceInterfaceExtendsThePort(): void {
		$this->assertTrue(condition: is_subclass_of(object_or_class: TmloServiceInterface::class, class: ObjectArchivalMetadataInterface::class));
		$this->assertTrue(condition: is_subclass_of(object_or_class: TmloService::class, class: ObjectArchivalMetadataInterface::class));
	}//end testTheServiceInterfaceExtendsThePort()
}//end class
