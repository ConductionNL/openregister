<?php

/**
 * RegisterMappingFunctionsEvent: functions apps register for mapping templates, and the allowlist of names it yields.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Service\MappingServiceInterface;
use OCA\OpenRegister\Service\RegisterMappingFunctionsEvent;
use OCA\OpenRegister\Twig\MappingRuntime;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\TwigFunction;

#[CoversClass(\OCA\OpenRegister\Service\RegisterMappingFunctionsEvent::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingRuntime::class)]
class RegisterMappingFunctionsEventTest extends TestCase {

	public function testANewEventOffersNoFunctions(): void {
		$event = new RegisterMappingFunctionsEvent();

		$this->assertSame([], $event->getFunctions());
		$this->assertSame([], $event->getAllowedNames());
	}

	public function testRegisteredFunctionsAreKeptInOrderAndTheirNamesAllowed(): void {
		$event = new RegisterMappingFunctionsEvent();
		$upper = new TwigFunction('or_upper', 'strtoupper');
		$lower = new TwigFunction('or_lower', 'strtolower');
		$event->registerFunction($upper);
		$event->registerFunction($lower);

		$this->assertSame([$upper, $lower], $event->getFunctions());
		$this->assertSame(['or_upper', 'or_lower'], $event->getAllowedNames());
	}

	public function testTheOwnerIsReadFromTheCallableNamespace(): void {
		$event = new RegisterMappingFunctionsEvent();
		$runtime = new MappingRuntime($this->createMock(MappingServiceInterface::class), $this->createMock(MappingMapperInterface::class));
		$event->registerFunction(new TwigFunction('fromClass', [$runtime, 'createSlug']));
		$event->registerFunction(new TwigFunction('fromString', 'OCA\\Integriq\\Twig\\Thing::make'));
		$event->registerFunction(new TwigFunction('plain', 'strtoupper'));
		$event->registerFunction(new TwigFunction('named', 'strtolower'), 'someapp');

		$this->assertSame(
			['fromClass' => 'openregister', 'fromString' => 'integriq', 'plain' => 'unknown', 'named' => 'someapp'],
			$event->getOwners()
		);
	}

	public function testASecondRegistrationOfANameIsRefusedAndRecorded(): void {
		$event  = new RegisterMappingFunctionsEvent(['max']);
		$first  = new TwigFunction('textChunks', 'strtoupper');
		$second = new TwigFunction('textChunks', 'strtolower');

		$this->assertTrue($event->registerFunction($first, 'integriq'));
		$this->assertFalse($event->registerFunction($second, 'otherapp'));
		$this->assertFalse($event->registerFunction(new TwigFunction('max', 'max'), 'otherapp'));
		$this->assertFalse($event->registerFunction(new TwigFunction('textChunks', 'trim'), 'third'));

		$this->assertSame([$first], $event->getFunctions());
		$this->assertSame(['textChunks'], $event->getAllowedNames());
		$this->assertSame(
			['textChunks' => ['integriq', 'otherapp', 'third'], 'max' => ['openregister', 'otherapp']],
			$event->getClashes()
		);
		$this->assertSame('openregister', $event->getOwners()['max']);
	}
}
