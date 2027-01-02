<?php

/**
 * PropertyWriteOnlyRules: write-only properties and paths are left out of what is read,
 * and a value the writer omits is kept from the stored object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\PropertyWriteOnlyRules;
use OCA\OpenRegister\Service\Rbac\OmittedWriteOnly;
use OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[UsesClass(\OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\OmittedWriteOnly::class)]
#[CoversClass(\OCA\OpenRegister\Service\PropertyWriteOnlyRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class PropertyWriteOnlyRulesTest extends TestCase {

	/**
	 * A schema with the given write-only properties and write-only paths.
	 *
	 * @param list<string> $properties Top-level properties marked writeOnly.
	 * @param list<string> $paths      Nested write-only paths.
	 *
	 * @return Schema
	 */
	private static function schema(array $properties, array $paths=[]): Schema {
		$schema = new Schema();
		$declared = ['name' => ['type' => 'string'], 'contact' => ['type' => 'object']];
		foreach ($properties as $property) {
			$declared[$property] = ['type' => 'string', 'writeOnly' => true];
		}

		$schema->setProperties($declared);
		$schema->setConfiguration([Schema::WRITEONLY_PATHS_ANNOTATION => $paths]);

		return $schema;
	}//end schema()

	/**
	 * The rules over a real path walker, logging to the given logger.
	 *
	 * @param LoggerInterface|null $logger The logger; a null logger when none.
	 *
	 * @return PropertyWriteOnlyRules
	 */
	private static function rules(?LoggerInterface $logger=null): PropertyWriteOnlyRules {
		return new PropertyWriteOnlyRules(new WriteOnlyPathWalker(new NullLogger()), $logger ?? new NullLogger());
	}//end rules()

	/**
	 * A schema without write-only properties or paths leaves the object as it is.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutWriteOnlyRulesIsReturnedAsItIs(): void {
		$object = ['name' => 'Zaak', 'contact' => ['email' => 'a@example.nl'], 'contact.email' => 'a@example.nl'];

		$this->assertSame($object, self::rules()->strip(self::schema([]), $object));
	}//end testAnObjectWithoutWriteOnlyRulesIsReturnedAsItIs()

	/**
	 * A write-only property is left out, with a debug line naming it; a missing one is not logged.
	 *
	 * @return void
	 */
	public function testAWriteOnlyPropertyIsLeftOutAndLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with($this->anything(), $this->callback(static fn (array $context): bool => $context['property'] === 'password'));

		$stripped = self::rules($logger)->strip(self::schema(['password', 'pin']), ['name' => 'Zaak', 'password' => 'geheim']);

		$this->assertSame(['name' => 'Zaak'], $stripped);
	}//end testAWriteOnlyPropertyIsLeftOutAndLogged()

	/**
	 * A nested write-only path is left out, and so are flat keys under a write-only root.
	 *
	 * @return void
	 */
	public function testANestedPathAndFlatKeysUnderItAreLeftOut(): void {
		$object = [
			'name' => 'Zaak',
			'contact' => ['email' => 'a@example.nl', 'phone' => '0612345678'],
			'contact.phone' => '0612345678',
			'contact.email' => 'a@example.nl',
			'password.hint' => 'cat',
		];

		$stripped = self::rules()->strip(self::schema(['password'], ['contact.phone']), $object);

		$this->assertSame(['name' => 'Zaak', 'contact' => ['email' => 'a@example.nl'], 'contact.email' => 'a@example.nl'], $stripped);
	}//end testANestedPathAndFlatKeysUnderItAreLeftOut()

	/**
	 * The omitted paths are the declared write-only properties and paths the incoming object does not carry.
	 *
	 * @return void
	 */
	public function testOmittedPathsAreTheDeclaredOnesTheWriterLeftOut(): void {
		$schema = self::schema(['password', 'pin'], ['contact.phone', 'contact.email']);
		$incoming = ['pin' => '1234', 'contact' => ['email' => 'b@example.nl']];

		$this->assertSame(['password', 'contact.phone'], self::rules()->omittedPaths($schema, $incoming));
		$this->assertSame([], self::rules()->omittedPaths(self::schema([]), $incoming));
	}//end testOmittedPathsAreTheDeclaredOnesTheWriterLeftOut()

	/**
	 * A value the writer omitted is restored from the stored object; one the stored object lacks stays absent.
	 *
	 * @return void
	 */
	public function testAnOmittedValueIsKeptFromTheStoredObject(): void {
		$stored = ['password' => 'oud', 'contact' => ['phone' => '0612345678']];
		$omitted = new OmittedWriteOnly(stored: $stored, paths: ['password', 'contact.phone', 'pin']);

		$restored = self::rules()->restore(['name' => 'Zaak', 'contact' => ['email' => 'b@example.nl']], $omitted);

		$this->assertSame('oud', $restored['password']);
		$this->assertSame(['email' => 'b@example.nl', 'phone' => '0612345678'], $restored['contact']);
		$this->assertArrayNotHasKey('pin', $restored);
	}//end testAnOmittedValueIsKeptFromTheStoredObject()
}//end class
