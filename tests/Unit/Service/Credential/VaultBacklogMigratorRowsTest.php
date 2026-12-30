<?php

/**
 * VaultBacklogMigrator against its real vault listing: the query it builds over
 * the credentials table, how a row's owner is read, and the lookup that throws.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialStoreResolver;
use OCA\OpenRegister\Service\Credential\DoriathCredentialStore;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects;
use OCA\OpenRegister\Service\Credential\VaultBacklogMigrator;
use OCA\OpenRegister\Service\Credential\VaultBacklogStores;
use OCA\OpenRegister\Tests\Support\ResultRowReaderTrait;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The vault listing and the throwing credential lookup.
 */
#[CoversClass(\OCA\OpenRegister\Service\Credential\VaultBacklogMigrator::class)]
#[CoversClass(\OCA\OpenRegister\Service\Credential\VaultBacklogStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
class VaultBacklogMigratorRowsTest extends TestCase {
	use ResultRowReaderTrait;

	/**
	 * Each vault row is listed under its owner, oldest first, limited and prefix-filtered; a throwing lookup keeps the row.
	 *
	 * @return void
	 */
	public function testTheVaultListingFeedsEveryRowAndAThrowingLookupKeepsIt(): void {
		$db = $this->createMock(IDBConnection::class);
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->once())->method('select')->with('user', 'identifier')->willReturn($qb);
		$qb->expects($this->once())->method('from')->with('credentials')->willReturn($qb);
		$qb->expects($this->once())->method('where')->with('like')->willReturn($qb);
		$qb->expects($this->once())->method('orderBy')->with('id', 'ASC')->willReturn($qb);
		$qb->expects($this->once())->method('setMaxResults')->with(7)->willReturn($qb);
		$qb->expects($this->once())->method('createNamedParameter')->with('esc:openregister/credential/%', IQueryBuilder::PARAM_STR)->willReturn(':p');
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())->method('like')->with('identifier', ':p')->willReturn('like');
		$qb->method('expr')->willReturn($expr);
		$db->method('escapeLikeParameter')->willReturnCallback(static fn (string $v): string => 'esc:'.$v);
		$db->method('getQueryBuilder')->willReturn($qb);

		$rows   = [
			['user' => 'alice', 'identifier' => VaultBacklogMigrator::KEY_PREFIX.'u-1'],
			['user' => null, 'identifier' => VaultBacklogMigrator::KEY_PREFIX.'u-2'],
		];
		$result = $this->createMock(IResult::class);
		$this->stubRowReader($result, static function () use (&$rows): mixed {
			return array_shift($rows) ?? false;
		});
		$result->expects($this->once())->method('closeCursor');
		$qb->method('executeQuery')->willReturn($result);

		$resolver = $this->createMock(CredentialStoreResolver::class);
		$resolver->method('isDoriathEligible')->willReturn(true);
		$doriath = $this->createMock(DoriathCredentialStore::class);
		$doriath->expects($this->never())->method('holds');

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$seen    = [];
		$objects->method('find')->willReturnCallback(static function (string $id) use (&$seen): never {
			$seen[] = $id;
			throw new RuntimeException('lookup down');
		});

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')->with(
			'[VaultBacklogMigrator] the credential lookup threw; vault row kept',
			$this->callback(static fn (array $ctx): bool => $ctx['error'] === 'lookup down')
		);

		$migrator = new VaultBacklogMigrator(new VaultBacklogStores($resolver, $doriath, $this->createMock(ICredentialsManager::class), $db), new OAuth2CredentialObjects($objects), $logger);

		$this->assertSame(['migrated' => 0, 'cleared' => 0, 'kept' => 2], $migrator->migrate(limit: 7));
		$this->assertSame(['u-1', 'u-2'], $seen);
	}//end testTheVaultListingFeedsEveryRowAndAThrowingLookupKeepsIt()
}//end class
