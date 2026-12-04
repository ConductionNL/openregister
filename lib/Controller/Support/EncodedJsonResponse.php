<?php

/**
 * OpenRegister JSON answer that is encoded once
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;

/**
 * A JSONResponse that keeps the JSON it encoded, so the body is encoded once.
 *
 * A revalidated list answer is encoded to tag it (the ETag is taken over the
 * bytes the caller receives) and Nextcloud's dispatcher renders it again, a
 * 304 included: on a 4.3 MB register list with its schemas that was two
 * `json_encode` passes of ~15 ms each. The JSON is made with exactly
 * JSONResponse::render()'s flags and depth and handed out by render();
 * setData() drops it, so a changed payload is encoded anew.
 *
 * @spec openspec/changes/boot-list-reads-revalidate/specs/frontend-app-bootstrap/spec.md#requirement-the-boot-list-reads-are-revalidated-not-resent
 */
final class EncodedJsonResponse extends JSONResponse {

	/**
	 * The encoded payload, or null until it is first asked for.
	 *
	 * @var string|null
	 */
	private ?string $encoded = null;

	/**
	 * The payload as JSON, encoded on the first call only.
	 *
	 * @return string The JSON.
	 *
	 * @throws \JsonException When the payload cannot be encoded, as render() would.
	 *
	 * @spec openspec/changes/boot-list-reads-revalidate/specs/frontend-app-bootstrap/spec.md#requirement-the-boot-list-reads-are-revalidated-not-resent
	 */
	public function encoded(): string {
		if ($this->encoded === null) {
			$this->encoded = json_encode($this->data, (JSON_HEX_TAG | JSON_THROW_ON_ERROR | $this->encodeFlags), 2048);
		}

		return $this->encoded;
	}//end encoded()

	/**
	 * The body: the JSON encoded once.
	 *
	 * @return string The JSON.
	 *
	 * @spec openspec/changes/boot-list-reads-revalidate/specs/frontend-app-bootstrap/spec.md#requirement-the-boot-list-reads-are-revalidated-not-resent
	 */
	#[\Override]
	public function render(): string {
		return $this->encoded();
	}//end render()

	/**
	 * Replace the payload; the JSON is encoded anew when next asked for.
	 *
	 * @param mixed $data The payload.
	 *
	 * @return static This response.
	 *
	 * @spec openspec/changes/boot-list-reads-revalidate/specs/frontend-app-bootstrap/spec.md#requirement-the-boot-list-reads-are-revalidated-not-resent
	 */
	#[\Override]
	public function setData($data) {
		$this->encoded = null;
		parent::setData($data);
		return $this;
	}//end setData()
}//end class
