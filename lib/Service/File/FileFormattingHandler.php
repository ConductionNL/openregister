<?php

/**
 * FileFormattingHandler
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Exception;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\InvalidPathException;
use OCP\Files\Lock\ILockManager;
use OCP\Files\Node;
use OCP\Files\NotFoundException;

/**
 * Handles file formatting and filtering operations.
 *
 * This handler is responsible for:
 * - Formatting single files to metadata arrays
 * - Formatting multiple files with pagination ({@see FileListFilter})
 * - Showing the lock of a file to authenticated callers only ({@see FileLockEnvelope})
 * - Managing file metadata (labels, tags, shares)
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 * @version  1.0.0
 */
class FileFormattingHandler {
	/**
	 * The publication fields of a file that was never published; an OR-side
	 * row overwrites them.
	 *
	 * @var array{published: null, depublished: null, isPublished: false, publishedDigest: null}
	 */
	private const UNPUBLISHED = ['published' => null, 'depublished' => null, 'isPublished' => false, 'publishedDigest' => null];

	/**
	 * Reference to FileService for cross-handler coordination (circular dependency break).
	 *
	 * @var FileHandlerSupportInterface|null
	 */
	private ?FileHandlerSupportInterface $fileService = null;

	/**
	 * The lock fields and the locked-file stub, shown to authenticated callers only.
	 *
	 * @var FileLockFields
	 */
	private readonly FileLockFields $lockFields;

	/**
	 * Filters and pages a formatted listing.
	 *
	 * @var FileListFilter
	 */
	private readonly FileListFilter $listFilter;

	/**
	 * The session that gates lock fields for authenticated callers only.
	 *
	 * @var FileSession
	 */
	private readonly FileSession $session;

	/**
	 * Adds the OR-side metadata row's fields; null when no mapper was given.
	 *
	 * @var FileOrMetadata|null
	 */
	private readonly ?FileOrMetadata $orMetadata;


	/**
	 * Constructor for FileFormattingHandler.
	 *
	 * @param ILockManager             $lockManager Lock manager for reading file lock state.
	 * @param FileSession              $session     The session that gates lock fields for authenticated callers only, and the logger.
	 * @param FileMapperInterface|null $fileMapper  Optional OR-side metadata mapper for description / category /
	 *                                              labels / downloadCount enrichment. When null (test fixtures,
	 *                                              legacy callers), enrichment is skipped silently.
	 * @param PublishedDigestReader|null $publishedDigests The seal of a published file, for `publishedDigest`;
	 *                                                     when null the key stays null.
	 */
	public function __construct(
		ILockManager $lockManager,
		FileSession $session,
		?FileMapperInterface $fileMapper = null,
		private readonly ?PublishedDigestReader $publishedDigests = null,
	) {
		$this->session = $session;
		$this->lockFields = new FileLockFields(lockManager: $lockManager, logger: $session->logger);
		$this->listFilter = new FileListFilter();
		$orMetadata = null;
		if ($fileMapper !== null) {
			$orMetadata = new FileOrMetadata(fileMapper: $fileMapper, userSession: $session->userSession, logger: $session->logger);
		}

		$this->orMetadata = $orMetadata;
	}//end __construct()

	/**
	 * Set the FileService instance for cross-handler coordination.
	 *
	 * @param FileHandlerSupportInterface $fileService The file service instance.
	 *
	 * @return void
	 */
	public function setFileService(FileHandlerSupportInterface $fileService): void {
		$this->fileService = $fileService;
	}//end setFileService()

	/**
	 * Format a single file Node into a metadata array.
	 *
	 * This method converts a Nextcloud file node into a standardized metadata array
	 * including file properties, shares, tags, and download links. Labels containing
	 * ':' are processed as key-value pairs and extracted into separate metadata fields.
	 *
	 * Anonymous callers MUST NOT see who holds a lock (design.md Decision 6).
	 *
	 * A published file carries `publishedDigest` (`sha256`, `size`,
	 * `publishedAt`, `sealedBy.uuid|hash`) beside the `published` date, so a
	 * reader of any listing can verify the bytes; it is null otherwise
	 * (REQ-PFD-002, decided as a new key so `published` keeps its type).
	 *
	 * @param Node $file The file node to format.
	 *
	 * @psalm-return   array{labels: list<string>,...}
	 * @phpstan-return array<string, mixed>
	 *
	 * @return (float|int|null|string[])[]
	 *
	 * @throws Exception If formatting fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function formatFile(Node $file): array {
		$metadata = $this->baseMetadata(file: $file);
		if ($this->session->userSession->getUser() !== null) {
			$metadata = $this->lockFields->withLock(fileId: (int)$file->getId(), metadata: $metadata);
		}

		if ($this->orMetadata !== null) {
			$metadata = $this->orMetadata->enrich(file: $file, metadata: $metadata);
		}

		$metadata = $this->withLabelFields(metadata: $metadata);
		if ($this->publishedDigests !== null) {
			// After the label fields, so a `publishedDigest:` label cannot stand in for the seal.
			$metadata['publishedDigest'] = $this->publishedDigests->publishedOf(fileId: (int)$file->getId());
		}

		return $metadata;
	}//end formatFile()

	/**
	 * Format multiple files with filtering, sorting, and pagination.
	 *
	 * Formats the file nodes, keeps those matching the request's filters and
	 * returns the requested page with its paging figures.
	 *
	 * @param Node[] $files         Array of Node files to format.
	 * @param array  $requestParams Optional request parameters for filtering.
	 *
	 * @psalm-param array<int, Node> $files
	 * @psalm-param array<string, mixed> $requestParams
	 *
	 * @phpstan-param array<int, Node> $files
	 * @phpstan-param array<string, mixed> $requestParams
	 *
	 * @return (array[]|int)[]
	 *
	 * @psalm-return   array{results: list<array<string, mixed>>,
	 *     total: int<0, max>, page: int<1, max>, pages: int,
	 *     limit: int<1, max>, offset: int<0, max>}
	 * @phpstan-return array{results: array<int, array<string, mixed>>,
	 *     total: int, page: int, pages: int, limit: int, offset: int}
	 *
	 * @throws InvalidPathException If any file path is invalid.
	 * @throws NotFoundException If files are not found.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function formatFiles(array $files, ?array $requestParams = []): array {
		$requestParams = ($requestParams ?? []);
		$formattedFiles = $this->formatEach(files: $files);
		$filters = $this->listFilter->extract(requestParams: $requestParams);

		return $this->listFilter->page(
			files: $this->listFilter->apply(files: $formattedFiles, filters: $filters),
			requestParams: $requestParams
		);
	}//end formatFiles()

	/**
	 * Format every file. A single NC-locked file must not break the whole
	 * listing: its LockedException becomes a minimal stub entry so the caller
	 * still sees it (design.md Decision 3).
	 *
	 * @param array<int, Node> $files The file nodes.
	 *
	 * @return list<array<string, mixed>> The formatted files and stubs.
	 */
	private function formatEach(array $files): array {
		$isAuthenticated = $this->session->userSession->getUser() !== null;
		$formattedFiles = [];
		foreach ($files as $file) {
			$formattedFiles[] = $this->lockFields->formatOrStub(
				file: $file,
				isAuthenticated: $isAuthenticated,
				format: fn (): array => $this->formatFile(file: $file)
			);
		}

		return $formattedFiles;
	}//end formatEach()

	/**
	 * The metadata every formatted file carries: node properties, share links
	 * and tags.
	 *
	 * `published` is the publication window, filled from the OR-side row and
	 * null when the file was never published; the creation time is `created`.
	 *
	 * @param Node $file The file node.
	 *
	 * @return array<string, mixed> The base metadata.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function baseMetadata(Node $file): array {
		$identity = ['id' => $file->getId(), 'path' => $file->getPath(), 'title' => $file->getName()];

		return $identity + $this->shareUrls(file: $file) + $this->nodeProperties(file: $file) + self::UNPUBLISHED + [
			'created' => date('c', $file->getCreationTime()),
			'modified' => date('c', $file->getUploadTime()),
			'labels' => $this->fileService->getFileTags((string)$file->getId()),
		];
	}//end baseMetadata()

	/**
	 * The access and download URL of the file's first share, or nulls when it
	 * is not shared.
	 *
	 * IShare documentation see https://nextcloud-server.netlify.app/classes/ocp-share-ishare.
	 *
	 * @param Node $file The file node.
	 *
	 * @return array{accessUrl: ?string, downloadUrl: ?string}
	 */
	private function shareUrls(Node $file): array {
		$shares = $this->fileService->findShares($file);
		if (count($shares) === 0) {
			return ['accessUrl' => null, 'downloadUrl' => null];
		}

		$accessUrl = $this->fileService->getShareLink($shares[0]);

		return ['accessUrl' => $accessUrl, 'downloadUrl' => $accessUrl . '/download'];
	}//end shareUrls()

	/**
	 * The node's type, extension, size and hash.
	 *
	 * @param Node $file The file node.
	 *
	 * @return array<string, mixed>
	 */
	private function nodeProperties(Node $file): array {
		return [
			'type' => $file->getMimetype(),
			'extension' => $file->getExtension(),
			'size' => $file->getSize(),
			'hash' => $file->getEtag(),
		];
	}//end nodeProperties()

	/**
	 * Turn `key:value` labels into metadata fields.
	 *
	 * A label whose key is not yet set (or set to null) becomes that field and
	 * leaves the labels; a label without `:`, or whose key is already set,
	 * stays a label.
	 *
	 * @param array<string, mixed> $metadata The metadata, with its `labels`.
	 *
	 * @return array<string, mixed> The metadata with the label fields.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function withLabelFields(array $metadata): array {
		$remainingLabels = [];
		foreach ($metadata['labels'] as $label) {
			$field = $this->labelField(label: $label, metadata: $metadata);
			if ($field === null) {
				$remainingLabels[] = $label;
				continue;
			}

			$metadata[$field['key']] = $field['value'];
		}

		$metadata['labels'] = $remainingLabels;

		return $metadata;
	}//end withLabelFields()

	/**
	 * The field a `key:value` label becomes, or null when it stays a label.
	 *
	 * @param string               $label    The label.
	 * @param array<string, mixed> $metadata The metadata so far.
	 *
	 * @return array{key: string, value: string}|null The field.
	 */
	private function labelField(string $label, array $metadata): ?array {
		if (strpos($label, ':') === false) {
			return null;
		}

		$parts = explode(':', $label, 2);
		$key = trim($parts[0]);
		if (isset($metadata[$key]) === true) {
			return null;
		}

		return ['key' => $key, 'value' => trim($parts[1])];
	}//end labelField()

}//end class
