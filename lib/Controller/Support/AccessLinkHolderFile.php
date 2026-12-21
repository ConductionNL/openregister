<?php

/**
 * The holder's view of a file an access link opens: its descriptor and its download.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\Files\File;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Shapes the file part of a public access-link answer.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class AccessLinkHolderFile {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger PSR logger.
	 * @param IURLGenerator|null $urls Builds the holder's download address; null in legacy fixtures.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * The served body with its file descriptor, if any, as the holder can use it.
	 *
	 * @param array<string, mixed> $body   The body the reader served.
	 * @param string               $anchor The anchor from the URL.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function withHolderFile(array $body, string $anchor): array {
		if (isset($body['file']) === true && is_array($body['file']) === true) {
			$body['file'] = $this->holderFile(file: $body['file'], anchor: $anchor);
		}

		return $body;
	}//end withHolderFile()

	/**
	 * The file as an attachment response, or null when it cannot be streamed.
	 *
	 * @param File|null $file The file the link opens.
	 *
	 * @return StreamResponse|null
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function attachmentOf(?File $file): ?StreamResponse {
		if ($file === null) {
			return null;
		}

		$stream = $this->openStream(file: $file);
		if ($stream === false) {
			return null;
		}

		return self::attachment(stream: $stream, file: $file);
	}//end attachmentOf()

	/**
	 * Open the file for reading; false when that fails.
	 *
	 * @param File $file The file.
	 *
	 * @return mixed The stream, or false.
	 */
	private function openStream(File $file): mixed {
		try {
			return $file->fopen('rb');
		} catch (Throwable $e) {
			$this->logger->warning('[AccessLinkController] A linked file could not be opened: ' . $e->getMessage());
			return false;
		}
	}//end openStream()

	/**
	 * The attachment response of an open stream.
	 *
	 * @param mixed $stream The open stream.
	 * @param File  $file   The file it belongs to.
	 *
	 * @return StreamResponse
	 */
	private static function attachment(mixed $stream, File $file): StreamResponse {
		$mimeType = $file->getMimeType();
		if ($mimeType === '') {
			$mimeType = 'application/octet-stream';
		}

		$response = new StreamResponse($stream);
		$response->addHeader('Content-Type', $mimeType);
		$response->addHeader('Content-Disposition', 'attachment; filename="' . rawurlencode($file->getName()) . '"');
		$response->addHeader('X-Content-Type-Options', 'nosniff');
		$response->addHeader('Cache-Control', 'private, no-store');

		return $response;
	}//end attachment()

	/**
	 * The file descriptor without its path, with the holder's download address.
	 *
	 * @param array<string, mixed> $file   The descriptor the reader served.
	 * @param string               $anchor The anchor from the URL.
	 *
	 * @return array<string, mixed>
	 */
	private function holderFile(array $file, string $anchor): array {
		unset($file['path']);
		$file['accessUrl'] = null;
		$file['downloadUrl'] = null;
		if ($this->urls !== null) {
			$file['downloadUrl'] = $this->urls->linkToRoute('openregister.accessLink.download', ['anchor' => $anchor]);
		}

		return $file;
	}//end holderFile()
}//end class
