<?php

/**
 * UrlFileSource
 *
 * Fetches the bytes of a file to create from a URL, runs the upload checks on
 * them, and keeps where they came from on the created file (REQ-FCU-001,
 * REQ-FCU-002).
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
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use DateTimeInterface;
use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\UploadCeilingInterface;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The URL side of creating a file: fetch, check, and record the provenance.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class UrlFileSource {

	/**
	 * The metadata key of the URL a file was fetched from.
	 *
	 * @var string
	 */
	public const KEY_SOURCE_URL = 'openregister-source-url';

	/**
	 * The metadata key of the moment a file was fetched.
	 *
	 * @var string
	 */
	public const KEY_FETCHED_AT = 'openregister-fetched-at';

	/**
	 * The metadata key of the SHA-256 of the fetched bytes.
	 *
	 * @var string
	 */
	public const KEY_SHA256 = 'openregister-sha256';

	/**
	 * The ceiling when PHP sets no upload limit: 100 MiB.
	 *
	 * @var int
	 */
	public const DEFAULT_CEILING_BYTES = 104857600;

	/**
	 * Constructor.
	 *
	 * @param UrlFileFetcher         $fetcher         The shared fetch behind the address guard.
	 * @param FileValidationHandler  $validator       The upload checks every file passes.
	 * @param FetchedFileProvenance  $provenance      Where the provenance is kept.
	 * @param ITimeFactory           $timeFactory     The clock.
	 * @param UploadCeilingInterface $uploadCeiling   The instance's upload ceiling.
	 */
	public function __construct(
		private readonly UrlFileFetcher $fetcher,
		private readonly FileValidationHandler $validator,
		private readonly FetchedFileProvenance $provenance,
		private readonly ITimeFactory $timeFactory,
		private readonly UploadCeilingInterface $uploadCeiling,
	) {
	}//end __construct()

	/**
	 * Fetch the bytes for a file and run the upload checks on all of them.
	 *
	 * @param string $url      The URL.
	 * @param string $fileName The name the file will get; the checks read its extension.
	 *
	 * @return FetchedFile The bytes and their provenance.
	 *
	 * @throws UrlFetchRefused With the reason when the fetch produced no bytes.
	 * @throws \Exception      When the bytes fail an upload check.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function fetch(string $url, string $fileName): FetchedFile {
		$bytes = $this->fetcher->fetch(url: $url, maxBytes: $this->ceilingBytes());

		// The same checks as an uploaded file, on every byte rather than a prefix.
		$this->validator->blockExecutableFile(fileName: $fileName, fileContent: $bytes);

		return new FetchedFile(
			bytes: $bytes,
			sourceUrl: $url,
			fetchedAt: $this->timeFactory->getDateTime('now', new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM),
			sha256: hash('sha256', $bytes),
		);
	}//end fetch()

	/**
	 * Keep the provenance on the created file; best-effort, see FetchedFileProvenance.
	 *
	 * @param int         $fileId  The created file.
	 * @param FetchedFile $fetched What was fetched.
	 *
	 * @return bool True when the metadata was stored.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function remember(int $fileId, FetchedFile $fetched): bool {
		return $this->provenance->remember(fileId: $fileId, fetched: $fetched);
	}//end remember()

	/**
	 * The instance's upload ceiling in bytes: the lower of PHP's
	 * upload_max_filesize and post_max_size, or 100 MiB when neither sets one.
	 *
	 * @return int The ceiling.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function ceilingBytes(): int {
		return ($this->uploadCeiling->uploadCeilingBytes() ?? self::DEFAULT_CEILING_BYTES);
	}//end ceilingBytes()
}//end class
