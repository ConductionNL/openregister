<?php

/**
 * ProtectStoredSecrets on the migrated tables: plain webhook secrets and
 * consumer secret values are sealed, plain calendar feed tokens are hashed
 * (and given the default lifetime when they had none); what is already in its
 * stored form is left alone, so the step can run again. The feed tokens are
 * read from `openregister_calendar_feeds`, the table the feed mapper uses: the
 * step used to read `openregister_calendar_feed_tokens`, which no migration
 * creates, so it never hashed a token.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\Support\SecretAtRest;
use OCA\OpenRegister\Repair\ProtectStoredSecrets;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Security\ICrypto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The repair step over its three tables.
 */
#[CoversClass(\OCA\OpenRegister\Repair\ProtectStoredSecrets::class)]
#[UsesClass(\OCA\OpenRegister\Db\Support\SecretAtRest::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Support\SealedSecret::class)]
class ProtectStoredSecretsTest extends TestCase {

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The app config (default feed token lifetime).
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $config;

	/**
	 * The three tables the step reads.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->database = new MigratedSqliteDatabase(
			test: $this,
			tables: ['openregister_webhooks', 'openregister_consumers', 'openregister_calendar_feeds']
		);
		$this->config   = $this->createMock(IAppConfig::class);
	}//end setUp()

	/**
	 * Run the step; the crypto marks what it encrypted.
	 *
	 * @return list<string> The info lines.
	 */
	private function runStep(): array {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(static fn (string $plain): string => 'sealed('.$plain.')');
		$info   = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			static function (string $message) use (&$info): void {
				$info[] = $message;
			}
		);

		(new ProtectStoredSecrets($this->database->idbConnection(), new SecretAtRest(crypto: $crypto), $this->config))->run($output);

		return $info;
	}//end runStep()

	/**
	 * One column of every row of a table, by id.
	 *
	 * @param string $table  The table.
	 * @param string $column The column.
	 *
	 * @return array<int, mixed>
	 */
	private function column(string $table, string $column): array {
		$rows = $this->database->connection()->fetchAllAssociative('SELECT id, '.$column.' FROM '.$table.' ORDER BY id');

		return array_column($rows, $column, 'id');
	}//end column()

	/**
	 * Every kind of row: plain, already sealed or hashed, empty.
	 *
	 * @return void
	 */
	private function seed(): void {
		$this->database->insert('openregister_webhooks', ['id' => 1, 'uuid' => 'w-1', 'name' => 'Plain', 'url' => 'https://a.example.org', 'secret' => 'plain-secret']);
		$this->database->insert('openregister_webhooks', ['id' => 2, 'uuid' => 'w-2', 'name' => 'Sealed', 'url' => 'https://b.example.org', 'secret' => SecretAtRest::PREFIX.'xyz']);
		$this->database->insert('openregister_webhooks', ['id' => 3, 'uuid' => 'w-3', 'name' => 'None', 'url' => 'https://c.example.org', 'secret' => null]);

		$this->database->insert('openregister_consumers', ['id' => 1, 'uuid' => 'c-1', 'name' => 'Plain', 'authorization_configuration' => json_encode(['apiKey' => 'k-1', 'scope' => 'read'])]);
		$this->database->insert('openregister_consumers', ['id' => 2, 'uuid' => 'c-2', 'name' => 'No secrets', 'authorization_configuration' => json_encode(['scope' => 'read'])]);
		$this->database->insert('openregister_consumers', ['id' => 3, 'uuid' => 'c-3', 'name' => 'Unreadable', 'authorization_configuration' => 'not json']);

		$hashed = hash('sha256', 'already');
		$this->database->insert('openregister_calendar_feeds', ['id' => 1, 'token' => 'plain-token', 'user_id' => 'sanne', 'scope_type' => 'user', 'scope_id' => 'sanne', 'expires_at' => null]);
		$this->database->insert('openregister_calendar_feeds', ['id' => 2, 'token' => $hashed, 'user_id' => 'sanne', 'scope_type' => 'user', 'scope_id' => 'sanne', 'expires_at' => null]);
		$this->database->insert('openregister_calendar_feeds', ['id' => 3, 'token' => 'dated-token', 'user_id' => 'sanne', 'scope_type' => 'user', 'scope_id' => 'sanne', 'expires_at' => '2027-01-01 00:00:00']);
	}//end seed()

	/**
	 * Plain secrets are sealed and plain tokens hashed; the stored forms are left as they were.
	 *
	 * @return void
	 */
	public function testPlainSecretsAreSealedAndPlainTokensHashed(): void {
		$this->config->method('getValueInt')->willReturn(3600);
		$this->seed();

		$info = $this->runStep();

		$this->assertSame(
			['Encrypted 1 webhook secret(s) and 1 consumer configuration(s); hashed 2 calendar feed token(s).'],
			$info
		);
		$this->assertSame(
			[1 => SecretAtRest::PREFIX.'sealed(plain-secret)', 2 => SecretAtRest::PREFIX.'xyz', 3 => null],
			$this->column('openregister_webhooks', 'secret')
		);
		$consumers = $this->column('openregister_consumers', 'authorization_configuration');
		$this->assertSame(['apiKey' => SecretAtRest::PREFIX.'sealed(k-1)', 'scope' => 'read'], json_decode($consumers[1], true));
		$this->assertSame(['scope' => 'read'], json_decode($consumers[2], true));
		$this->assertSame('not json', $consumers[3]);

		$tokens = $this->column('openregister_calendar_feeds', 'token');
		$this->assertSame([1 => hash('sha256', 'plain-token'), 2 => hash('sha256', 'already'), 3 => hash('sha256', 'dated-token')], $tokens);
		$expiries = $this->column('openregister_calendar_feeds', 'expires_at');
		$this->assertNotNull($expiries[1], 'a plain token without an expiry gets the default lifetime');
		$this->assertGreaterThan(time() + 3000, strtotime((string) $expiries[1]));
		$this->assertNull($expiries[2], 'a token already hashed is not touched');
		$this->assertSame('2027-01-01 00:00:00', $expiries[3], 'an expiry already set is kept');
	}//end testPlainSecretsAreSealedAndPlainTokensHashed()

	/**
	 * With no default lifetime a hashed token keeps no expiry; a second run changes nothing.
	 *
	 * @return void
	 */
	public function testWithoutADefaultLifetimeNoExpiryIsSetAndARerunChangesNothing(): void {
		$this->config->method('getValueInt')->willReturn(0);
		$this->seed();

		$this->runStep();
		$second = $this->runStep();

		$this->assertNull($this->column('openregister_calendar_feeds', 'expires_at')[1]);
		$this->assertSame(
			['Encrypted 0 webhook secret(s) and 0 consumer configuration(s); hashed 0 calendar feed token(s).'],
			$second
		);
	}//end testWithoutADefaultLifetimeNoExpiryIsSetAndARerunChangesNothing()

	/**
	 * Tables that do not exist yet are passed over.
	 *
	 * @return void
	 */
	public function testMissingTablesArePassedOver(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: []);

		$this->assertSame(
			['Encrypted 0 webhook secret(s) and 0 consumer configuration(s); hashed 0 calendar feed token(s).'],
			$this->runStep()
		);
	}//end testMissingTablesArePassedOver()
}//end class
