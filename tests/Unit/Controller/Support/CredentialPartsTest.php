<?php

/**
 * Unit tests for CredentialRequestParts and CredentialServiceParts.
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
use OCA\OpenRegister\Controller\Support\CredentialListing;
use OCA\OpenRegister\Controller\Support\CredentialManagementGuard;
use OCA\OpenRegister\Controller\Support\CredentialMints;
use OCA\OpenRegister\Controller\Support\CredentialProviderListings;
use OCA\OpenRegister\Controller\Support\CredentialRequestParts;
use OCA\OpenRegister\Controller\Support\CredentialServiceParts;
use OCA\OpenRegister\Controller\Support\CredentialShareRequest;
use OCA\OpenRegister\Controller\Support\CredentialsSharedWithCaller;
use OCA\OpenRegister\Controller\Support\CredentialUpdates;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * Each factory method builds its helper, bound to the factory's own services and request.
 */
final class CredentialPartsTest extends TestCase {

	/**
	 * The services bundle the factories are built with.
	 *
	 * @var CredentialControllerServices
	 */
	private CredentialControllerServices $services;

	/**
	 * The request the request-bound factory is built with.
	 *
	 * @var IRequest
	 */
	private IRequest $request;

	/**
	 * Build the services bundle and the request.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->services = (new ReflectionClass(objectOrClass: CredentialControllerServices::class))->newInstanceWithoutConstructor();
		$this->request  = $this->createMock(originalClassName: IRequest::class);
	}//end setUp()

	/**
	 * The request-bound helpers, by factory method.
	 *
	 * @return array<string, array{0: string, 1: class-string}>
	 */
	public static function requestParts(): array {
		return [
			'mints'        => ['mints', CredentialMints::class],
			'dataWrites'   => ['dataWrites', CredentialDataWrites::class],
			'updates'      => ['updates', CredentialUpdates::class],
			'brokerCalls'  => ['brokerCalls', CredentialBrokerCalls::class],
			'deletion'     => ['deletion', CredentialDeletion::class],
			'shareRequest' => ['shareRequest', CredentialShareRequest::class],
			'listing'      => ['listing', CredentialListing::class],
		];
	}//end requestParts()

	/**
	 * The services-only helpers, by factory method.
	 *
	 * @return array<string, array{0: string, 1: class-string}>
	 */
	public static function serviceParts(): array {
		return [
			'guard'            => ['guard', CredentialManagementGuard::class],
			'providerListings' => ['providerListings', CredentialProviderListings::class],
			'sharedWithCaller' => ['sharedWithCaller', CredentialsSharedWithCaller::class],
		];
	}//end serviceParts()

	/**
	 * A request-bound helper carries the factory's services and request.
	 *
	 * @param string       $method The factory method.
	 * @param class-string $class  The helper class it must build.
	 *
	 * @return void
	 */
	#[DataProvider('requestParts')]
	public function testRequestPartIsBoundToServicesAndRequest(string $method, string $class): void {
		$part = (new CredentialRequestParts(services: $this->services, request: $this->request))->$method();

		$this->assertInstanceOf(expected: $class, actual: $part);
		$this->assertSame(expected: $this->services, actual: $this->read(object: $part, property: 'services'));
		$this->assertSame(expected: $this->request, actual: $this->read(object: $part, property: 'request'));
	}//end testRequestPartIsBoundToServicesAndRequest()

	/**
	 * A services-only helper carries the factory's services.
	 *
	 * @param string       $method The factory method.
	 * @param class-string $class  The helper class it must build.
	 *
	 * @return void
	 */
	#[DataProvider('serviceParts')]
	public function testServicePartIsBoundToServices(string $method, string $class): void {
		$part = (new CredentialServiceParts(services: $this->services))->$method();

		$this->assertInstanceOf(expected: $class, actual: $part);
		$this->assertSame(expected: $this->services, actual: $this->read(object: $part, property: 'services'));
	}//end testServicePartIsBoundToServices()

	/**
	 * Each call builds a fresh helper, so no state leaks between endpoints.
	 *
	 * @return void
	 */
	public function testEachCallBuildsAFreshHelper(): void {
		$parts = new CredentialRequestParts(services: $this->services, request: $this->request);

		$this->assertNotSame(expected: $parts->mints(), actual: $parts->mints());
	}//end testEachCallBuildsAFreshHelper()

	/**
	 * Read a private property of a helper.
	 *
	 * @param object $object   The helper.
	 * @param string $property The property name.
	 *
	 * @return mixed The property's value.
	 */
	private function read(object $object, string $property): mixed {
		return (new ReflectionProperty(class: $object, property: $property))->getValue(object: $object);
	}//end read()
}//end class
