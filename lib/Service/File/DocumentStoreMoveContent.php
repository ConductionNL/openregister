<?php

/**
 * What a document store move carries along with the bytes: earlier versions and the references to a moved node.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * The reference columns, the earlier versions and the object rewrite, injected into DocumentStoreMove as one bundle.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentStoreMoveContent {

	/**
	 * Every column holding a node id. Stateless, so this class builds it itself.
	 *
	 * @var DocumentReferenceMap
	 */
	public readonly DocumentReferenceMap $map;

	/**
	 * Constructor.
	 *
	 * @param DocumentVersions     $versions Earlier versions.
	 * @param DocumentStoreObjects $objects  Rewrites the ids objects hold.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly DocumentVersions $versions,
		public readonly DocumentStoreObjects $objects,
	) {
		$this->map = new DocumentReferenceMap();
	}//end __construct()
}//end class
