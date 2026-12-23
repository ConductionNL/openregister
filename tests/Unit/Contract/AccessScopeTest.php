<?php

declare(strict_types=1);

/**
 * AccessScope: the four combinations of RBAC and multitenancy, and the scoped object contracts.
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

namespace OCA\OpenRegister\Tests\Unit\Contract;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\BulkObjectsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectFinderInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectListingInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectPagedSearchInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectPatchDeleteInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectRelationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectRenderingInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectSearchInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ScopedObjectOperationsInterface;
use OCA\OpenRegister\Contract\AccessScope;
use OCA\OpenRegister\Contract\ObjectScopingInterface as PublishedObjectScopingInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\ScopedObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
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
	 * Every object contract method that takes the flag pair has a scoped twin without flags.
	 *
	 * The twin keeps the other parameters, in order, so a call site moves by
	 * dropping the two flags and prefixing withScope().
	 *
	 * @return void
	 */
	public function testEveryObjectContractWithTheFlagsHasAScopedTwin(): void {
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
		$flags      = ['_rbac', '_multitenancy', '_retentionSweep'];
		$scoped     = new ReflectionClass(ScopedObjectOperationsInterface::class);
		$checked    = 0;
		foreach ($interfaces as $interface) {
			foreach ((new ReflectionClass($interface))->getMethods() as $method) {
				$names = array_map(static fn ($param) => $param->getName(), $method->getParameters());
				if (in_array('_rbac', $names, true) === false) {
					continue;
				}

				$label = $interface.'::'.$method->getName();
				$this->assertTrue($scoped->hasMethod($method->getName()), $label.' has no scoped twin');
				$twin = array_map(static fn ($param) => $param->getName(), $scoped->getMethod($method->getName())->getParameters());
				$this->assertSame(array_values(array_diff($names, $flags)), $twin, $label);
				$checked++;
			}
		}

		$this->assertSame(19, $checked);
	}//end testEveryObjectContractWithTheFlagsHasAScopedTwin()

	/**
	 * The object operations hand out the scoped twin.
	 *
	 * @return void
	 */
	public function testTheObjectOperationsHandOutTheScopedTwin(): void {
		$method = new ReflectionMethod(ObjectOperationsInterface::class, 'withScope');
		$type   = $method->getReturnType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(ScopedObjectOperationsInterface::class, $type->getName());
		$param = $method->getParameters()[0]->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $param);
		$this->assertSame(AccessScope::class, $param->getName());
	}//end testTheObjectOperationsHandOutTheScopedTwin()
	/**
	 * Every flagged call of the published contract has a scoped twin on the published scoped contract.
	 *
	 * A consuming app types against {@see ObjectServiceInterface}, so its call
	 * sites move only when the published side has the twin too.
	 *
	 * @return void
	 */
	public function testEveryFlaggedPublishedCallHasAPublishedScopedTwin(): void {
		$flags   = ['_rbac', '_multitenancy', '_retentionSweep'];
		$scoped  = new ReflectionClass(ScopedObjectServiceInterface::class);
		$checked = 0;
		foreach ((new ReflectionClass(ObjectServiceInterface::class))->getMethods() as $method) {
			$names = array_map(static fn ($param) => $param->getName(), $method->getParameters());
			if (in_array('_rbac', $names, true) === false) {
				continue;
			}

			$label = ObjectServiceInterface::class.'::'.$method->getName();
			$this->assertTrue($scoped->hasMethod($method->getName()), $label.' has no published scoped twin');
			$twin = array_map(static fn ($param) => $param->getName(), $scoped->getMethod($method->getName())->getParameters());
			$this->assertSame(array_values(array_diff($names, $flags)), $twin, $label);
			$checked++;
		}

		$this->assertSame(count($scoped->getMethods()), $checked, 'the published scoped contract has a method without a flagged namesake');
	}//end testEveryFlaggedPublishedCallHasAPublishedScopedTwin()

	/**
	 * ObjectService hands the published scoped contract out, and the Kernel twin is that contract.
	 *
	 * @return void
	 */
	public function testObjectServicePublishesWithScope(): void {
		$this->assertTrue(is_subclass_of(ObjectService::class, PublishedObjectScopingInterface::class));
		$this->assertTrue(is_subclass_of(ScopedObjectOperationsInterface::class, ScopedObjectServiceInterface::class));
		$type = (new ReflectionMethod(PublishedObjectScopingInterface::class, 'withScope'))->getReturnType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(ScopedObjectServiceInterface::class, $type->getName());
	}//end testObjectServicePublishesWithScope()
}//end class
