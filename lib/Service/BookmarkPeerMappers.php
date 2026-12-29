<?php

/**
 * OpenRegister BookmarkPeerMappers
 *
 * NC Bookmarks' own mappers, resolved lazily so OR boots without the Bookmarks app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Lazily resolves NC Bookmarks' BookmarkMapper and TagMapper behind a
 * class_exists guard; a failed resolve is logged at debug and yields null.

 * NC Bookmarks classes are named as strings only: importing them would
 * break autoloading when Bookmarks is not installed.
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */
final class BookmarkPeerMappers {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container App container the Bookmarks mappers are resolved from.
	 * @param LinkServiceRuntimeInterface $runtime   Supplies the logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
	}//end __construct()

	/**
	 * Lazily resolve NC Bookmarks' BookmarkMapper behind a class_exists
	 * guard so OR boots cleanly without the Bookmarks app.
	 *
	 * @return \OCA\Bookmarks\Db\BookmarkMapper|null
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function bookmarkMapper(): ?object {
		if (class_exists('\OCA\Bookmarks\Db\BookmarkMapper') === false) {
			return null;
		}

		try {
			return $this->container->get('\OCA\Bookmarks\Db\BookmarkMapper');
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('resolveBookmarkMapper failed: ' . $e->getMessage());
			return null;
		}
	}//end bookmarkMapper()

	/**
	 * Lazily resolve NC Bookmarks' TagMapper behind a class_exists guard.
	 *
	 * @return \OCA\Bookmarks\Db\TagMapper|null
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function tagMapper(): ?object {
		if (class_exists('\OCA\Bookmarks\Db\TagMapper') === false) {
			return null;
		}

		try {
			return $this->container->get('\OCA\Bookmarks\Db\TagMapper');
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('resolveTagMapper failed: ' . $e->getMessage());
			return null;
		}
	}//end tagMapper()
}//end class
