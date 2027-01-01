<?php

/**
 * Recognises an object file that an earlier, interrupted move already put in the openregister account.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A source file is a moved copy when the target folder already holds a file of
 * the same name, size and SHA-256 content hash, and the source's file id has no
 * shares. Removing a shared source would lose its shares, which a move hands to
 * the openregister account, so a shared source is never a moved copy. Anything
 * that cannot be compared counts as different.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ObjectFileMovedCopy {

	/**
	 * Constructor.
	 *
	 * @param ObjectFileShareReowner $shareReowner Tells whether the source has shares.
	 * @param LoggerInterface        $logger       Records a comparison that failed.
	 */
	public function __construct(
		private readonly ObjectFileShareReowner $shareReowner,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the target already holds this exact file under its name, so the source may be removed.
	 *
	 * @param Node   $file   The source file.
	 * @param Folder $target The folder it would move into.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function isMovedCopy(Node $file, Folder $target): bool {
		$name = $file->getName();
		if ($file instanceof File === false || $target->nodeExists($name) === false) {
			return false;
		}

		if ($this->matchesTargetFile(file: $file, target: $target) === false) {
			return false;
		}

		return $this->shareReowner->hasShares(fileId: (int)$file->getId()) === false;
	}//end isMovedCopy()

	/**
	 * Whether the file of the same name in the target is this file. A comparison that fails
	 * counts as a different file, so the source moves under a free name.
	 *
	 * @param File   $file   The source file.
	 * @param Folder $target The folder that holds a node of the same name.
	 *
	 * @return bool
	 */
	private function matchesTargetFile(File $file, Folder $target): bool {
		try {
			return $this->isSameFile(file: $file, existing: $target->get($file->getName()));
		} catch (Throwable $e) {
			$this->logger->info(
				'OpenRegister could not compare {path} with the file of the same name in the openregister account; it moves under a free name.',
				['path' => $file->getPath(), 'exception' => $e]
			);
			return false;
		}
	}//end matchesTargetFile()

	/**
	 * Whether the node already in the target is a file of the same size and SHA-256 content hash.
	 *
	 * @param File $file     The source file.
	 * @param Node $existing The node of the same name in the target folder.
	 *
	 * @return bool False also when the source has no usable hash.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function isSameFile(File $file, Node $existing): bool {
		if ($existing instanceof File === false || $existing->getSize() !== $file->getSize()) {
			return false;
		}

		$hash = $file->hash('sha256');
		return is_string($hash) === true && $hash !== '' && $hash === $existing->hash('sha256');
	}//end isSameFile()
}//end class
