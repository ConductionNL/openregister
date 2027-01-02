<?php

/**
 * Every factory of the object source registrar hands each constructor argument the service it names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Golden record: per registered service, the container ids its factory asks for, in order,
 * and which of them lands in each constructor parameter.
 *
 * Set OR_GOLDEN_RECORD=1 to rewrite the fixture.
 */
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\FederatedObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\CalDavVtodoObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\UserDirectoryObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\GroupObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationProjectionParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationSourceAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationSourceContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationWrites::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\ContactsObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\CalendarEventObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\FilesObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DeckObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\TalkObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\TablesUuidDeriver::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\TablesTableReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\TablesColumnMapper::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\TablesSchemaSyncService::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\TablesObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\DbalConnectionFactory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\SqlTypeMapper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\IntrospectionTools::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkSessionRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalAggregator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\ObjectSourceWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OptionalAppBridge::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationActingUser::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\TablesProviderParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\CommentNoteObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationPublication::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalReadGuards::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
class ObjectSourceRegistrarWiringGoldenTest extends TestCase {

	private const FIXTURE = __DIR__ . '/fixtures/object-source-registrar-wiring.json';

	/**
	 * The wiring of every factory matches the recorded golden.
	 *
	 * @return void
	 */
	public function testEveryFactoryWiresTheRecordedServices(): void {
		$context = new RecordingRegistrationContext();
		ObjectSourceRegistrar::register(context: $context);

		$actual = [];
		foreach ($context->factories as $name => $factory) {
			$actual[$name] = $this->wiringOf(factory: $factory);
		}

		if (getenv('OR_GOLDEN_RECORD') === '1') {
			file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
		}

		$expected = json_decode((string) file_get_contents(self::FIXTURE), true);
		$this->assertSame($expected, $actual);
	}//end testEveryFactoryWiresTheRecordedServices()

	/**
	 * Build one service with a fresh container and record what it asked for and where each answer went.
	 *
	 * @param callable $factory The registered factory.
	 *
	 * @return array{asked: list<string>, params: array<string, string>}
	 */
	private function wiringOf(callable $factory): array {
		$asked     = [];
		$byObject  = [];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$asked, &$byObject) {
				$asked[] = $id;
				$double  = $this->doubleFor(id: $id);
				$byObject[spl_object_id($double)] = $id;
				return $double;
			}
		);
		$byObject[spl_object_id($container)] = '(container)';

		$service = $factory($container);
		$params  = [];
		$class   = new ReflectionClass(objectOrClass: $service);
		foreach (($class->getConstructor()?->getParameters() ?? []) as $param) {
			$name = $param->getName();
			if ($class->hasProperty($name) === false) {
				$params[$name] = '(no property)';
				continue;
			}

			$value         = $class->getProperty($name)->getValue($service);
			$params[$name] = '(scalar)';
			if (is_object($value) === true) {
				$params[$name] = $byObject[spl_object_id($value)] ?? '(other)';
			}
		}

		return ['asked' => $asked, 'params' => $params];
	}//end wiringOf()

	/**
	 * A distinct test double for a service id; a final class is created without its constructor.
	 *
	 * @param string $id The service id.
	 *
	 * @return object
	 */
	private function doubleFor(string $id): object {
		$class = new ReflectionClass(objectOrClass: $id);
		if ($class->isFinal() === true) {
			return $this->finalWithDoubles(class: $class);
		}

		return $this->createMock($id);
	}//end doubleFor()

	/**
	 * A final class built over test doubles of its constructor parameters.
	 *
	 * @param ReflectionClass $class The final class.
	 *
	 * @return object
	 */
	private function finalWithDoubles(ReflectionClass $class): object {
		$args = [];
		foreach (($class->getConstructor()?->getParameters() ?? []) as $param) {
			$type   = new ReflectionClass(objectOrClass: (string) $param->getType()?->getName());
			$args[] = ($type->isFinal() === true) ? $this->finalWithDoubles(class: $type) : $this->createMock($type->getName());
		}

		return $class->newInstanceArgs($args);
	}//end finalWithDoubles()
}//end class
