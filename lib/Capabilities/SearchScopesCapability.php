<?php

/**
 * SearchScopesCapability — advertise the search scopes available to the
 * current user through Nextcloud's `/ocs/v2.php/cloud/capabilities` endpoint.
 *
 * A consuming app renders its scope chips from this block, not from a copy of
 * its own (content-search-index D-2).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Capabilities
 * @package  OCA\OpenRegister\Capabilities
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-accepts-scopes-and-advertises-them
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Capabilities;

use OCA\OpenRegister\Kernel\Contracts\Search\SearchScopesInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\Capabilities\ICapability;
use OCP\Capabilities\IInitialStateExcludedCapability;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;

/**
 * OCS capability listing the scopes the unified search provider accepts for this user.
 *
 * 🔑 THE SCOPES ARE THE USER'S, NOT THE INSTANCE'S. A schema the reader may not
 * read is not offered, and neither is a register or app whose only searchable
 * schemas are such schemas: a chip for it would answer an empty page, and its
 * name alone tells the reader the data exists. A permission check that throws
 * keeps the schema out (fail closed). The search itself still filters every
 * row; this list only decides which chips to draw.
 *
 * 🔑 `files` IS NOT OFFERED YET. The provider parses it, but no hit carries a
 * `kind` until file hits ship (content-search-index task 1.1), so the chip
 * would narrow nothing. It joins the list together with the hits it keeps.
 *
 * Excluded from the initial state Nextcloud renders into every page: the list
 * costs a permission check per searchable schema, which only a client that
 * draws search chips should pay for.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-accepts-scopes-and-advertises-them
 */
class SearchScopesCapability implements ICapability, IInitialStateExcludedCapability {
	/**
	 * Contract version of the `openregister.search` capability shape.
	 *
	 * @var int
	 */
	public const CONTRACT_VERSION = 1;

	/**
	 * The files-only scope; the same value as Search\SearchScopes::FILES (restated:
	 * Capabilities is Platform and may not name the Search component, ADR-013).
	 *
	 * @var string
	 */
	private const FILES_SCOPE = 'files';

	/**
	 * The unified search provider the scopes are for.
	 *
	 * @var string
	 */
	public const PROVIDER_ID = 'openregister_objects';

	/**
	 * The provider filter the scopes travel in, comma separated.
	 *
	 * @var string
	 */
	public const FILTER = 'scopes';

	/**
	 * The provider filter one provider identity travels in.
	 *
	 * @var string
	 */
	public const PROVIDER_FILTER = 'provider';

	/**
	 * Constructor.
	 *
	 * @param SearchScopesInterface    $scopes      The searchable schemas described the way a scope names them.
	 * @param PermissionCheckInterface $permissions Whether the current user may read a schema.
	 * @param IUserSession             $userSession The current user; nobody signed in is offered nothing.
	 * @param LoggerInterface          $logger      Where a permission check that fails is reported.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SearchScopesInterface $scopes,
		private readonly PermissionCheckInterface $permissions,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Expose the scopes the current user may search in.
	 *
	 * @inheritDoc
	 *
	 * @return array{openregister: array{search: array{
	 *     contractVersion: int, provider: string, filter: string, scopes: array<int, array<string, string>>,
	 *     providerFilter: string, providers: array<int, array{id: string, name: string, order: int}>
	 * }}}
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-accepts-scopes-and-advertises-them
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	#[\Override]
	public function getCapabilities(): array {
		$readable = $this->readableRows();

		return [
			'openregister' => [
				'search' => [
					'contractVersion' => self::CONTRACT_VERSION,
					'provider' => self::PROVIDER_ID,
					'filter' => self::FILTER,
					'scopes' => $this->availableScopes(rows: $readable),
					'providerFilter' => self::PROVIDER_FILTER,
					// The identities owning a schema the reader may read, for the
					// same reason an app scope is offered only then.
					'providers' => $this->scopes->providers(rows: $readable),
				],
			],
		];
	}//end getCapabilities()

	/**
	 * The described schemas the current user may read; nobody signed in reads none.
	 *
	 * @return array<int, array<string, mixed>> The readable rows of the scope catalog.
	 */
	private function readableRows(): array {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null) {
			return [];
		}

		$readable = [];
		foreach ($this->scopes->describe() as $row) {
			if ($this->mayRead(row: $row, userId: $userId) === true) {
				$readable[] = $row;
			}
		}

		return $readable;
	}//end readableRows()

	/**
	 * The scopes of the schemas the current user may read: apps, then registers, then schemas.
	 *
	 * Each scope appears once, even when several schemas lead to it. A schema
	 * slug used in two registers is one `schema:` scope, because the provider
	 * reads it as one.
	 *
	 * @param array<int, array<string, mixed>> $rows The readable rows.
	 *
	 * @return array<int, array<string, string>> The scopes, each with its `id`, `type`, `value` and `label`.
	 */
	private function availableScopes(array $rows): array {
		$found = self::foundScopes(rows: $rows);

		$offered = array_merge(
			self::sorted(scopes: $found['app']),
			self::sorted(scopes: $found['register']),
			self::sorted(scopes: $found['schema'])
		);

		// `files` keeps only file hits, so it is offered once there is something readable to keep them from.
		if ($offered !== []) {
			$offered[] = ['id' => self::FILES_SCOPE, 'type' => self::FILES_SCOPE, 'value' => self::FILES_SCOPE, 'label' => self::FILES_SCOPE];
		}

		return $offered;
	}//end availableScopes()

	/**
	 * The app, register and schema scopes the rows name, each once, keyed by type and value.
	 *
	 * @param array<int, array<string, mixed>> $rows The readable schema rows.
	 *
	 * @return array{
	 *     app: array<string, array<string, string>>,
	 *     register: array<string, array<string, string>>,
	 *     schema: array<string, array<string, string>>
	 * }
	 */
	private static function foundScopes(array $rows): array {
		$found = ['app' => [], 'register' => [], 'schema' => []];
		foreach ($rows as $row) {
			$found = self::withRow(found: $found, row: $row);
		}

		return $found;
	}//end foundScopes()

	/**
	 * The scopes found so far plus one row's apps, register and schema; the first label of each scope stays.
	 *
	 * @param array<string, array<string, array<string, string>>> $found The scopes found so far, by kind (app, register, schema) and value.
	 * @param array<string, mixed>                                $row   One readable schema row.
	 *
	 * @return array<string, array<string, array<string, string>>> The scopes by kind and value.
	 */
	private static function withRow(array $found, array $row): array {
		foreach ($row['apps'] as $app) {
			$found['app'][$app] = ($found['app'][$app] ?? self::scope(type: 'app', named: [$app, $app]));
		}

		$register = strtolower($row['register']);
		if ($register !== '') {
			$found['register'][$register] = ($found['register'][$register] ?? self::scope(type: 'register', named: [$register, $row['registerTitle']]));
		}

		$schema = strtolower($row['slug']);
		if ($schema !== '') {
			$found['schema'][$schema] = ($found['schema'][$schema] ?? self::scope(type: 'schema', named: [$schema, $row['title']]));
		}

		return $found;
	}//end withRow()

	/**
	 * Whether the current user may read a schema; a check that throws answers no.
	 *
	 * @param array{id: int, schema: \OCA\OpenRegister\Db\Schema} $row    One described schema.
	 * @param string                                             $userId The current user.
	 *
	 * @return bool True when the schema may be offered.
	 */
	private function mayRead(array $row, string $userId): bool {
		try {
			return $this->permissions->hasPermission(ask: (new PermissionAsk(schema: $row['schema'], action: 'read'))
				->askedBy(userId: $userId, objectOwner: null));
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[SearchScopesCapability] Read check failed for schema {schema}; its scopes are not offered: {error}',
				['schema' => $row['id'], 'error' => $e->getMessage()]
			);

			return false;
		}
	}//end mayRead()

	/**
	 * One advertised scope.
	 *
	 * @param string        $type  `app`, `register` or `schema`.
	 * @param array<string> $named The value (the app id or slug, in lower case as the provider reads it) and
	 *                             its label (what a chip shows; the value when nothing better is known).
	 *
	 * @psalm-param array{0: string, 1: string} $named
	 *
	 * @return array<string, string> The scope.
	 */
	private static function scope(string $type, array $named): array {
		[$value, $label] = $named;
		if ($label === '') {
			$label = $value;
		}

		return ['id' => $type.':'.$value, 'type' => $type, 'value' => $value, 'label' => $label];
	}//end scope()

	/**
	 * The scopes of one type, ordered by value so the list does not move between calls.
	 *
	 * @param array<string, array<string, string>> $scopes The scopes keyed by value.
	 *
	 * @return array<int, array<string, string>> The scopes.
	 */
	private static function sorted(array $scopes): array {
		ksort($scopes, SORT_STRING);

		return array_values($scopes);
	}//end sorted()
}//end class
