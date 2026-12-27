<?php

/**
 * CredentialRequestHandlers: the helpers CredentialController hands a request to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\CredentialBrokerCalls;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialDataWrites;
use OCA\OpenRegister\Controller\Support\CredentialDeletion;
use OCA\OpenRegister\Controller\Support\CredentialListing;
use OCA\OpenRegister\Controller\Support\CredentialManagementGuard;
use OCA\OpenRegister\Controller\Support\CredentialMints;
use OCA\OpenRegister\Controller\Support\CredentialRequestHandlers;
use OCA\OpenRegister\Controller\Support\CredentialShareRequest;
use OCA\OpenRegister\Controller\Support\CredentialUpdates;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * @spec openspec/specs/credential-broker/spec.md
 */
class CredentialRequestHandlersTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: class-string, 2: bool}> Method, class, and whether it carries the request.
	 */
	public static function handlers(): array {
		return [
			'guard'        => ['guard', CredentialManagementGuard::class, false],
			'mints'        => ['mints', CredentialMints::class, true],
			'dataWrites'   => ['dataWrites', CredentialDataWrites::class, true],
			'updates'      => ['updates', CredentialUpdates::class, true],
			'brokerCalls'  => ['brokerCalls', CredentialBrokerCalls::class, true],
			'deletion'     => ['deletion', CredentialDeletion::class, true],
			'shareRequest' => ['shareRequest', CredentialShareRequest::class, true],
			'listing'      => ['listing', CredentialListing::class, true],
		];
	}

	/**
	 * @param string       $method       The factory method.
	 * @param class-string $class        The helper it builds.
	 * @param bool         $withRequest Whether the helper carries the request.
	 *
	 * @return void
	 */
	#[DataProvider('handlers')]
	public function testEachHandlerIsAFreshHelperOverTheSameServicesAndRequest(string $method, string $class, bool $withRequest): void {
		$services = (new ReflectionClass(CredentialControllerServices::class))->newInstanceWithoutConstructor();
		$request  = $this->createMock(IRequest::class);
		$handlers = new CredentialRequestHandlers(services: $services, request: $request);

		$first  = $handlers->$method();
		$second = $handlers->$method();

		self::assertInstanceOf($class, $first);
		self::assertNotSame($first, $second, 'Every call builds a new helper, as the controller did.');
		self::assertSame($services, (new ReflectionProperty($first, 'services'))->getValue($first));
		if ($withRequest === true) {
			self::assertSame($request, (new ReflectionProperty($first, 'request'))->getValue($first));
		}
	}
}
