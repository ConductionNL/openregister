<?php

declare(strict_types=1);

/**
 * AccessScope: the four combinations of RBAC and multitenancy, and the contracts that take it.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value;

use OCA\OpenRegister\Kernel\Contracts\Objects\BulkObjectsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectFinderInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectListingInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectPagedSearchInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectPatchDeleteInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectRelationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectRenderingInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectSearchInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\AccessScope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Tests for AccessScope.
 */
class AccessScopeTest extends TestCase {

	/**
	 * Each scope and the [rbac, multitenancy] pair it stands for.
	 *
	 * @return array<string, array{0: AccessScope, 1: bool, 2: bool}>
	 */
	public static function scopes(): array {
		return [
			'caller'       => [AccessScope::Caller, true, true],
			'skip rbac'    => [AccessScope::SkipRbac, false, true],
			'skip tenancy' => [AccessScope::SkipTenancy, true, false],
			'system'       => [AccessScope::System, false, false],
		];
	}//end scopes()

	/**
	 * A scope answers which checks apply.
	 *
	 * @param AccessScope $scope        The scope.
	 * @param bool        $rbac         Whether RBAC applies.
	 * @param bool        $multitenancy Whether multitenancy applies.
	 *
	 * @return void
	 */
	#[DataProvider('scopes')]
	public function testAScopeSaysWhichChecksApply(AccessScope $scope, bool $rbac, bool $multitenancy): void {
		$this->assertSame($rbac, $scope->appliesRbac());
		$this->assertSame($multitenancy, $scope->appliesMultitenancy());
	}//end testAScopeSaysWhichChecksApply()

	/**
	 * Every object contract method that takes the flag pair also takes a trailing optional scope.
	 *
	 * @return void
	 */
	public function testEveryObjectContractWithTheFlagsTakesAScope(): void {
		$interfaces = [
			BulkObjectsInterface::class,
			ObjectFinderInterface::class,
			ObjectListingInterface::class,
			ObjectPagedSearchInterface::class,
			ObjectPatchDeleteInterface::class,
			ObjectRelationsInterface::class,
			ObjectRenderingInterface::class,
			ObjectSearchInterface::class,
			ObjectWriterInterface::class,
		];
		$checked    = 0;
		foreach ($interfaces as $interface) {
			foreach ((new ReflectionClass($interface))->getMethods() as $method) {
				$names = array_map(static fn ($param) => $param->getName(), $method->getParameters());
				if (in_array('_rbac', $names, true) === false) {
					continue;
				}

				$params = $method->getParameters();
				$last   = end($params);
				$label  = $interface.'::'.$method->getName();
				$this->assertSame('scope', $last->getName(), $label.' has no trailing $scope');
				$type = $last->getType();
				$this->assertInstanceOf(ReflectionNamedType::class, $type, $label);
				$this->assertSame(AccessScope::class, $type->getName(), $label);
				$this->assertTrue($type->allowsNull(), $label);
				$this->assertNull($last->getDefaultValue(), $label);
				$checked++;
			}
		}

		$this->assertSame(19, $checked);
	}//end testEveryObjectContractWithTheFlagsTakesAScope()
}//end class
