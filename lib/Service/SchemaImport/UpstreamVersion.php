<?php

/**
 * OpenRegister Schema Import — UpstreamVersion value object.
 *
 * The version a provider is at now: a release tag, a version number, a commit, an ETag or a date, with the URL it was read from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport;

/**
 * The upstream version of a provider or document.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class UpstreamVersion {
	/**
	 * Optional record keys and their defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = ['url' => '', 'etag' => null, 'commit' => null, 'fetchedAt' => null];

	/**
	 * Release tag, version number, commit date or ETag.
	 *
	 * @var string
	 */
	public readonly string $version;

	/**
	 * The URL the version was read from (empty when none).
	 *
	 * @var string
	 */
	public readonly string $url;

	/**
	 * The ETag of the upstream document, when known.
	 *
	 * @var string|null
	 */
	public readonly ?string $etag;

	/**
	 * The commit SHA of a tree provider, when known.
	 *
	 * @var string|null
	 */
	public readonly ?string $commit;

	/**
	 * ISO 8601 time of the read, when it was fetched.
	 *
	 * @var string|null
	 */
	public readonly ?string $fetchedAt;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: version, url, etag, commit, fetchedAt (url, etag, commit, fetchedAt optional).
	 */
	public function __construct(array $record) {
		$record = $record + self::DEFAULTS;
		$this->version = $record['version'];
		$this->url = $record['url'];
		$this->etag = $record['etag'];
		$this->commit = $record['commit'];
		$this->fetchedAt = $record['fetchedAt'];
	}//end __construct()

	/**
	 * The version as the API and the provenance block carry it, without empty fields.
	 *
	 * @return array<string, string> The version, url, etag, commit and fetchedAt that are set.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function toArray(): array {
		$fields = [
			'version' => $this->version,
			'url' => $this->url,
			'etag' => $this->etag,
			'commit' => $this->commit,
			'fetchedAt' => $this->fetchedAt,
		];

		return array_filter($fields, static fn (?string $value): bool => $value !== null && $value !== '');
	}//end toArray()
}//end class
