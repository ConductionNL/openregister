<?php

/**
 * The merged activity feed of one object as the caller may read it.
 *
 * Reads the object with the caller's rights first (a caller who may not read
 * it gets nothing, so the feed never confirms that an object exists), decides
 * the visibility filter from the caller's rights (a caller without `update`
 * gets the public view whatever it asks for), and hands the merge the
 * criteria the query names. The export writes exactly the rows it is given
 * and re-queries nothing, so the file cannot disagree with the screen.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-activity/spec.md#requirement-blended-feed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * One object's merged feed and its CSV export, scoped to the caller.
 *
 * @spec openspec/specs/integration-activity/spec.md#requirement-blended-feed
 */
class ActivityFeedReader {

	/**
	 * Reads the query into merge options. It holds no state, so the reader builds it.
	 *
	 * @var ActivityFeedCriteria
	 */
	private readonly ActivityFeedCriteria $criteria;

	/**
	 * Constructor.
	 *
	 * @param ActivityFeedService                $feed          Builds the merged page.
	 * @param ActivityFeedExport                 $export        Writes rows as CSV.
	 * @param ObjectOperationsInterface          $objectService Reads the object with the caller's rights.
	 * @param ObjectTimelineInterface            $visibility    Decides which rows this caller may see.
	 */
	public function __construct(
		private readonly ActivityFeedService $feed,
		private readonly ActivityFeedExport $export,
		private readonly ObjectOperationsInterface $objectService,
		private readonly ObjectTimelineInterface $visibility,
	) {
		$this->criteria = new ActivityFeedCriteria();
	}//end __construct()

	/**
	 * One page of the object's feed, or null when the caller may not read the object.
	 *
	 * @param ActivityFeedObject  $address The register, schema and id the caller named.
	 * @param array<string,mixed> $query   `limit`, `kinds`, `reads`, `actor`, `from`, `until`, `cursor`, `visibility`.
	 *
	 * @return array<string,mixed>|null {results, nextCursor, cursor, counts, degraded, visibility, canSetVisibility}
	 *
	 * @spec openspec/specs/integration-activity/spec.md#requirement-every-merged-feed-row-carries-a-visibility-and-the-feed-filters-on-it
	 */
	public function page(ActivityFeedObject $address, array $query): ?array {
		$object = $this->readObject(address: $address);
		if ($object === null) {
			return null;
		}

		$filter = $this->visibility->effectiveFilter(object: $object, requested: self::requestedVisibility(query: $query));
		$page   = $this->feed->page(
			object: new ActivityFeedObject(register: $address->register, schema: $address->schema, id: (string)$object->getUuid()),
			options: $this->criteria->fromQuery(query: $query, visibility: $filter)
		);

		return self::pageAnswer(
			page: $page,
			visibility: ['visibility' => $filter, 'canSetVisibility' => $this->visibility->mayManage(object: $object)]
		);
	}//end page()

	/**
	 * The visibility the `visibility` parameter asks for, or null when it asks none.
	 *
	 * @param array<string,mixed> $query The query parameters.
	 *
	 * @return string|null
	 */
	private static function requestedVisibility(array $query): ?string {
		$requested = trim((string)($query['visibility'] ?? ''));
		if ($requested === '') {
			return null;
		}

		return $requested;
	}//end requestedVisibility()

	/**
	 * One page of the feed as the caller gets it: the rows, the cursors, the counts and the visibility.
	 *
	 * @param array<string,mixed> $page       The merged page: rows, nextCursor, counts, degraded.
	 * @param array<string,mixed> $visibility The effective `visibility` filter and `canSetVisibility`.
	 *
	 * @return array<string,mixed>
	 */
	private static function pageAnswer(array $page, array $visibility): array {
		return [
			'results' => $page['rows'],
			'nextCursor' => $page['nextCursor'],
			'cursor' => $page['nextCursor'],
			'counts' => $page['counts'],
			'degraded' => $page['degraded'],
		] + $visibility;
	}//end pageAnswer()

	/**
	 * The given rows as CSV, or null when the caller may not read the object.
	 *
	 * @param ActivityFeedObject $address The register, schema and id the caller named.
	 * @param array<mixed>       $rows    The rows the caller has on screen; non-rows are skipped.
	 *
	 * @return array{name:string,csv:string}|null The file name and the CSV.
	 *
	 * @spec openspec/specs/integration-activity/spec.md#requirement-the-feed-filters-by-kind-and-period-and-exports
	 */
	public function csv(ActivityFeedObject $address, array $rows): ?array {
		$object = $this->readObject(address: $address);
		if ($object === null) {
			return null;
		}

		return [
			'name' => 'activity-'.$object->getUuid().'.csv',
			'csv' => $this->export->toCsv(rows: array_values(array_filter($rows, 'is_array'))),
		];
	}//end csv()

	/**
	 * The object, read with the caller's rights; null when absent or not readable.
	 *
	 * @param ActivityFeedObject $address The register, schema and id the caller named.
	 *
	 * @return ObjectEntity|null The object.
	 */
	private function readObject(ActivityFeedObject $address): ?ObjectEntity {
		$this->objectService->setRegister($address->register);
		$this->objectService->setSchema($address->schema);
		$this->objectService->setObject($address->id);

		try {
			return $this->objectService->getObject();
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end readObject()
}//end class
