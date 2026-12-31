<?php

/**
 * ArchivalNominationService: an annotation that is not in graph mode has no graph final state.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\ArchivalNominationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Archival\ArchivalNominationService::class)]
class ArchivalNominationServiceGraphFinalTest extends TestCase {

	/**
	 * Without a graph block, or with one that is no object, there is no graph final state.
	 *
	 * @return void
	 */
	public function testNoGraphBlockIsNoGraphFinal(): void {
		$service    = (new ReflectionClass(ArchivalNominationService::class))->newInstanceWithoutConstructor();
		$graphFinal = new ReflectionMethod(ArchivalNominationService::class, 'graphFinal');

		$this->assertNull($graphFinal->invoke($service, ['finalStates' => ['closed']]));
		$this->assertNull($graphFinal->invoke($service, ['graph' => 'case']));
	}//end testNoGraphBlockIsNoGraphFinal()
}//end class
