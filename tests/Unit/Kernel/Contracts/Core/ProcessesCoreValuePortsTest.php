<?php

/**
 * The consent on-save listener, the calculation evaluator and the expression defaults reach Core through its ports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\ConsentEnvelopeEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FilterPlaceholdersInterface;
use OCA\OpenRegister\Listener\ConsentPropertyEvaluation;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Consent\ConsentEnvelopeEvaluator;
use OCA\OpenRegister\Kernel\Contracts\Core\ConsentEvidenceSource;
use OCA\OpenRegister\Kernel\Contracts\Core\ConsentPropertyWrite;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Rules\ExpressionDefaults;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Each Processes caller types against the Kernel port, and Core binds the class it asked before to that port.
 */
final class ProcessesCoreValuePortsTest extends TestCase {

	/**
	 * The type of a constructor parameter.
	 *
	 * @param class-string $class The class.
	 * @param string       $name  The parameter.
	 *
	 * @return string
	 */
	private static function parameterType(string $class, string $name): string {
		foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				$type = $parameter->getType();
				self::assertInstanceOf(ReflectionNamedType::class, $type);
				return $type->getName();
			}
		}

		self::fail("$class has no constructor parameter \$$name");
	}//end parameterType()

	public function testTheConsentListenerIsGivenCoresEvaluatorThroughTheKernelPort(): void {
		self::assertSame(
			ConsentEnvelopeEvaluatorInterface::class,
			self::parameterType(ConsentPropertyEvaluation::class, 'evaluator')
		);
		self::assertSame(
			ConsentEnvelopeEvaluator::class,
			CoreServiceBindings::bindings()[ConsentEnvelopeEvaluatorInterface::class]
		);
		self::assertTrue(is_a(ConsentEnvelopeEvaluator::class, ConsentEnvelopeEvaluatorInterface::class, true));
	}//end testTheConsentListenerIsGivenCoresEvaluatorThroughTheKernelPort()

	public function testTheEvaluatorAnswersThroughThePortAsItDidDirectly(): void {
		$port   = (new ConsentEnvelopeEvaluator());
		$result = $port->evaluate(
			write: new ConsentPropertyWrite(name: 'consents', annotation: [], incoming: [], persisted: []),
			source: new ConsentEvidenceSource(actingIdentity: 'alice', ipAddress: null, userAgent: null)
		);

		self::assertInstanceOf(ConsentEnvelopeEvaluatorInterface::class, $port);
		self::assertFalse($result['refused']);
		self::assertSame([], $result['value']);
	}//end testTheEvaluatorAnswersThroughThePortAsItDidDirectly()

	public function testTheCalculationEvaluatorAndTheExpressionDefaultsTypeAgainstThePlaceholderPort(): void {
		self::assertSame(FilterPlaceholdersInterface::class, self::parameterType(CalculationEvaluator::class, 'placeholders'));
		self::assertSame(FilterPlaceholdersInterface::class, self::parameterType(ExpressionDefaults::class, 'placeholders'));
		self::assertSame(PlaceholderResolver::class, CoreServiceBindings::bindings()[FilterPlaceholdersInterface::class]);
	}//end testTheCalculationEvaluatorAndTheExpressionDefaultsTypeAgainstThePlaceholderPort()

	public function testThePlaceholderPortResolvesOneValueWithTheSessionOfTheMomentItIsAsked(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls(null, $user);

		$port = new PlaceholderResolver(userSession: $session);

		self::assertInstanceOf(FilterPlaceholdersInterface::class, $port);
		self::assertSame('', $port->resolve('$currentUser'));
		self::assertSame('alice', $port->resolve('$currentUser'));
		self::assertSame(42, $port->resolve(42));
	}//end testThePlaceholderPortResolvesOneValueWithTheSessionOfTheMomentItIsAsked()

	public function testTheCalculationEvaluatorResolvesALiteralThroughThePort(): void {
		$port = $this->createMock(FilterPlaceholdersInterface::class);
		$port->expects($this->atLeastOnce())->method('resolve')->with('$currentUser')->willReturn('alice');

		$evaluator = new CalculationEvaluator(placeholders: $port);

		self::assertSame('alice', $evaluator->evaluate(object: [], expression: ['lit' => '$currentUser']));
	}//end testTheCalculationEvaluatorResolvesALiteralThroughThePort()
}//end class
