<?php

/**
 * What a holder sent to upload, read from the request.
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

use OCA\OpenRegister\Service\Sharing\LinkFile;
use OCP\IRequest;

/**
 * Reads the upload of an access link out of the request.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class AccessLinkUploadInput {

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Current request.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The uploaded file, or the message that says why there is none.
	 *
	 * @return LinkFile|string The file, or the refusal message.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function read(): LinkFile | string {
		$fileName = TrimmedRequestParam::read(request: $this->request, name: 'name');
		$content = $this->request->getParam('content', null);
		if ($fileName === null || is_string($content) === false) {
			return 'An upload needs a name and content.';
		}

		$content = $this->decoded(content: $content);
		if ($content === false) {
			return 'The upload content is not valid base64.';
		}

		return new LinkFile(fileName: $fileName, content: $content);
	}//end read()

	/**
	 * The content, base64-decoded when the request says it is encoded.
	 *
	 * @param string $content The content as sent.
	 *
	 * @return string|false The content, or false when it is not valid base64.
	 */
	private function decoded(string $content): string | false {
		if (TrimmedRequestParam::read(request: $this->request, name: 'encoding') !== 'base64') {
			return $content;
		}

		return base64_decode($content, true);
	}//end decoded()
}//end class
