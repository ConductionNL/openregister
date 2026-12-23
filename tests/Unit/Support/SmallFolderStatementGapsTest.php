<?php

/**
 * Small-folder branches no other test executes: a filter value that is not a
 * boolean, a class whose autoloader throws, a find target built from contract
 * objects, and the ContextChat container bindings.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCA\OpenRegister\ContextChat\ContentProviderRegistrationListener;
use OCA\OpenRegister\ContextChat\ContextChatRegistrar;
use OCA\OpenRegister\Contract\ObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectFindTarget;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Db\MagicMapper\ComparableFilterValue;
use OCA\OpenRegister\Support\FleetApp\FleetAppProbe;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A contract register some other app built, read by its id.
 */
interface SmallFolderIdentifiedRegister extends RegisterInterface {
	public function getId(): ?int;
}//end interface

/**
 * A contract schema some other app built, read by its id.
 */
interface SmallFolderIdentifiedSchema extends SchemaInterface {
	public function getId(): ?int;
}//end interface

final class SmallFolderStatementGapsTest extends TestCase {

	public function testANonBooleanValueOnANonBooleanPropertyIsReturnedAsItCame(): void {
		self::assertSame('open', (new ComparableFilterValue())->of(value: 'open', propertyType: 'string'));
		self::assertSame(5, (new ComparableFilterValue())->of(value: 5, propertyType: 'integer'));
		self::assertNull((new ComparableFilterValue())->of(value: null, propertyType: 'string'));
	}//end testANonBooleanValueOnANonBooleanPropertyIsReturnedAsItCame()

	public function testANumberOnABooleanPropertyIsReturnedAsItCame(): void {
		self::assertSame(1, (new ComparableFilterValue())->of(value: 1, propertyType: 'boolean'));
		self::assertSame(0.5, (new ComparableFilterValue())->of(value: 0.5, propertyType: 'boolean'));
		// The two forms beside it, so the passthrough is not the only rule left standing.
		self::assertSame('0', (new ComparableFilterValue())->of(value: false, propertyType: 'boolean'));
		self::assertSame('1', (new ComparableFilterValue())->of(value: 'TRUE', propertyType: 'boolean'));
	}//end testANumberOnABooleanPropertyIsReturnedAsItCame()

	public function testAnAutoloaderThatThrowsSendsTheProbeToTheNextSpelling(): void {
		$newest = 'OCA\\Keepiq\\Service\\FleetAppProbeThrowingProbe';
		$loader = static function (string $className) use ($newest): void {
			if ($className === $newest) {
				throw new RuntimeException('broken autoloader entry');
			}
		};
		spl_autoload_register($loader, true, true);

		try {
			self::assertSame(
				'OCA\\Doriath\\Service\\FleetAppProbeThrowingProbe',
				FleetAppProbe::resolveClass(canonical: 'keepiq', relativeClass: 'Service\\FleetAppProbeThrowingProbe')
			);
		} finally {
			spl_autoload_unregister($loader);
		}
	}//end testAnAutoloaderThatThrowsSendsTheProbeToTheNextSpelling()

	public function testAContractRegisterAndSchemaThisAppDidNotBuildArePassedByTheirIds(): void {
		$register = $this->createMock(SmallFolderIdentifiedRegister::class);
		$register->method('getId')->willReturn(7);
		$schema = $this->createMock(SmallFolderIdentifiedSchema::class);
		$schema->method('getId')->willReturn(19);

		$target = ObjectFindTarget::fromFindOptions(new ObjectFindOptions(register: $register, schema: $schema));

		self::assertSame(7, $target->register);
		self::assertSame(19, $target->schema);
	}//end testAContractRegisterAndSchemaThisAppDidNotBuildArePassedByTheirIds()

	public function testThisAppsOwnRegisterAndSchemaArePassedAsThemselves(): void {
		$register = new Register();
		$schema = new Schema();

		$target = ObjectFindTarget::fromFindOptions(new ObjectFindOptions(register: $register, schema: $schema));

		self::assertSame($register, $target->register);
		self::assertSame($schema, $target->schema);
	}//end testThisAppsOwnRegisterAndSchemaArePassedAsThemselves()

	public function testContextChatRegistersEachBindingAsAServiceAlias(): void {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		ContextChatRegistrar::register($context);

		self::assertSame(ContextChatRegistrar::BINDINGS, $aliases);
		self::assertNotSame([], $aliases);
	}//end testContextChatRegistersEachBindingAsAServiceAlias()

	public function testContextChatRegistersItsOwnProviderListener(): void {
		$listeners = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$listeners): void {
				$listeners[] = [$event, $listener];
			}
		);

		ContextChatRegistrar::register($context);

		self::assertSame([['OCP\\ContextChat\\Events\\ContentProviderRegisterEvent', ContentProviderRegistrationListener::class]], $listeners);
	}//end testContextChatRegistersItsOwnProviderListener()
}//end class

namespace OCA\Doriath\Service;

/**
 * Fixture: the retired spelling, loadable when the newest one's autoloader throws.
 */
class FleetAppProbeThrowingProbe {
}//end class
