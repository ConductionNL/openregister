<?php

/**
 * OpenRegister ActivityLinksController services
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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Service\ActivityFilterServiceInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ActivityEntriesOptions;
use OCA\OpenRegister\Service\ActivityFilter;
use OCP\IRequest;

/**
 * The collaborators of ActivityLinksController, wired by DI autowiring.
 *
 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
 */
final class ActivityLinksControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param ActivityFilterServiceInterface $filterService Backing service.
	 * @param ObjectOperationsInterface $objectService OR object resolver.
	 * @param ObjectTimelineInterface            $visibility Internal/public filter for the feed.
	 * @param LoggerInterface|null $logger Logs the detail of a failed request (optional for older wiring).
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function __construct(
		public readonly ActivityFilterServiceInterface $filterService,
		public readonly ObjectOperationsInterface $objectService,
		public readonly ObjectTimelineInterface $visibility,
		public readonly ?LoggerInterface $logger = null,
	) {
	}//end __construct()

	/**
	 * The type, actor, date and cursor filter the request asks for on one object.
	 *
	 * @param IRequest $request    The request.
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return ActivityFilter The filter.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function filterFrom(IRequest $request, string $objectUuid): ActivityFilter {
		$entries = new ActivityFilter(
			objectUuid: $objectUuid,
			type: $this->stringParam(request: $request, name: 'type'),
			actor: $this->stringParam(request: $request, name: 'actor'),
			after: self::intParam(request: $request, name: 'after')
		);

		return $entries->withCursor(cursor: self::intParam(request: $request, name: 'cursor'));
	}//end requestedFilter()

	/**
	 * How many entries to read (`limit`, default 100) and which visibility to serve.
	 *
	 * @param IRequest    $request    The request.
	 * @param string|null $visibility The effective visibility filter.
	 *
	 * @return ActivityEntriesOptions The options.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function optionsFrom(IRequest $request, ?string $visibility): ActivityEntriesOptions {
		return new ActivityEntriesOptions(limit: (int)$request->getParam('limit', 100), visibility: $visibility);
	}//end optionsFrom()

	/**
	 * Read a request param as a trimmed non-empty string, or null.
	 *
	 * @param IRequest $request The request.
	 * @param string $name Param name.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function stringParam(IRequest $request, string $name): ?string {
		$value = trim((string)($request->getParam($name) ?? ''));
		if ($value === '') {
			return null;
		}

		return $value;
	}//end stringParam()

	/**
	 * Read a request param as an int, or null when absent/empty.
	 *
	 * @param IRequest $request The request.
	 * @param string $name Param name.
	 *
	 * @return int|null
	 */
	private static function intParam(IRequest $request, string $name): ?int {
		$value = $request->getParam($name);
		if ($value === null || $value === '') {
			return null;
		}

		return (int)$value;
	}//end nullableInt()
}//end class
