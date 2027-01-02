<?php

/**
 * OptionalValueStepsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Kernel\Contracts\Core\DerivedTranslationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpiryRequestInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SourceLanguagesInterface;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use OCA\OpenRegister\Service\Object\SaveObject\OptionalValueSteps;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers;
use OCA\OpenRegister\Service\Object\TranslationHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The optional steps keep what they were given, and the value handlers expose
 * them under the names the save reads.
 */
#[CoversClass(OptionalValueSteps::class)]
#[CoversClass(SaveObjectValueHandlers::class)]
final class OptionalValueStepsTest extends TestCase {

	/**
	 * Build the value handlers with the given optional steps.
	 *
	 * @param OptionalValueSteps|null $optional The optional steps, or none.
	 *
	 * @return SaveObjectValueHandlers
	 */
	private function handlers(?OptionalValueSteps $optional): SaveObjectValueHandlers {
		return new SaveObjectValueHandlers(
			translationHandler: $this->createMock(TranslationHandlerInterface::class),
			sourceLanguages: $this->createMock(SourceLanguagesInterface::class),
			translationStatus: $this->createMock(DerivedTranslationsInterface::class),
			optional: $optional
		);
	}//end handlers()

	/**
	 * Both steps come back as the same instances, on the value and on the handlers.
	 *
	 * @return void
	 */
	public function testHandlersExposeTheStepsTheyWereGiven(): void {
		$encryption = $this->createMock(FieldEncryptionHandler::class);
		$expiry     = $this->createMock(ExpiryRequestInterface::class);

		$steps    = new OptionalValueSteps(fieldEncryption: $encryption, expiry: $expiry);
		$handlers = $this->handlers($steps);

		$this->assertSame($encryption, $steps->fieldEncryption);
		$this->assertSame($expiry, $steps->expiry);
		$this->assertSame($encryption, $handlers->fieldEncryption);
		$this->assertSame($expiry, $handlers->expiry);
	}//end testHandlersExposeTheStepsTheyWereGiven()

	/**
	 * Without optional steps, the handlers have neither encryption nor an expiry stamp.
	 *
	 * @return void
	 */
	public function testHandlersWithoutStepsHaveNeither(): void {
		$handlers = $this->handlers(null);

		$this->assertNull($handlers->fieldEncryption);
		$this->assertNull($handlers->expiry);
	}//end testHandlersWithoutStepsHaveNeither()
}//end class
