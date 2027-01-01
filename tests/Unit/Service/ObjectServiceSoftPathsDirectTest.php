<?php

/**
 * ObjectService's optional collaborators, its null-schema guards and its plain accessors.
 *
 * Content snippets are optional: a container that cannot give the finder means no snippets,
 * logged at debug; a container without the stemmed builder gives the substring builder. A
 * write that reaches validation or the declared-shape check without a schema is refused with
 * a structured 400, never a TypeError, and the shape check has nothing to say without one.
 * clearCurrents forgets the register, schema, schema reference and object of the last call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\WriteTarget;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Search\SnippetBuilder;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\ObjectService::class)]
#[UsesClass(WriteTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SnippetBuilder::class)]
final class ObjectServiceSoftPathsDirectTest extends TestCase {

	/**
	 * Debug lines logged, as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array}>
	 */
	private array $debug = [];

	/**
	 * An ObjectService with only the given properties set.
	 *
	 * @param array<string, mixed> $values Properties by name.
	 *
	 * @return ObjectService The service.
	 */
	private function service(array $values = []): ObjectService {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->debug[] = [$message, $context];
			}
		);
		$values['logger'] ??= $logger;

		$service = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
		foreach ($values as $name => $value) {
			(new ReflectionProperty(ObjectService::class, $name))->setValue($service, $value);
		}

		return $service;
	}//end service()

	/**
	 * Call a private method.
	 *
	 * @param ObjectService $service The service.
	 * @param string $method The method.
	 * @param mixed ...$args Its arguments, by name.
	 *
	 * @return mixed What it returns.
	 */
	private function call(ObjectService $service, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(ObjectService::class, $method))->invokeArgs($service, $args);
	}//end call()

	/**
	 * A container whose get() answers the given value, or throws it.
	 *
	 * @param mixed $answer The answer, or a Throwable.
	 *
	 * @return IAppContainer The container.
	 */
	private function container(mixed $answer): IAppContainer {
		$container = $this->createMock(IAppContainer::class);
		if ($answer instanceof \Throwable) {
			$container->method('get')->willThrowException($answer);
		} else {
			$container->method('get')->willReturn($answer);
		}

		return $container;
	}//end container()

	// ------------------------------------------------------------- snippets

	/**
	 * A container that cannot give the snippet finder means no snippets, logged at debug.
	 *
	 * @return void
	 */
	public function testNoSnippetFinderWhenTheContainerFails(): void {
		$service = $this->service(['container' => $this->container(new RuntimeException('not wired'))]);

		$this->assertNull($this->call($service, 'contentSnippetFinder'));
		$this->assertSame('[ObjectService] Content snippets unavailable', $this->debug[0][0]);
		$this->assertSame('not wired', $this->debug[0][1]['error']);
	}//end testNoSnippetFinderWhenTheContainerFails()

	/**
	 * Something else under the finder's id is not taken for it.
	 *
	 * @return void
	 */
	public function testNoSnippetFinderForAForeignEntry(): void {
		$service = $this->service(['container' => $this->container(new \stdClass())]);

		$this->assertNull($this->call($service, 'contentSnippetFinder'));
		$this->assertSame([], $this->debug);
	}//end testNoSnippetFinderForAForeignEntry()

	/**
	 * The container's snippet builder is used when it has one.
	 *
	 * @return void
	 */
	public function testTheContainersSnippetBuilderIsUsed(): void {
		$builder = new SnippetBuilder();
		$service = $this->service(['container' => $this->container($builder)]);

		$this->assertSame($builder, $this->call($service, 'snippetBuilder'));
	}//end testTheContainersSnippetBuilderIsUsed()

	/**
	 * Without one, or when the container fails, a substring builder is made.
	 *
	 * @return void
	 */
	public function testASubstringSnippetBuilderOtherwise(): void {
		foreach ([new RuntimeException('not wired'), new \stdClass()] as $answer) {
			$built = $this->call($this->service(['container' => $this->container($answer)]), 'snippetBuilder');
			$this->assertInstanceOf(SnippetBuilder::class, $built);
		}
	}//end testASubstringSnippetBuilderOtherwise()

	// ---------------------------------------------------------- null schema

	/**
	 * Validation without a schema is a structured refusal.
	 *
	 * @return void
	 */
	public function testValidationWithoutASchemaIsRefused(): void {
		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('Schema could not be resolved for this object; provide a valid register/schema.');

		$this->call($this->service(), 'validateObjectIfRequired', object: ['name' => 'x'], target: new WriteTarget(uuid: null));
	}//end testValidationWithoutASchemaIsRefused()

	/**
	 * The declared-shape check has nothing to say without a schema.
	 *
	 * @return void
	 */
	public function testDeclaredShapesWithoutASchemaPass(): void {
		$this->call($this->service(), 'enforceDeclaredShapes', object: ['name' => 'x']);

		$this->addToAssertionCount(1);
	}//end testDeclaredShapesWithoutASchemaPass()

	// ------------------------------------------------------------ accessors

	/**
	 * clearCurrents forgets the register, schema, schema reference and object.
	 *
	 * @return void
	 */
	public function testClearCurrentsForgetsTheLastCall(): void {
		$service = $this->service(
			[
				'currentRegister' => new Register(),
				'currentSchema' => new Schema(),
				'currentSchemaRef' => 'cases',
				'currentObject' => new ObjectEntity(),
			]
		);

		$service->clearCurrents();

		foreach (['currentRegister', 'currentSchema', 'currentSchemaRef', 'currentObject'] as $name) {
			$this->assertNull((new ReflectionProperty(ObjectService::class, $name))->getValue($service), $name);
		}
	}//end testClearCurrentsForgetsTheLastCall()

	/**
	 * The validate and permission handlers are handed out as wired.
	 *
	 * @return void
	 */
	public function testHandlerAccessors(): void {
		$validate = $this->createMock(ValidateObjectInterface::class);
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$service = $this->service(['validateHandler' => $validate, 'permissionHandler' => $permissions]);

		$this->assertSame($validate, $service->getValidateHandler());
		$this->assertSame($permissions, $service->getPermissionHandler());
	}//end testHandlerAccessors()
}//end class
