<?php

/**
 * Unit tests for CredentialLookup.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Credential\CredentialLookup;
use OCA\OpenRegister\Service\Credential\CredentialNames;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The credential lookup: which store it asks, with which tenancy, and what a failure answers.
 */
final class CredentialLookupTest extends TestCase {

	public function testItFindsTheCredentialInTheBrokerSchemaWithoutRbac(): void {
		$credential = new ObjectEntity();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects(self::once())->method('find')
			->with(
				'uuid-1',
				self::callback(static fn (ObjectFindOptions $o): bool => $o->register === CredentialBrokerStoreInterface::REGISTER
					&& $o->schema === CredentialBrokerStoreInterface::SCHEMA),
				false,
				true
			)
			->willReturn($credential);

		$lookup = new CredentialLookup(objectService: $objects, logger: $this->createMock(LoggerInterface::class));

		self::assertSame($credential, $lookup->find(credentialId: 'uuid-1', multitenancy: true));
	}//end testItFindsTheCredentialInTheBrokerSchemaWithoutRbac()

	public function testASessionlessLookupLeavesTheTenantFilterOff(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects(self::once())->method('find')
			->with('uuid-1', self::anything(), false, false)
			->willReturn(null);

		$lookup = new CredentialLookup(objectService: $objects, logger: $this->createMock(LoggerInterface::class));

		self::assertNull($lookup->find(credentialId: 'uuid-1', multitenancy: false));
	}//end testASessionlessLookupLeavesTheTenantFilterOff()

	public function testALookupThatThrowsIsLoggedAndAnswersNull(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('store down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with(
				'[CredentialBrokerService] the credential lookup threw; treating as not found',
				['credential' => 'uuid-1', 'reason' => 'store down', 'class' => RuntimeException::class]
			);

		$lookup = new CredentialLookup(objectService: $objects, logger: $logger);

		self::assertNull($lookup->find(credentialId: 'uuid-1', multitenancy: true));
	}//end testALookupThatThrowsIsLoggedAndAnswersNull()

	public function testItGivesANameResolver(): void {
		$lookup = new CredentialLookup(
			objectService: $this->createMock(ObjectOperationsInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		self::assertInstanceOf(CredentialNames::class, $lookup->names(multitenancy: true));
	}//end testItGivesANameResolver()

	public function testTheNameResolverSearchesWithTheTenancyItIsGiven(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('searchObjectsBySlug')->with(
			$this->anything(),
			['name' => 'github-token'],
			false,
			false
		)->willReturn([]);
		$lookup = new CredentialLookup(objectService: $objects, logger: $this->createMock(LoggerInterface::class));

		self::assertSame('github-token', $lookup->names(multitenancy: false)->uuidOf(ref: 'github-token', admits: static fn (): bool => true));
	}//end testTheNameResolverSearchesWithTheTenancyItIsGiven()
}//end class
