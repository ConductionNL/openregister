<?php

declare(strict_types=1);

/**
 * PrincipalResolverRegistry callers depend on its interface
 *
 * The flow user-task and task-authorisation classes reach the principal
 * resolver registry through PrincipalResolverRegistryInterface, so the
 * concrete class is named only by its binding and by the event apps
 * contribute resolvers through (openregister#16979). This
 * test pins that: it fails when a caller is typed against the concrete class
 * again, or when the interface stops declaring a method those callers use.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Principal
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Principal;

use OCA\OpenRegister\Service\Flow\FlowRunAssignee;
use OCA\OpenRegister\Service\Flow\Nodes\UserTaskConfigForm;
use OCA\OpenRegister\Service\Flow\Nodes\UserTaskHooks;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistry;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistryInterface;
use OCA\OpenRegister\Service\Task\Authorization\TaskAssigneeMatch;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Every caller of the principal resolver registry types its interface.
 */
#[CoversNothing]
class PrincipalResolverRegistryCallersTest extends TestCase {

	/**
	 * The callers and the constructor parameter that holds the registry.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function callers(): array {
		return [
			'flow run assignee'     => [FlowRunAssignee::class, 'principals'],
			'user task hooks'       => [UserTaskHooks::class, 'principals'],
			'user task config form' => [UserTaskConfigForm::class, 'principals'],
			'task authorization'    => [TaskAuthorizationService::class, 'principals'],
			'task assignee match'   => [TaskAssigneeMatch::class, 'principals'],
		];
	}//end callers()

	/**
	 * The constructor parameter is typed against the interface, not the class.
	 *
	 * @param class-string $caller    The class that uses the registry.
	 * @param string       $parameter The constructor parameter holding it.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testCallerTypesTheInterface(string $caller, string $parameter): void {
		$constructor = (new ReflectionClass($caller))->getConstructor();
		$this->assertNotNull($constructor, $caller.' has no constructor.');

		$found = null;
		foreach ($constructor->getParameters() as $candidate) {
			if ($candidate->getName() === $parameter) {
				$found = $candidate;
			}
		}

		$this->assertNotNull($found, $caller.' has no constructor parameter $'.$parameter.'.');
		$type = $found->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(PrincipalResolverRegistryInterface::class, $type->getName());
	}//end testCallerTypesTheInterface()

	/**
	 * The interface declares every method the callers invoke, and the class implements it.
	 *
	 * @return void
	 */
	public function testInterfaceDeclaresWhatCallersUse(): void {
		$interface = new ReflectionClass(PrincipalResolverRegistryInterface::class);
		foreach (['types', 'has', 'resolve', 'resolveAll', 'exists'] as $method) {
			$this->assertTrue($interface->hasMethod($method), 'The interface lacks '.$method.'().');
		}

		$this->assertTrue(is_subclass_of(PrincipalResolverRegistry::class, PrincipalResolverRegistryInterface::class));
	}//end testInterfaceDeclaresWhatCallersUse()
}//end class
