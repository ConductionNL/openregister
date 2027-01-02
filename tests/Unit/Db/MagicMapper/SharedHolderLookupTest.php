<?php

/**
 * SharedHolderLookupTest
 *
 * The holders of shared master data are asked only for a named table, and a missing resolver gives none.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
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

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeTable;
use OCA\OpenRegister\Db\MagicMapper\SharedHolderLookup;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedMasterDataServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\DeclaredPair;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\SharedHolderLookup
 * @uses   \OCA\OpenRegister\Db\MagicMapper\OrganisationScopeTable
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\DeclaredPair
 * @uses   \OCA\OpenRegister\Service\TenancyCollaborators
 */
class SharedHolderLookupTest extends TestCase {

	/**
	 * The resolver is asked with the table's pair and the consumer's organisations.
	 *
	 * @return void
	 */
	public function testTheResolverAnswersForTheNamedPair(): void {
		$resolver = $this->createMock(SharedMasterDataServiceInterface::class);
		$resolver->expects(self::once())
			->method('holdersForResource')
			->with(
				self::callback(static fn (DeclaredPair $pair): bool => $pair->registerId === 3 && $pair->schemaId === 7),
				['org-a', 'org-parent']
			)
			->willReturn(['org-holder']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($resolver);

		$lookup = new SharedHolderLookup(container: $container, logger: $this->createMock(LoggerInterface::class));

		self::assertSame(
			['org-holder'],
			$lookup->holdersFor(table: new OrganisationScopeTable(registerId: 3, schemaId: 7), consumerOrgUuids: ['org-a', 'org-parent'])
		);
	}//end testTheResolverAnswersForTheNamedPair()

	/**
	 * A table named by neither register nor schema gets no holders and asks nobody.
	 *
	 * @return void
	 */
	public function testAnUnnamedTableHasNoHolders(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');

		$lookup = new SharedHolderLookup(container: $container, logger: $this->createMock(LoggerInterface::class));

		self::assertSame([], $lookup->holdersFor(table: new OrganisationScopeTable(registerId: null, schemaId: null), consumerOrgUuids: ['org-a']));
	}//end testAnUnnamedTableHasNoHolders()

	/**
	 * A container that cannot hand out the resolver gives no holders and logs it.
	 *
	 * @return void
	 */
	public function testAMissingResolverGivesNoHolders(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not registered'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('debug');

		$lookup = new SharedHolderLookup(container: $container, logger: $logger);

		self::assertSame([], $lookup->holdersFor(table: new OrganisationScopeTable(registerId: 3, schemaId: null), consumerOrgUuids: ['org-a']));
	}//end testAMissingResolverGivesNoHolders()

	/**
	 * Something that is not a shared master data resolver gives no holders.
	 *
	 * @return void
	 */
	public function testAnotherServiceGivesNoHolders(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());

		$lookup = new SharedHolderLookup(container: $container, logger: $this->createMock(LoggerInterface::class));

		self::assertSame([], $lookup->holdersFor(table: new OrganisationScopeTable(registerId: null, schemaId: 7), consumerOrgUuids: ['org-a']));
	}//end testAnotherServiceGivesNoHolders()
}//end class
