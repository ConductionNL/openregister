<?php

/**
 * OpenRegister DeletionStore
 *
 * Where DeleteObject reads, writes and uncaches the rows it deletes, and their folders.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;

/**
 * The object rows, their cache and their folders, as DeleteObject reaches them.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class DeletionStore {

	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface             $objectEntityMapper Object entity data mapper.
	 * @param CacheHandlerInterface            $cacheHandler       Object entity and query cache.
	 * @param ObjectFolderLookupInterface|null $fileService        Object folder cleanup; null leaves folders alone.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly MagicMapperInterface $objectEntityMapper,
		public readonly CacheHandlerInterface $cacheHandler,
		public readonly ?ObjectFolderLookupInterface $fileService=null,
	) {
	}//end __construct()
}//end class
