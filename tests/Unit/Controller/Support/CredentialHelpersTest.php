<?php

/**
 * Unit tests for CredentialHelpers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\CredentialBrokerCalls;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialDataWrites;
use OCA\OpenRegister\Controller\Support\CredentialDeletion;
use OCA\OpenRegister\Controller\Support\CredentialHelpers;
use OCA\OpenRegister\Controller\Support\CredentialListing;
use OCA\OpenRegister\Controller\Support\CredentialManagementGuard;
use OCA\OpenRegister\Controller\Support\CredentialMints;
use OCA\OpenRegister\Controller\Support\CredentialProviderListings;
use OCA\OpenRegister\Controller\Support\CredentialShareRequest;
use OCA\OpenRegister\Controller\Support\CredentialsSharedWithCaller;
use OCA\OpenRegister\Controller\Support\CredentialUpdates;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each accessor builds a fresh helper bound to the given services and request.
 */
class CredentialHelpersTest extends TestCase {

	/**
	 * The services the helpers are built over.
	 *
	 * @var CredentialControllerServices
	 */
	private CredentialControllerServices $services;

	/**
	 * The request the helpers are built over.
	 *
	 * @var IRequest
	 */
	private IRequest $request;

	/**
	 * The helpers under test.
	 *
	 * @var CredentialHelpers
	 */
	private CredentialHelpers $helpers;

	/**
	 * Build the helpers over blank services and a mocked request.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->services = (new ReflectionClass(CredentialControllerServices::class))->newInstanceWithoutConstructor();
		$this->request  = $this->createMock(originalClassName: IRequest::class);
		$this->helpers  = new CredentialHelpers(services: $this->services, request: $this->request);
	}//end setUp()

	/**
	 * Every accessor with the helper class it builds and whether that helper takes the request.
	 *
	 * @return array<string, array{string, class-string, bool}>
	 */
	public static function accessors(): array {
		return [
			'guard'            => ['guard', CredentialManagementGuard::class, false],
			'mints'            => ['mints', CredentialMints::class, true],
			'dataWrites'       => ['dataWrites', CredentialDataWrites::class, true],
			'updates'          => ['updates', CredentialUpdates::class, true],
			'brokerCalls'      => ['brokerCalls', CredentialBrokerCalls::class, true],
			'deletion'         => ['deletion', CredentialDeletion::class, true],
			'shareRequest'     => ['shareRequest', CredentialShareRequest::class, true],
			'listing'          => ['listing', CredentialListing::class, true],
			'providerListings' => ['providerListings', CredentialProviderListings::class, false],
			'sharedWithCaller' => ['sharedWithCaller', CredentialsSharedWithCaller::class, false],
		];
	}//end accessors()

	/**
	 * An accessor returns its helper type, bound to the same services and request.
	 *
	 * @param string       $method       The accessor.
	 * @param class-string $class        The helper class it builds.
	 * @param bool         $takesRequest Whether the helper is bound to the request.
	 *
	 * @return void
	 */
	#[DataProvider('accessors')]
	public function testAccessorBuildsItsHelperOverTheSameServicesAndRequest(string $method, string $class, bool $takesRequest): void {
		$helper = $this->helpers->{$method}();

		$this->assertInstanceOf(expected: $class, actual: $helper);
		$this->assertSame(expected: $this->services, actual: $this->property(object: $helper, name: 'services'));
		if ($takesRequest === true) {
			$this->assertSame(expected: $this->request, actual: $this->property(object: $helper, name: 'request'));
		}
	}//end testAccessorBuildsItsHelperOverTheSameServicesAndRequest()

	/**
	 * Each call builds a new helper, as the controller did before, so no state leaks between calls.
	 *
	 * @param string       $method The accessor.
	 * @param class-string $class  The helper class it builds.
	 *
	 * @return void
	 */
	#[DataProvider('accessors')]
	public function testEachCallBuildsAFreshHelper(string $method, string $class): void {
		$this->assertNotSame(expected: $this->helpers->{$method}(), actual: $this->helpers->{$method}());
	}//end testEachCallBuildsAFreshHelper()

	/**
	 * Read a private property of a helper.
	 *
	 * @param object $object The helper.
	 * @param string $name   The property name.
	 *
	 * @return mixed The property's value.
	 */
	private function property(object $object, string $name): mixed {
		return (new ReflectionClass($object))->getProperty($name)->getValue($object);
	}//end property()
}//end class
