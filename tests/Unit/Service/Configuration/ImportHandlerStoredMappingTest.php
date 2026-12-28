<?php
/**
 * ImportHandlerStoredMappingTest: the import narrows what the mapping store returns to a Mapping.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use UnexpectedValueException;

/**
 * The mapping store returns an Entity; the import keeps only a Mapping.
 */
class ImportHandlerStoredMappingTest extends TestCase {

	/**
	 * A Mapping comes back as the same object.
	 *
	 * @return void
	 */
	public function testAMappingIsReturnedAsItIs(): void {
		$mapping = new Mapping();
		$mapping->setSlug('kept');

		$this->assertSame(expected: $mapping, actual: $this->storedMapping()->invoke(null, $mapping));
	}//end testAMappingIsReturnedAsItIs()

	/**
	 * Any other entity is refused, naming its class.
	 *
	 * @return void
	 */
	public function testAnotherEntityIsRefused(): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: Register::class);

		$this->storedMapping()->invoke(null, new Register());
	}//end testAnotherEntityIsRefused()

	/**
	 * The private narrowing method.
	 *
	 * @return ReflectionMethod The method.
	 */
	private function storedMapping(): ReflectionMethod {
		return new ReflectionMethod(objectOrMethod: ImportHandler::class, method: 'storedMapping');
	}//end storedMapping()
}//end class
