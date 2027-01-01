<?php

/**
 * LinkedTypesRule: a linked type that is no text, and a registry the container cannot build.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema\LinkedTypesRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\Schema\LinkedTypesRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
class LinkedTypesRuleShapeTest extends TestCase {

	/**
	 * The server container before the test swapped it.
	 *
	 * @var object|null
	 */
	private ?object $originalServer = null;

	/**
	 * Keep the container to restore.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (class_exists(\OC_FakeServer::class) === false
			|| (new ReflectionProperty(\OC::class, 'server'))->getType()?->getName() !== \OC_FakeServer::class
		) {
			$this->markTestSkipped('Needs the pure-unit bootstrap (\OC::$server typed OC_FakeServer).');
		}

		$this->originalServer = \OC::$server;
	}//end setUp()

	/**
	 * Put the original container back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->originalServer !== null) {
			\OC::$server = $this->originalServer;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A linked type that is no text is refused.
	 *
	 * @return void
	 */
	public function testANonTextLinkedTypeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("All values in 'linkedTypes' must be strings");

		(new LinkedTypesRule())->validateLinkedTypesValue([7]);
	}//end testANonTextLinkedTypeIsRefused()

	/**
	 * A registry the container cannot build leaves the legacy types only.
	 *
	 * @return void
	 */
	public function testAThrowingContainerLeavesTheLegacyTypes(): void {
		\OC::$server = new class extends \OC_FakeServer {
			/**
			 * Refuse every service.
			 *
			 * @param string $id The service id.
			 *
			 * @return mixed Never.
			 */
			public function get(string $id): mixed {
				throw new RuntimeException('not bound');
			}//end get()
		};

		$this->assertSame(['mail'], (new LinkedTypesRule())->knownLinkedTypes(['mail', 'no-such-type']));
	}//end testAThrowingContainerLeavesTheLegacyTypes()
}//end class
