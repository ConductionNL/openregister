<?php

/**
 * KvkProvider — company lookup against the Dutch KvK Handelsregister,
 * exposed through the IntegrationProvider contract.
 *
 * Storage strategy is `external` (AD-4 / AD-22): there is no local link
 * table — this is a stateless, read-only company-lookup leaf. Every
 * upstream call is delegated to {@see ExternalIntegrationRouter}, which
 * resolves the declared OpenConnector source (`kvk`), makes the call, and
 * surfaces structured failures via {@see ProviderUnavailableException}
 * (AD-23). The provider never carries an HTTP client and never handles
 * credentials — the KvK API key lives on the OpenConnector `kvk` source
 * (`auth: apikey`, an `apikey` request header — AD-15).
 *
 * Centralises pipelinq's bespoke `OCA\Pipelinq\Service\KvkApiClient`
 * (base URL + API key) onto the canonical OR/OpenConnector path (ADR-022).
 * The Dutch→prospect field mapping stays in the consuming app
 * (pipelinq `KvkResultMapper`); this leaf round-trips the raw KvK JSON
 * exactly as the source returns it.
 *
 * Surfaces two read operations on top of the registry contract:
 *   - {@see lookupByKvkNumber()} — GET a single company by KvK number
 *     (KvK `/v2/vestigingsprofielen/{vestigingsnummer}` style profiles
 *     are operator-dependent; this leaf hits the source's base path with
 *     the KvK number so the source mapping picks the profile endpoint).
 *   - {@see searchCompanies()} — GET the KvK `/zoeken` search by free text.
 * Both degrade null-safely to `{ unavailable, cause }` rather than throwing.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-company-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use OCA\OpenRegister\Support\FleetAppId;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * KvK company-lookup integration provider — external, OpenConnector-backed.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Composes the external
 *   router + app manager + l10n + logger + the ProviderUnavailableException
 *   cause vocabulary; each is required for the degrade-don't-throw lookup
 *   surface (AD-23).
 */
class KvkProvider extends AbstractIntegrationProvider implements KvkLookupInterface {

	use ConnectorRoutedProviderTrait;
	use CompanyLookupCalls;

	/**
	 * OpenConnector source id this provider routes through.
	 *
	 * @var string
	 */
	public const SOURCE_ID = 'kvk';

	/**
	 * The search path of the source.
	 *
	 * @var string
	 */
	private const SEARCH_PATH = 'zoeken';

	/**
	 * The source's query param of each registry filter.
	 *
	 * @var array<string,string>
	 */
	private const LIST_PARAMS = ['_search' => 'naam', '_limit' => 'aantal', '_page' => 'pagina'];

	/**
	 * NC app that must be installed for this integration to function
	 * (it carries the OpenConnector source + credentials).
	 *
	 * @var string
	 */
	// The connector answers to `integriq` on development and `openconnector`
	// on beta/main; FleetAppId holds both spellings, so this names the app
	// rather than one spelling of it. Never compare it to an id directly —
	// go through FleetAppId, or the comparison is false on half the fleet.
	private const REQUIRED_APP = 'integriq';

	/**
	 * Constructor.
	 *
	 * @param ConnectorRouting     $routing      The router, app manager and localisation.
	 * @param LoggerInterface      $logger       Logger for degraded paths.
	 * @param KvkMockRegister|null $mockRegister The seeded mock KvK register, read when the source is
	 *                                           flagged `mock` or no source is usable.
	 *
	 * @return void
	 */
	public function __construct(
		ConnectorRouting $routing,
		private LoggerInterface $logger,
		private ?KvkMockRegister $mockRegister = null,
	) {
		$this->useRouting(routing: $routing);
	}//end __construct()

	/**
	 * Stable provider id (matches the OpenConnector source name).
	 *
	 * @return string
	 */
	#[\Override]
	public function getId(): string {
		return 'kvk';
	}//end getId()

	/**
	 * Human-readable label shown in the admin UI.
	 *
	 * @return string
	 */
	#[\Override]
	public function getLabel(): string {
		return $this->l10n->t('KvK company register');
	}//end getLabel()

	/**
	 * MDI icon name for the tab / widget.
	 *
	 * @return string
	 */
	#[\Override]
	public function getIcon(): string {
		return 'OfficeBuilding';
	}//end getIcon()

	/**
	 * List companies matching a free-text query — the registry read-path.
	 *
	 * This leaf is object-independent (company lookup is not bound to an OR
	 * object), so the register/schema/objectId context is ignored; the
	 * `_search` filter carries the query. Mirrors the KvK `/zoeken` surface
	 * pipelinq's `KvkApiClient::search()` hits. Returns a flat list of raw
	 * KvK result rows; the consumer maps them (pipelinq `KvkResultMapper`).
	 *
	 * @param ObjectRef $ref The owning object: register, schema and uuid.
	 * @param array<string,mixed> $filters `_search` (query), `_limit`, `_page`.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @throws ProviderUnavailableException When the source is missing/down —
	 *                                      the controller maps the cause.
	 *
	 * @spec openspec/specs/integration-company-lookup/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) register/schema/objectId
	 *   are mandated by the IntegrationProvider contract; this leaf is
	 *   object-independent so they are intentionally unused.
	 */
	public function list(ObjectRef $ref, array $filters = []): array {
		if ($this->answersFromMockRegister() === true) {
			return $this->mockRegister->search(
				text: (string)($filters['_search'] ?? ''),
				asked: new MockRegisterPage(limit: (int)($filters['_limit'] ?? 25), page: (int)($filters['_page'] ?? 1))
			);
		}

		return $this->extractRows(response: $this->askRegister(query: $this->listQuery(filters: $filters)));
	}//end list()

	/**
	 * Look up a single company by its KvK number.
	 *
	 * Hits the source's `/zoeken?kvkNummer={n}` surface (the same search
	 * endpoint pipelinq's `KvkApiClient` uses, filtered to one number) and
	 * returns the raw KvK rows. Degrades null-safely to
	 * `{ unavailable, cause }` rather than throwing, so a consuming app
	 * never fatals on a missing/down source (AD-23).
	 *
	 * @param string $kvkNumber The 8-digit KvK number.
	 *
	 * @return array<string,mixed> `{ results, total }` on success, or
	 *                             `{ unavailable, cause, results, total }`
	 *                             when the source is unconfigured/down.
	 *
	 * @spec openspec/specs/integration-company-lookup/spec.md
	 */
	#[\Override]
	public function lookupByKvkNumber(string $kvkNumber): array {
		$kvkNumber = trim($kvkNumber);
		if ($kvkNumber === '') {
			return ['results' => [], 'total' => 0];
		}

		$run = new CompanyLookupRun(operation: 'KvkProvider::lookupByKvkNumber');
		if ($this->answersFromMockRegister() === true) {
			return $run->found(rows: $this->mockRegister->byNumber(kvkNumber: $kvkNumber));
		}

		return $this->lookup(query: ['kvkNummer' => $kvkNumber], run: $run);
	}//end lookupByKvkNumber()

	/**
	 * Free-text company search against the KvK Handelsregister.
	 *
	 * Object-independent read surface a consuming app uses to find companies
	 * by name (or other KvK search criteria carried in `$criteria`). Degrades
	 * null-safely to `{ unavailable, cause }` rather than throwing (AD-23).
	 *
	 * @param CompanySearch $search The text, paging (limit clamped 1..100, page >= 1) and extra
	 *                             KvK query params (e.g. `plaats`, `type`, `sbiHoofdActiviteit`).
	 *
	 * @return array<string,mixed> `{ results, total, limit, page }` on
	 *                             success, or `{ unavailable, cause, ... }`
	 *                             when the source is unconfigured/down.
	 *
	 * @spec openspec/specs/integration-company-lookup/spec.md
	 */
	#[\Override]
	public function searchCompanies(CompanySearch $search): array {
		$run = $search->run(operation: 'KvkProvider::searchCompanies');
		if ($this->answersFromMockRegister() === true) {
			return $run->found(rows: $this->mockRegister->search(text: $search->text(), asked: new MockRegisterPage(limit: $run->limit, page: $run->page)));
		}

		return $this->lookup(query: self::searchParams(search: $search, run: $run), run: $run);
	}//end searchCompanies()

	/**
	 * The KvK query parameters of a free-text search: its criteria, the name and the paging.
	 *
	 * @param CompanySearch    $search The search.
	 * @param CompanyLookupRun $run    The run, holding the clamped limit and page.
	 *
	 * @return array<string, mixed> The query parameters.
	 */
	private static function searchParams(CompanySearch $search, CompanyLookupRun $run): array {
		$params = $search->criteria;
		if ($search->text() !== '') {
			$params['naam'] = $search->text();
		}

		$params['aantal'] = (string)$run->limit;
		$params['pagina'] = (string)$run->page;

		return $params;
	}//end searchParams()

	/**
	 * Whether a lookup is answered from the seeded mock register instead of the source.
	 *
	 * It is, when the instance carries the mock KvK register and the source is
	 * flagged `mock` (a canned body cannot answer a lookup by number), or no
	 * source is usable at all: the connector is not installed or declares no
	 * `kvk` source. A real, configured source is never bypassed.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
	 */
	private function answersFromMockRegister(): bool {
		if ($this->mockRegister === null) {
			return false;
		}

		return $this->sourceAnswersFromMock() === true && $this->mockRegister->isInstalled() === true;
	}//end answersFromMockRegister()

	/**
	 * Whether the source hands lookups to the mock register: it is flagged `mock`, or
	 * the connector is not installed or declares no `kvk` source. Any other failure: no.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
	 */
	private function sourceAnswersFromMock(): bool {
		try {
			return (($this->router->sourceConfiguration(provider: $this)['mock'] ?? false) === true);
		} catch (ProviderUnavailableException $e) {
			return in_array(
				$e->getCause(),
				[ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN, ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING],
				true
			);
		} catch (Throwable) {
			return false;
		}
	}//end sourceAnswersFromMock()

	/**
	 * Pull the result rows out of a KvK response envelope. KvK wraps search
	 * hits under `resultaten`; a bare list is used as-is; anything else
	 * yields an empty list (rather than iterating the envelope's scalars as
	 * if they were rows).
	 *
	 * @param array<string,mixed> $response Decoded source response.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function extractRows(array $response): array {
		if (is_array($response['resultaten'] ?? null) === true) {
			return $this->rowsOf(entries: $response['resultaten']);
		}

		if (array_is_list($response) === true) {
			return $this->rowsOf(entries: $response);
		}

		return [];
	}//end extractRows()
}//end class
