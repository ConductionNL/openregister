<?php

/**
 * The file a file link serves, as its holder downloads and sees it.
 *
 * Split out of AccessLinkController so the controller keeps its endpoints and
 * this class keeps one concern.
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

use OCP\AppFramework\Http\StreamResponse;
use OCP\Files\File;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Opens a linked file as an attachment and rewrites a served file descriptor
 * so the holder, who has no account, downloads it through the link.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
 */
final class AccessLinkHolderFiles {
	/**
	 * Hold the logger and the URL generator.
	 *
	 * @param LoggerInterface    $logger PSR logger.
	 * @param IURLGenerator|null $urls   Builds the holder's download address; null in legacy fixtures.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * The download response for the linked file, or null when there is no file or it cannot be opened.
	 *
	 * @param File|null $file The linked file.
	 *
	 * @return StreamResponse|null
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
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
	 * The served body with its file descriptor, if any, as the holder can use it.
	 *
	 * @param array<string, mixed> $body   The body the reader served.
	 * @param string               $anchor The anchor from the URL.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	public function withHolderFile(array $body, string $anchor): array {
		if (isset($body['file']) === true && is_array($body['file']) === true) {
			$body['file'] = $this->holderFile(file: $body['file'], anchor: $anchor);
		}

		return $body;
	}//end withHolderFile()

	/**
	 * The linked file opened for reading, or false when it cannot be opened.
	 *
	 * @param File $file The linked file.
	 *
	 * @return resource|false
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
	 * The download response: the stream as an attachment, never sniffed or cached.
	 *
	 * @param resource $stream The opened file.
	 * @param File     $file   The linked file.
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
	 * A file descriptor as its holder can use it: downloaded through the link, not the account routes.
	 *
	 * The stored `downloadUrl` and `accessUrl` point at routes that need a
	 * session, which a holder does not have; a link to them is a dead link.
	 * The storage `path` names the instance's folders, which is nothing the
	 * holder needs, so it is left out.
	 *
	 * @param array<string, mixed> $file   The file descriptor the reader served.
	 * @param string               $anchor The link's anchor.
	 *
	 * @return array<string, mixed> The descriptor with the holder's download address.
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
