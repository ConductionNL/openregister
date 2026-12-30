<?php

/**
 * ShapesDocument: a shapes document to attach, where it came from, and how it is attached.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

/**
 * The body as posted or fetched, with what the attach needs to know about it:
 * its `format`, the `source` record a slice keeps (`kind`, `provider`,
 * `reference`, `url`, `version`, `license`), who attaches it (`userId`), the
 * mode asked for (`mode`, `warn` to attach without enforcing) and, for a
 * refresh, the slice it replaces (`shape`).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
final class ShapesDocument
{

	/**
	 * `turtle`, `jsonld` or `auto`.
	 *
	 * @var string
	 */
	public readonly string $format;

	/**
	 * Where the document came from.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $source;

	/**
	 * Who attaches it, kept as `source.importedBy`.
	 *
	 * @var string|null
	 */
	public readonly ?string $userId;

	/**
	 * `warn` to attach without enforcing; null for the default.
	 *
	 * @var string|null
	 */
	public readonly ?string $mode;

	/**
	 * The slice a refresh replaces.
	 *
	 * @var string|null
	 */
	public readonly ?string $shape;

	/**
	 * Constructor.
	 *
	 * @param string               $body  The document.
	 * @param array<string, mixed> $about `format`, `source`, `userId`, `mode` and `shape`, each optional.
	 */
	public function __construct(
		public readonly string $body,
		array $about=[],
	) {
		$this->format = (string) ($about['format'] ?? 'auto');
		$this->source = ($about['source'] ?? ['kind' => 'upload']);
		$this->userId = ($about['userId'] ?? null);
		$this->mode   = ($about['mode'] ?? null);
		$this->shape  = ($about['shape'] ?? null);
	}//end __construct()

	/**
	 * The same document with more said about it.
	 *
	 * @param array<string, mixed> $about The keys to set, as in the constructor.
	 *
	 * @return self The document.

	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function with(array $about): self {
		$known = ['format' => $this->format, 'source' => $this->source, 'userId' => $this->userId, 'mode' => $this->mode, 'shape' => $this->shape];

		return new self(body: $this->body, about: array_replace($known, $about));
	}//end with()

	/**
	 * The URL the document came from, if any.
	 *
	 * @return string|null The URL.

	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function url(): ?string {
		$url = ($this->source['url'] ?? null);
		if (is_string($url) === false || $url === '') {
			return null;
		}

		return $url;
	}//end url()
}//end class
