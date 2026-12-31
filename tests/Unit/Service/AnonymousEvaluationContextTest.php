<?php

/**
 * Unit tests for the forced-anonymous evaluation scope.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\AnonymousEvaluationContextInterface;
use OCA\OpenRegister\Service\AnonymousEvaluationContext;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\SystemOperationContext;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * The scope is a request-wide marker: active inside run(), released after, and it
 * outranks the system-operation scope while it is active (WOO-578).
 */
class AnonymousEvaluationContextTest extends TestCase {


	public function testInactiveByDefault(): void {
		$this->assertFalse((new AnonymousEvaluationContext())->isActive());
	}//end testInactiveByDefault()


	public function testActiveInsideRunAndReleasedAfter(): void {
		$observed = null;
		$result = (new AnonymousEvaluationContext())->run(
			function () use (&$observed) {
				$observed = (new AnonymousEvaluationContext())->isActive();
				return 'done';
			}
		);
		$this->assertTrue($observed);
		$this->assertSame('done', $result);
		$this->assertFalse((new AnonymousEvaluationContext())->isActive());
	}//end testActiveInsideRunAndReleasedAfter()


	public function testScopeReleasedOnException(): void {
		try {
			(new AnonymousEvaluationContext())->run(
				function (): void {
					throw new RuntimeException('boom');
				}
			);
			$this->fail('Expected RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('boom', $e->getMessage());
		}
		$this->assertFalse((new AnonymousEvaluationContext())->isActive());
	}//end testScopeReleasedOnException()


	public function testNestedScopesCompose(): void {
		$afterInner = null;
		(new AnonymousEvaluationContext())->run(
			function () use (&$afterInner): void {
				(new AnonymousEvaluationContext())->run(static fn (): bool => true);
				$afterInner = (new AnonymousEvaluationContext())->isActive();
			}
		);
		$this->assertTrue($afterInner, 'the outer scope must survive the inner one');
		$this->assertFalse((new AnonymousEvaluationContext())->isActive());
	}//end testNestedScopesCompose()


	/**
	 * Narrowing wins over elevating: a system operation that asks to be judged
	 * as an anonymous caller is not the system for the duration of that ask,
	 * and becomes the system again the moment the ask ends.
	 */
	public function testTheSystemScopeYieldsWhileAnonymousIsActive(): void {
		$insideBoth = null;
		$afterAnonymous = null;
		(new SystemOperationContext())->run(
			function () use (&$insideBoth, &$afterAnonymous): void {
				(new AnonymousEvaluationContext())->run(
					function () use (&$insideBoth): void {
						$insideBoth = (new SystemOperationContext())->isActive();
					}
				);
				$afterAnonymous = (new SystemOperationContext())->isActive();
			}
		);
		$this->assertFalse($insideBoth, 'system trust must be withheld inside the anonymous scope');
		$this->assertTrue($afterAnonymous, 'system trust must return once the anonymous scope ends');
	}//end testTheSystemScopeYieldsWhileAnonymousIsActive()


	/**
	 * The hard requirement of WOO-578: nothing in a request can switch this on
	 * or off. The scope has exactly two public entry points and neither takes a
	 * value, and the constructor takes none either: there is no setter a query
	 * key could be mapped to.
	 *
	 * @return void
	 */
	public function testTheScopeHasNoSettableSurface(): void {
		$reflection = new ReflectionClass(AnonymousEvaluationContext::class);
		$public = array_map(
			static fn (\ReflectionMethod $m): string => $m->getName(),
			$reflection->getMethods(\ReflectionMethod::IS_PUBLIC)
		);
		sort($public);
		$this->assertSame(['isActive', 'run'], $public);
		$this->assertSame(0, ($reflection->getConstructor()?->getNumberOfParameters() ?? 0), 'nothing to configure');
		$this->assertSame([], $reflection->getProperties(\ReflectionProperty::IS_PUBLIC));
	}//end testTheScopeHasNoSettableSurface()

	/**
	 * Callers read the scope through the instance API only, and the class is
	 * bound to its Kernel contract.
	 *
	 * @return void
	 */
	public function testItIsAnInstanceApiBoundToItsContract(): void {
		$reflection = new ReflectionClass(AnonymousEvaluationContext::class);
		$this->assertFalse($reflection->getMethod('run')->isStatic());
		$this->assertFalse($reflection->getMethod('isActive')->isStatic());
		$this->assertTrue($reflection->implementsInterface(AnonymousEvaluationContextInterface::class));
		$this->assertSame(
			AnonymousEvaluationContext::class,
			ContractBindings::bindings()[AnonymousEvaluationContextInterface::class] ?? null
		);
	}//end testItIsAnInstanceApiBoundToItsContract()

	/**
	 * The depth belongs to the request, not to an instance: a scope opened
	 * through one instance is visible through any other, and closes for all.
	 *
	 * @return void
	 */
	public function testTwoInstancesShareTheRequestScope(): void {
		$opener = new AnonymousEvaluationContext();
		$reader = new AnonymousEvaluationContext();

		$inside = $opener->run(static fn (): bool => $reader->isActive());

		$this->assertTrue($inside);
		$this->assertFalse($reader->isActive());
	}//end testTwoInstancesShareTheRequestScope()
}//end class
