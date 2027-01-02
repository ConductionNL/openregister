<?php

/**
 * XwikiPageBrowser — the remote xWiki page picker and free-text search.
 *
 * Browses and searches the remote xWiki pages through the XwikiProvider
 * (OpenConnector-routed) and answers with the unconfigured-source descriptor
 * when the source is missing or the upstream is down. Split out of
 * XwikiLinkService so the link service keeps to linking and unlinking.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 * @link    https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Closure;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\Providers\XwikiProvider;
use OCP\ICache;
use OCP\ICacheFactory;
use Throwable;

/**
 * Picker and search answers over the remote xWiki pages.
 */
class XwikiPageBrowser {

	/**
	 * Seconds a page search answer is reused, per user and query.
	 */
	private const SEARCH_CACHE_TTL = 60;

	/**
	 * Constructor.
	 *
	 * @param Closure                     $providerResolver Returns the XwikiProvider, or null when it is unavailable.
	 * @param LinkServiceRuntimeInterface $runtime          The current user and the logger.
	 * @param ICacheFactory|null          $cacheFactory     Distributed cache for page search answers; none disables it.
	 */
	public function __construct(
		private readonly Closure $providerResolver,
		private readonly LinkServiceRuntimeInterface $runtime,
		private readonly ?ICacheFactory $cacheFactory=null,
	) {
	}//end __construct()

	/**
	 * Build the unconfigured-source descriptor that mirrors the
	 * XwikiProvider 503-with-cause pattern.
	 *
	 * @param string $cause One of the ProviderUnavailableException CAUSE_* values.
	 *
	 * @return array{unavailable: bool, cause: string, results: array<int,mixed>, total: int}
	 */
	public function unavailableState(string $cause): array {
		return [
			'unavailable' => true,
			'cause' => $cause,
			'results' => [],
			'total' => 0,
		];
	}//end unavailableState()

	/**
	 * Browse the remote xWiki pages available to link (picker source).
	 *
	 * @param string|null $search Optional title/reference substring filter.
	 *
	 * @return array<string,mixed> `{ results, total }` on success, or
	 *                             `{ unavailable, cause, results, total }`
	 *                             when the source is unconfigured/down.
	 */
	public function availablePages(?string $search=null): array {
		$filters = [];
		if ($search !== null && $search !== '') {
			$filters['_search'] = $search;
		}

		$outcome = $this->browse(filters: $filters, caller: 'getAvailablePages');
		if ($outcome['cause'] !== null) {
			return $this->unavailableState(cause: $outcome['cause']);
		}

		return ['results' => $outcome['results'], 'total' => count($outcome['results'])];
	}//end availablePages()

	/**
	 * Free-text search of the remote xWiki knowledge base.
	 *
	 * @param ListQuery $query The search text, limit (clamped 1..100) and offset (clamped >= 0; none is 0).
	 *
	 * @return array<string,mixed> `{ results, total, limit, offset }`, or the unconfigured-source descriptor.
	 */
	public function search(ListQuery $query): array {
		$page = new ListQuery(limit: max(1, min(100, $query->limit)), offset: max(0, ($query->offset ?? 0)), search: $query->search);

		$cache    = $this->searchCache();
		$cacheKey = $this->searchCacheKey(page: $page);
		$cached   = $cache?->get($cacheKey);
		if (is_array($cached) === true) {
			return $cached;
		}

		return $this->freshSearch(page: $page, cache: $cache);
	}//end search()

	/**
	 * Normalise a provider row into the info shape used by hydrateLink +
	 * the picker output.
	 *
	 * @param array<string,mixed> $row One normalised XwikiProvider row.
	 *
	 * @return array<string,mixed>
	 */
	public function normaliseRow(array $row): array {
		$reference = (string)($row['reference'] ?? $row['id'] ?? '');
		$title     = (string)($row['title'] ?? '');
		if ($title === '') {
			$title = $reference;
		}

		return [
			'reference' => $reference,
			'title' => $title,
			'space' => (string)($row['space'] ?? ''),
			'url' => $this->optionalUrl(url: $row['url'] ?? null),
		];
	}//end normaliseRow()

	/**
	 * Run the provider's browse/list path with an empty OR context and normalise the rows.
	 *
	 * @param array<string,mixed> $filters Provider list filters.
	 * @param string              $caller  Public method name, for the failure log line.
	 *
	 * @return array{cause: string|null, results: array<int,array<string,mixed>>} A null cause
	 *         with the rows on success, else the degradation cause and no rows.
	 */
	private function browse(array $filters, string $caller): array {
		$provider = ($this->providerResolver)();
		if ($provider === null) {
			return ['cause' => ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN, 'results' => []];
		}

		try {
			// Browse uses the same list() surface with empty OR context —
			// the OpenConnector source returns the matching remote pages.
			$rows = $provider->list(new ObjectRef(register: '', schema: '', id: ''), $filters);
		} catch (ProviderUnavailableException $e) {
			return ['cause' => $e->getCause(), 'results' => []];
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('XwikiLinkService::' . $caller . ' failed: ' . $e->getMessage());
			return ['cause' => ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN, 'results' => []];
		}

		return ['cause' => null, 'results' => $this->normaliseRows(rows: $rows)];
	}//end browse()

	/**
	 * Normalise the array rows of a provider list, skipping anything else.
	 *
	 * @param iterable<mixed> $rows Provider rows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function normaliseRows(iterable $rows): array {
		$out = [];
		foreach ($rows as $row) {
			if (is_array($row) === true) {
				$out[] = $this->normaliseRow(row: $row);
			}
		}

		return $out;
	}//end normaliseRows()

	/**
	 * Search the source; a full answer is cached, a degraded one is not.
	 *
	 * @param ListQuery   $page  The clamped search.
	 * @param ICache|null $cache The search cache, when there is one; the answer goes under the search's own key.
	 *
	 * @return array<string,mixed> `{ results, total, limit, offset }`, or the unconfigured-source descriptor.
	 */
	private function freshSearch(ListQuery $page, ?ICache $cache): array {
		// Object-independent browse/search: empty OR context.
		$outcome = $this->browse(filters: $this->searchFilters(page: $page), caller: 'searchPages');
		if ($outcome['cause'] !== null) {
			return $this->degraded(cause: $outcome['cause'], page: $page);
		}

		$result = ['results' => $outcome['results'], 'total' => count($outcome['results']), 'limit' => $page->limit, 'offset' => $page->offset];
		$cache?->set($this->searchCacheKey(page: $page), $result, self::SEARCH_CACHE_TTL);

		return $result;
	}//end freshSearch()

	/**
	 * The distributed cache for page search answers, or null when there is none.
	 *
	 * @return ICache|null
	 */
	private function searchCache(): ?ICache {
		if ($this->cacheFactory === null || $this->cacheFactory->isAvailable() === false) {
			return null;
		}

		return $this->cacheFactory->createDistributed('openregister-xwiki-search');
	}//end searchCache()

	/**
	 * The cache key of a page search: the user, because a source may answer per user, and the query.
	 *
	 * @param ListQuery $page The clamped query.
	 *
	 * @return string
	 */
	private function searchCacheKey(ListQuery $page): string {
		$userId = (string)($this->runtime->userSession()->getUser()?->getUID() ?? '');

		return hash('sha256', json_encode([$userId, $page->search, $page->limit, $page->offset], JSON_THROW_ON_ERROR));
	}//end searchCacheKey()

	/**
	 * Provider list filters for a free-text search page.
	 *
	 * @param ListQuery $page The clamped page; a blank search adds no search filter.
	 *
	 * @return array<string,mixed>
	 */
	private function searchFilters(ListQuery $page): array {
		$filters = ['_limit' => $page->limit, '_page' => ((int) floor($page->offset / $page->limit) + 1)];
		if ($page->search !== null && trim($page->search) !== '') {
			$filters['_search'] = trim($page->search);
		}

		return $filters;
	}//end searchFilters()

	/**
	 * Build the degraded search envelope — the unconfigured-source descriptor
	 * folded with the resolved limit/offset, so the search shape stays stable
	 * across the success + degraded paths (AD-23).
	 *
	 * @param string    $cause One of the ProviderUnavailableException CAUSE_* values.
	 * @param ListQuery $page  The clamped limit and offset.
	 *
	 * @return array<string,mixed>
	 */
	private function degraded(string $cause, ListQuery $page): array {
		$state = $this->unavailableState(cause: $cause);
		$state['limit'] = $page->limit;
		$state['offset'] = $page->offset;

		return $state;
	}//end degraded()

	/**
	 * A provider url as a string, or null when it is null or empty.
	 *
	 * @param mixed $url Raw url value.
	 *
	 * @return string|null
	 */
	private function optionalUrl(mixed $url): ?string {
		if ($url === null || $url === '') {
			return null;
		}

		return (string)$url;
	}//end optionalUrl()
}//end class
