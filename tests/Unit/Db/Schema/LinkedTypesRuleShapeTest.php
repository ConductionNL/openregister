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
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\LinkedTypesRule;
use OCA\OpenRegister\Kernel\Contracts\Core\IntegrationIdIndexInterface;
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

	/**
	 * Serve a registry that lists only the given integration ids.
	 *
	 * @param array<int, string> $ids The ids the registry lists.
	 *
	 * @return void
	 */
	private function registryListing(array $ids): void {
		$index = new class ($ids) implements IntegrationIdIndexInterface {

			/**
			 * Hold the ids.
			 *
			 * @param array<int, string> $ids The ids the registry lists.
			 */
			public function __construct(private array $ids) {
			}//end __construct()

			/**
			 * The registered ids.
			 *
			 * @return array<int, string> The ids.
			 */
			public function listIds(): array {
				return $this->ids;
			}//end listIds()

			/**
			 * Whether an id is registered.
			 *
			 * @param string $id The id.
			 *
			 * @return bool
			 */
			public function isValidIntegrationId(string $id): bool {
				return in_array($id, $this->ids, true);
			}//end isValidIntegrationId()
		};

		\OC::$server = new class ($index) extends \OC_FakeServer {

			/**
			 * Hold the registry.
			 *
			 * @param IntegrationIdIndexInterface $index The registry.
			 */
			public function __construct(private IntegrationIdIndexInterface $index) {
			}//end __construct()

			/**
			 * Serve the registry for its own id.
			 *
			 * @param string $id The service id.
			 *
			 * @return mixed The registry.
			 */
			public function get(string $id): mixed {
				return $this->index;
			}//end get()
		};
	}//end registryListing()

	/**
	 * An id the registry lists is a valid linked type without being in the legacy list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#scenario-schema-validator-accepts-any-registered-integration-id
	 */
	public function testARegisteredIntegrationIdIsAccepted(): void {
		$this->registryListing(['forms']);

		(new LinkedTypesRule())->validateLinkedTypesValue(['forms']);
		$this->assertSame(['forms', 'mail'], (new LinkedTypesRule())->knownLinkedTypes(['forms', 'mail', 'no-such-type']));
		$this->assertFalse(defined(Schema::class . '::VALID_LINKED_TYPES'), 'the deprecated constant is gone, so it cannot be consulted');
	}//end testARegisteredIntegrationIdIsAccepted()

	/**
	 * The same id is refused while the registry does not list it, and the error names the registered ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#scenario-schema-validator-accepts-any-registered-integration-id
	 */
	public function testAnIdTheRegistryDoesNotListIsRefused(): void {
		$this->registryListing(['calendar-feed']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageMatches("/Invalid linked type 'forms'\\. Valid values: .*calendar-feed/");

		(new LinkedTypesRule())->validateLinkedTypesValue(['forms']);
	}//end testAnIdTheRegistryDoesNotListIsRefused()
}//end class
