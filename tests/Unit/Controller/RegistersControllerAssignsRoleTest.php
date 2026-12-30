<?php

/**
 * RegistersController: whether an authorization block assigns a role.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\RegistersController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Controller\RegistersController::class)]
class RegistersControllerAssignsRoleTest extends TestCase {

	/**
	 * Blocks and whether they assign the editor role.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function blocks(): array {
		return [
			'an array with groups'   => [['roles' => ['editor' => ['redactie']]], true],
			'JSON text with groups'  => ['{"roles":{"editor":["redactie"]}}', true],
			'an empty group list'    => [['roles' => ['editor' => []]], false],
			'another role only'      => [['roles' => ['viewer' => ['iedereen']]], false],
			'text that is no JSON'   => ['not json', false],
			'no block'               => [null, false],
		];
	}//end blocks()

	/**
	 * A block assigns a role only when it names groups for it.
	 *
	 * @param mixed $block    The block.
	 * @param bool  $expected Whether it assigns the role.
	 *
	 * @return void
	 */
	#[DataProvider('blocks')]
	public function testAssignsRole(mixed $block, bool $expected): void {
		$this->assertSame($expected, (new ReflectionMethod(RegistersController::class, 'assignsRole'))->invoke(null, $block, 'editor'));
	}//end testAssignsRole()
}//end class
