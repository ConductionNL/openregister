<?php

/**
 * EntityRecognitionBackendsPortTest: the entity recognition reads file settings through Core's port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TextExtraction;

use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AnonymisationInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * EntityRecognitionBackends takes FileSettingsReaderInterface; the settings service still fits it.
 */
class EntityRecognitionBackendsPortTest extends TestCase {

	public function testTheBackendsTypeAgainstThePort(): void {
		$parameter = (new ReflectionMethod(EntityRecognitionBackends::class, '__construct'))->getParameters()[0];

		$this->assertSame('settingsService', $parameter->getName());
		$this->assertSame(FileSettingsReaderInterface::class, (string)$parameter->getType());
	}//end testTheBackendsTypeAgainstThePort()

	public function testTheSettingsServiceStillFits(): void {
		$this->assertTrue(is_subclass_of(SettingsServiceInterface::class, FileSettingsReaderInterface::class));

		$reader = $this->createMock(FileSettingsReaderInterface::class);
		$reader->method('getOpenAnonymiserPassword')->willReturn('secret');
		$backends = new EntityRecognitionBackends(settingsService: $reader, anonymiser: $this->createMock(AnonymisationInterface::class));

		$this->assertSame('secret', $backends->settingsService->getOpenAnonymiserPassword());
	}//end testTheSettingsServiceStillFits()
}//end class
