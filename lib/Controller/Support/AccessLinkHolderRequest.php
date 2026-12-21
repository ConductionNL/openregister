<?php

/**
 * What the holder of an access link sends: the password and an upload.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Sharing\AccessLinkUse;
use OCA\OpenRegister\Service\Sharing\LinkFile;
use OCP\IRequest;

/**
 * Reads the holder's password and uploaded file from the request, and records
 * a use of the link from the holder's address.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
 */
final class AccessLinkHolderRequest {
	/**
	 * Hold the request.
	 *
	 * @param IRequest $request The current request.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The password the holder presented, from the header or the body.
	 *
	 * The header is read first so a password never has to ride in a query
	 * string, where it would land in every access log between here and the
	 * holder.
	 *
	 * @return string|null The password, or null when none was presented.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function password(): ?string {
		$header = trim((string)$this->request->getHeader('X-OpenRegister-Link-Password'));
		if ($header !== '') {
			return $header;
		}

		return TrimmedRequestParam::read(request: $this->request, name: 'password');
	}//end password()

	/**
	 * The audit record of a use of the link, from the caller's address.
	 *
	 * @param string            $act    The act (read, comment, ...)
	 * @param ObjectEntity|null $object The subject acted on
	 *
	 * @return AccessLinkUse The use
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function useOf(string $act, ?ObjectEntity $object): AccessLinkUse {
		return new AccessLinkUse(
			act: $act,
			object: $object,
			ipAddress: $this->request->getRemoteAddress()
		);
	}//end useOf()

	/**
	 * The uploaded file, or why the request does not carry one.
	 *
	 * @return LinkFile|string The file, or the message for a 400 when the name or content is missing or unreadable
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function uploadedFile(): LinkFile | string {
		$fileName = TrimmedRequestParam::read(request: $this->request, name: 'name');
		$content = $this->request->getParam('content', null);
		if ($fileName === null || is_string($content) === false) {
			return 'An upload needs a name and content.';
		}

		$content = $this->decodedContent(content: $content);
		if ($content === false) {
			return 'The upload content is not valid base64.';
		}

		return new LinkFile(fileName: $fileName, content: $content);
	}//end uploadedFile()

	/**
	 * Decode the upload content as the request says it is encoded.
	 *
	 * A browser cannot put binary bytes in a JSON body, so the holder's page
	 * sends `encoding: base64`. Without it the content is stored as sent, as it
	 * always was.
	 *
	 * @param string $content The content as sent
	 *
	 * @return string|false The bytes, or false for unreadable base64
	 */
	private function decodedContent(string $content): string | false {
		if (TrimmedRequestParam::read(request: $this->request, name: 'encoding') !== 'base64') {
			return $content;
		}

		return base64_decode($content, true);
	}//end decodedContent()
}//end class
