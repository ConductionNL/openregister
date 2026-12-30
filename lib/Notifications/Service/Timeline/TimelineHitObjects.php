<?php

/**
 * TimelineHitObjects: the object a timeline search hit sits on, read as the caller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Timeline
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Timeline;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the objects timeline entry hits sit on, under the caller's own access.
 *
 * The object access check of a timeline search is resolved per object, after
 * the statement, through the same object read every other caller goes through;
 * an object resolves once per request, however many of its entries matched.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Timeline
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
class TimelineHitObjects {

	/**
	 * Objects already resolved this request, keyed by uuid.
	 *
	 * The value is the object when the caller may read it and FALSE when they
	 * may not, so a refusal is remembered as firmly as an admission: without
	 * that, a search matching forty entries on one forbidden case would run
	 * forty identical refused reads.
	 *
	 * @var array<string, ObjectEntity|false>
	 */
	private array $resolved = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Reads each hit's object under the caller's own access.
	 * @param LoggerInterface           $logger  Logs a dropped hit.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve one hit's object under the caller's own access, once per request.
	 *
	 * A read that throws or answers null is a refusal, and the refusal is
	 * REMEMBERED: the caller may not read this object, and asking again inside
	 * the same search would only produce the same answer more slowly.
	 *
	 * @param string $objectUuid The object a hit sits on.
	 *
	 * @return ObjectEntity|null The object, or null when the caller may not read it.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function objectFor(string $objectUuid): ?ObjectEntity {
		if ($objectUuid === '') {
			return null;
		}

		if (array_key_exists($objectUuid, $this->resolved) === false) {
			$this->resolved[$objectUuid] = ($this->readAsCaller(objectUuid: $objectUuid) ?? false);
		}

		$known = $this->resolved[$objectUuid];
		if ($known === false) {
			return null;
		}

		return $known;
	}//end objectFor()

	/**
	 * Read the object under the caller's own access; a read that throws is a refusal.
	 *
	 * @param string $objectUuid The object a hit sits on.
	 *
	 * @return ObjectEntity|null The object, or null when the caller may not read it.
	 */
	private function readAsCaller(string $objectUuid): ?ObjectEntity {
		try {
			return $this->objects->find(
				id: $objectUuid,
				options: new ObjectFindOptions(render: false, audit: false),
				_rbac: true,
				_multitenancy: true
			);
		} catch (Throwable $e) {
			$this->logger->debug('[TimelineEntrySearchService] Entry hit on object ' . $objectUuid . ' dropped; the searcher may not read it');
			return null;
		}
	}//end readAsCaller()
}//end class
