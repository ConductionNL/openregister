<?php

/**
 * OpenRegister ActivityEntriesQuery
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ActivityEntriesOptions;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\ActivityFilter;
use OCA\OpenRegister\Service\ActivityFilterServiceInterface;
use OCP\IRequest;

/**
 * The activity feed query one request asks for: the type, actor, date and
 * cursor filter, the page size, the requested visibility and the `object`
 * dropdown parameter, read from the request parameters.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class ActivityEntriesQuery {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request whose parameters are read.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The page of one object's activity entries the request asks for, in one visibility.
	 *
	 * @param ActivityFilterServiceInterface $service    The activity filter service.
	 * @param array{uuid: string, visibility: string|null} $object The object's uuid and the visibility served.
	 *
	 * @return array{results: array, total: int, nextCursor: int|null} The page.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function entries(ActivityFilterServiceInterface $service, array $object): array {
		return $service->getActivityEntries(
			filter: $this->filter(objectUuid: $object['uuid']),
			options: new ActivityEntriesOptions(limit: (int)$this->request->getParam('limit', 100), visibility: $object['visibility'])
		);
	}//end entries()

	/**
	 * The visibility the request asks for, or null when it names none.
	 *
	 * @return string|null The requested visibility.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function visibility(): ?string {
		return $this->nullableString(name: 'visibility');
	}//end visibility()

	/**
	 * The object the `object` query param names as `{register}/{schema}/{id}`, or null when it is malformed.
	 *
	 * @return ObjectRef|null The object reference.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function objectParam(): ?ObjectRef {
		$parts = explode('/', (string)$this->request->getParam('object', ''));
		if (count($parts) !== 3 || in_array('', $parts, true) === true) {
			return null;
		}

		return new ObjectRef(register: $parts[0], schema: $parts[1], id: $parts[2]);
	}//end objectParam()

	/**
	 * The type, actor, date and cursor filter the request asks for on one object.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return ActivityFilter The filter.
	 */
	private function filter(string $objectUuid): ActivityFilter {
		$entries = new ActivityFilter(
			objectUuid: $objectUuid,
			type: $this->nullableString(name: 'type'),
			actor: $this->nullableString(name: 'actor'),
			after: $this->nullableInt(name: 'after')
		);

		return $entries->withCursor(cursor: $this->nullableInt(name: 'cursor'));
	}//end filter()

	/**
	 * Read a request param as a trimmed non-empty string, or null.
	 *
	 * @param string $name Param name.
	 *
	 * @return string|null
	 */
	private function nullableString(string $name): ?string {
		$value = $this->request->getParam($name);
		if ($value === null) {
			return null;
		}

		$value = trim((string)$value);
		if ($value === '') {
			return null;
		}

		return $value;
	}//end nullableString()

	/**
	 * Read a request param as an int, or null when absent/empty.
	 *
	 * @param string $name Param name.
	 *
	 * @return int|null
	 */
	private function nullableInt(string $name): ?int {
		$value = $this->request->getParam($name);
		if ($value === null || $value === '') {
			return null;
		}

		return (int)$value;
	}//end nullableInt()
}//end class
