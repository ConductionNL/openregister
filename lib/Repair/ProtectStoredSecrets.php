<?php

/**
 * Brings secrets stored before encryption existed under it.
 *
 * - A webhook's signing secret is sealed with ICrypto.
 * - The secret values of a consumer's authorization configuration are sealed
 *   with ICrypto.
 * - A calendar feed token is replaced by its SHA-256, which is what the feed
 *   now looks up, so the subscribed URL keeps working. A token minted without
 *   an expiry gets the default lifetime from now, so it keeps working until
 *   then.
 *
 * Idempotent: a sealed value is recognised by its prefix and a hashed token by
 * its form, and neither is touched twice.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Integrations\StoredSecretSealerInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ProcessSettingKeysInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Seals stored webhook and consumer secrets and hashes stored feed tokens.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
class ProtectStoredSecrets implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection               $db      The database.
	 * @param StoredSecretSealerInterface $secrets Seals a stored secret.
	 * @param IAppConfig                  $config  The default feed token lifetime.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly StoredSecretSealerInterface $secrets,
		private readonly IAppConfig $config,
	) {
	}//end __construct()

	/**
	 * The step's name, as shown by `occ maintenance:repair`.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Encrypt stored webhook and consumer secrets and hash stored calendar feed tokens';
	}//end getName()

	/**
	 * Seal and hash what is still stored in clear.
	 *
	 * @param IOutput $output Progress output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$output->info(
			sprintf(
				'Encrypted %d webhook secret(s) and %d consumer configuration(s); hashed %d calendar feed token(s).',
				$this->sealWebhookSecrets(),
				$this->sealConsumerConfigurations(),
				$this->hashFeedTokens()
			)
		);
	}//end run()

	/**
	 * Seal every webhook secret still stored in clear.
	 *
	 * @return int How many were sealed.
	 */
	private function sealWebhookSecrets(): int {
		$sealed = 0;
		foreach ($this->rows(table: 'openregister_webhooks', columns: ['id', 'secret']) as $row) {
			$sealedSecret = $this->sealedSecret(secret: $row['secret']);
			if ($sealedSecret === null) {
				continue;
			}

			$this->updateRow(table: 'openregister_webhooks', change: ['id' => (int)$row['id'], 'values' => ['secret' => $sealedSecret]]);
			$sealed++;
		}

		return $sealed;
	}//end sealWebhookSecrets()

	/**
	 * A stored webhook secret sealed, or null when it is empty, not a string or sealed already.
	 *
	 * @param mixed $secret The stored secret.
	 *
	 * @return string|null The sealed secret, or null when the row needs no change.
	 */
	private function sealedSecret(mixed $secret): ?string {
		if (is_string($secret) === false || $secret === '') {
			return null;
		}

		$sealedSecret = $this->secrets->seal(value: $secret);
		if ($sealedSecret === $secret) {
			return null;
		}

		return $sealedSecret;
	}//end sealedSecret()

	/**
	 * Seal the secret values of every consumer configuration that still holds one in clear.
	 *
	 * @return int How many configurations changed.
	 */
	private function sealConsumerConfigurations(): int {
		$sealed = 0;
		foreach ($this->rows(table: 'openregister_consumers', columns: ['id', 'authorization_configuration']) as $row) {
			$sealedJson = $this->sealedConfiguration(stored: ($row['authorization_configuration'] ?? null));
			if ($sealedJson === null) {
				continue;
			}

			$this->updateRow(table: 'openregister_consumers', change: ['id' => (int)$row['id'], 'values' => ['authorization_configuration' => $sealedJson]]);
			$sealed++;
		}

		return $sealed;
	}//end sealConsumerConfigurations()

	/**
	 * A stored consumer configuration with its secret values sealed, as JSON.
	 *
	 * @param mixed $stored The stored JSON.
	 *
	 * @return string|null The sealed JSON, or null when it is no configuration or holds nothing in clear.
	 */
	private function sealedConfiguration(mixed $stored): ?string {
		$configuration = json_decode((string)($stored ?? ''), true);
		if (is_array($configuration) === false) {
			return null;
		}

		$protected = $this->secrets->sealConfiguration(configuration: $configuration);
		if ($protected === $configuration) {
			return null;
		}

		$sealed = json_encode($protected);
		if ($sealed === false) {
			return null;
		}

		return $sealed;
	}//end sealedConfiguration()

	/**
	 * Replace every feed token still stored in clear by its hash, and give a never-expiring one the default lifetime.
	 *
	 * @return int How many were hashed.
	 */
	private function hashFeedTokens(): int {
		$hashed = 0;
		$expiry = $this->defaultExpiry();
		foreach ($this->rows(table: 'openregister_calendar_feeds', columns: ['id', 'token', 'expires_at']) as $row) {
			$values = self::hashedFeedValues(row: $row, expiry: $expiry);
			if ($values === null) {
				continue;
			}

			$this->updateRow(table: 'openregister_calendar_feeds', change: ['id' => (int)$row['id'], 'values' => $values]);
			$hashed++;
		}

		return $hashed;
	}//end hashFeedTokens()

	/**
	 * The new values of a feed whose token is still in clear: the token's hash, and the default
	 * expiry when the feed never expires.
	 *
	 * @param array<string, mixed> $row    The feed's id, token and expiry.
	 * @param string|null          $expiry The default expiry, or null for none.
	 *
	 * @return array<string, string>|null The values, or null when the token is already stored hashed.
	 */
	private static function hashedFeedValues(array $row, ?string $expiry): ?array {
		$token = (string)$row['token'];
		if (self::isStoredForm(token: $token) === true) {
			return null;
		}

		return ['token' => hash('sha256', $token)] + self::defaultedExpiry(current: $row['expires_at'], expiry: $expiry);
	}//end hashedFeedValues()

	/**
	 * The expiry to set on a feed: the default when the feed never expires, otherwise nothing.
	 *
	 * @param mixed       $current The feed's stored expiry, null when it never expires.
	 * @param string|null $expiry  The default expiry, or null for none.
	 *
	 * @return array<string, string> The `expires_at` value to write, or an empty array.
	 */
	private static function defaultedExpiry(mixed $current, ?string $expiry): array {
		if ($current === null && $expiry !== null) {
			return ['expires_at' => $expiry];
		}

		return [];
	}//end defaultedExpiry()

	/**
	 * Whether a stored feed token is already a SHA-256 hex digest (a minted token is 43 characters).
	 *
	 * @param string $token The stored token.
	 *
	 * @return bool
	 */
	private static function isStoredForm(string $token): bool {
		return strlen($token) === 64 && ctype_xdigit($token) === true;
	}//end isStoredForm()

	/**
	 * When a never-expiring token now expires, or null when the default is no expiry.
	 *
	 * @return string|null The expiry as a database datetime.
	 */
	private function defaultExpiry(): ?string {
		$seconds = $this->config->getValueInt(
			'openregister',
			ProcessSettingKeysInterface::FEED_TOKEN_TTL_KEY,
			ProcessSettingKeysInterface::FEED_TOKEN_TTL_SECONDS
		);
		if ($seconds <= 0) {
			return null;
		}

		return (new DateTime())->modify('+' . $seconds . ' seconds')->format('Y-m-d H:i:s');
	}//end defaultExpiry()

	/**
	 * Every row of a table, with the given columns; none when the table does not exist yet.
	 *
	 * @param string             $table   The table.
	 * @param array<int, string> $columns The columns.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $table, array $columns): array {
		if ($this->db->tableExists($table) === false) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select(...$columns)->from($table);
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end rows()

	/**
	 * Write values to one row.
	 *
	 * @param string                                             $table  The table.
	 * @param array{id: int, values: array<string, string>} $change The row id and its new values, column => value.
	 *
	 * @return void
	 */
	private function updateRow(string $table, array $change): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($table);
		foreach ($change['values'] as $column => $value) {
			$qb->set($column, $qb->createNamedParameter($value));
		}

		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter($change['id'], IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}//end updateRow()
}//end class
