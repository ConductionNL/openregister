<?php

/**
 * The Core API version, problem details and view alert ports, and the declaration refusals.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DeclarationRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ProblemDetailsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiVersions;
use OCA\OpenRegister\Service\BulkJob\ReversibilityDeclarationException;
use OCA\OpenRegister\Service\Calculation\CalculationDeclarationException;
use OCA\OpenRegister\Service\Consent\ConsentDeclarationException;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Decision\ReviewDeclarationException;
use OCA\OpenRegister\Service\Oas\ProblemDetailsBuilder;
use OCA\OpenRegister\Service\Oas\ProblemDetailsBuilderInterface;
use OCA\OpenRegister\Service\Relation\RelationDeclarationException;
use OCA\OpenRegister\Service\Rules\DependentValueDeclarationException;
use OCA\OpenRegister\Service\View\ViewAlert;
use OCA\OpenRegister\Service\View\ViewAlertDeclarations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each port is implemented by one Core class and bound to it; the constants are today's
 * literals; the Core declaration refusals answer as DeclarationRefusalInterface.
 */
final class RequestPortsBindingTest extends TestCase {

	/**
	 * Port => the class that implements it, and an existing alias of that class (or null).
	 *
	 * @return array<string, array{0: class-string, 1: class-string, 2: class-string|null}>
	 */
	public static function ports(): array {
		return [
			'api versions'    => [ApiVersionsInterface::class, ApiVersions::class, null],
			'problem details' => [ProblemDetailsInterface::class, ProblemDetailsBuilder::class, ProblemDetailsBuilderInterface::class],
			'view alerts'     => [ViewAlertsInterface::class, ViewAlertDeclarations::class, null],
		];
	}

	#[DataProvider('ports')]
	public function testThePortIsImplementedAndBoundToItsCoreClass(string $port, string $class, ?string $existing): void {
		$this->assertTrue(is_subclass_of($class, $port), $class . ' implements ' . $port);
		$this->assertSame($class, CoreServiceBindings::bindings()[$port] ?? null);
		if ($existing !== null) {
			$this->assertSame(CoreServiceBindings::bindings()[$existing], CoreServiceBindings::bindings()[$port]);
		}
	}

	public function testTheOldBuilderInterfaceIsTheProblemDetailsPort(): void {
		$this->assertTrue(is_subclass_of(ProblemDetailsBuilderInterface::class, ProblemDetailsInterface::class));
		$this->assertSame('application/problem+json', ProblemDetailsInterface::CONTENT_TYPE);
		$this->assertSame(ProblemDetailsInterface::CONTENT_TYPE, ProblemDetailsBuilderInterface::CONTENT_TYPE);
		$this->assertSame(ProblemDetailsInterface::CONTENT_TYPE, ProblemDetailsBuilder::CONTENT_TYPE);
	}

	public function testTheViewAlertConstantsAreTodaysLiterals(): void {
		$this->assertSame(ViewAlert::GTE, ViewAlertsInterface::GTE);
		$this->assertSame(ViewAlert::LTE, ViewAlertsInterface::LTE);
		$this->assertSame(ViewAlert::USER_PREFIX, ViewAlertsInterface::USER_PREFIX);
		$this->assertSame(ViewAlert::ARMED, ViewAlertsInterface::ARMED);
		$this->assertSame(ViewAlert::FIRED, ViewAlertsInterface::FIRED);
		$this->assertSame(ViewAlert::MIN_EVERY, ViewAlertsInterface::MIN_EVERY);
	}

	/**
	 * The Core exceptions that refuse a schema declaration.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function refusals(): array {
		return [
			'calculation'     => [CalculationDeclarationException::class],
			'consent'         => [ConsentDeclarationException::class],
			'dependent value' => [DependentValueDeclarationException::class],
			'relation'        => [RelationDeclarationException::class],
			'reversibility'   => [ReversibilityDeclarationException::class],
			'review'          => [ReviewDeclarationException::class],
		];
	}

	#[DataProvider('refusals')]
	public function testADeclarationRefusalAnswersThroughTheKernelMarker(string $class): void {
		$errors  = [['code' => 'refused', 'path' => 'x-openregister', 'message' => 'refused']];
		$refusal = new $class($errors);

		$this->assertInstanceOf(DeclarationRefusalInterface::class, $refusal);
		$this->assertInstanceOf(\Exception::class, $refusal);
		$this->assertSame($errors, $refusal->getErrors());
	}
}
