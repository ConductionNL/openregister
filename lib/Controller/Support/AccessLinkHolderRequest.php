<?php

/**
 * What a holder of an access link says about themselves, read from the request.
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
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkUse;
use OCA\OpenRegister\Service\Sharing\LinkFile;
use OCP\IRequest;

/**
 * The password and the address a holder acts from, and the use that records an act.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class AccessLinkHolderRequest {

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
	 * The upload the holder sent, or why it cannot be taken.
	 *
	 * @return LinkFile|string The file, or the refusal message
	 */
	public function upload(): LinkFile | string {
		return (new AccessLinkUploadInput(request: $this->request))->read();
	}//end upload()

	/**
	 * The password the holder gave, from the header or else the request.
	 *
	 * @return string|null The password, or null when none was given.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function password(): ?string {
		$header = trim((string)$this->request->getHeader('X-OpenRegister-Link-Password'));
		if ($header !== '') {
			return $header;
		}

		return TrimmedRequestParam::read(request: $this->request, name: 'password');
	}//end password()

	/**
	 * The use that records one act on a link.
	 *
	 * @param string            $act    The act, one of the service's ACT_* constants.
	 * @param ObjectEntity|null $object The object the act was on.
	 *
	 * @return AccessLinkUse
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function useOf(string $act, ?ObjectEntity $object): AccessLinkUse {
		return new AccessLinkUse(
			act: $act,
			object: $object,
			ipAddress: $this->request->getRemoteAddress()
		);
	}//end useOf()

	/**
	 * The use that records an upload, naming the file.
	 *
	 * @param ObjectEntity|null $object The object the file went onto.
	 * @param LinkFile          $file   The file.
	 *
	 * @return AccessLinkUse
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function uploadUse(?ObjectEntity $object, LinkFile $file): AccessLinkUse {
		return new AccessLinkUse(
			act: AccessLinkServiceInterface::ACT_UPLOAD,
			object: $object,
			ipAddress: $this->request->getRemoteAddress(),
			context: ['fileName' => $file->fileName]
		);
	}//end uploadUse()
}//end class
