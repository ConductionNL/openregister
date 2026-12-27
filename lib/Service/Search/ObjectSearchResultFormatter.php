<?php

/**
 * OpenRegister Object Search Result Formatter
 *
 * Shared logic behind every OpenRegister unified-search result: icon
 * precedence, deep-link URL resolution, and subline/excerpt building. Both
 * the generic `ObjectsProvider` and the schema-scoped
 * `AbstractSchemaSearchProvider` delegate to this service so one result row
 * is formatted exactly the same way regardless of which provider found it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaLabelsInterface;
use OCA\OpenRegister\Service\Reference\ReferenceCardDeclaration;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Search\SearchResultEntry;

/**
 * Builds a `SearchResultEntry` for one OpenRegister object search result row.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
final class ObjectSearchResultFormatter implements ObjectSearchResultFormatterInterface {

	/**
	 * Number of characters of context shown on each side of an excerpt match.
	 *
	 * @var int
	 */
	private const EXCERPT_CONTEXT = 60;

	/**
	 * Constructor for ObjectSearchResultFormatter.
	 *
	 * @param IURLGenerator $urlGenerator The URL generator service
	 * @param AppDeepLinksInterface $deepLinkRegistry Deep link registry for URL, icon and app label resolution
	 * @param RegisterSchemaLabelsInterface $formatter Register and schema names and the schema icon
	 * @param SearchResultDeclarations|null $declarations What each schema declares a result shows;
	 *     absent keeps the derived title and subline for every schema
	 * @param IFactory|null $l10nFactory The reader's language, for a translated title; absent reads English
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		private readonly AppDeepLinksInterface $deepLinkRegistry,
		private readonly RegisterSchemaLabelsInterface $formatter,
		private readonly ?SearchResultDeclarations $declarations = null,
		private readonly ?IFactory $l10nFactory = null,
	) {
	}//end __construct()

	/**
	 * Build a `SearchResultEntry` for one rendered search result row.
	 *
	 * @param array|ObjectEntity $result The rendered object data (already RBAC-filtered),
	 *                                   or the entity itself (normalised internally)
	 * @param string|null $term The search term (null/empty for filter-only browse)
	 *
	 * @return SearchResultEntry The formatted result entry
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	#[\Override]
	public function format(array|ObjectEntity $result, ?string $term): SearchResultEntry {
		$hit = self::hitOf(result: $result);

		$objectUrl = $this->resolveObjectUrl(hit: $hit);

		$hit = $this->labelled(hit: $hit);

		[$thumbnailUrl, $icon, $rounded] = $this->resolveIcon(hit: $hit);

		[$title, $subline] = $this->titleAndSubline(hit: $hit, term: $term);

		return new SearchResultEntry($thumbnailUrl, $title, $subline, $objectUrl, $icon, $rounded);
	}//end format()

	/**
	 * A hit's title and subline, from the schema's search result declaration, else its reference card, else the object.
	 *
	 * @param ObjectSearchHit $hit  The labelled hit.
	 * @param string|null     $term The search term.
	 *
	 * @return array{0: string, 1: string}
	 */
	private function titleAndSubline(ObjectSearchHit $hit, ?string $term): array {
		$declared = $this->declarations?->forSchema(schemaId: $hit->schemaId());
		$card = $this->declarations?->cardFor(schemaId: $hit->schemaId());

		return [
			($declared?->title(object: $hit->object()) ?? $card?->title(objectData: $hit->object()) ?? $this->titleOf(hit: $hit)),
			$this->buildSubline(hit: $hit, term: $term, declared: $declared, card: $card),
		];
	}//end titleAndSubline()

	/**
	 * Where a file attached to this object opens: its owning app's file route, or null for the object's own link.
	 *
	 * A route with a placeholder left unfilled, or a registry that fails,
	 * answers null, so a file hit never opens a broken page.
	 *
	 * @param array|ObjectEntity $owner  The object the file is attached to.
	 * @param int                $fileId The file id.
	 *
	 * @return string|null The URL, or null.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	#[\Override]
	public function fileUrl(array|ObjectEntity $owner, int $fileId): ?string {
		$ids = self::hitOf(result: $owner)->ids();
		if (self::hasFileCoordinates(ids: $ids, fileId: $fileId) === false) {
			return null;
		}

		$url = $this->registeredFileUrl(ids: $ids, fileId: $fileId);
		if (self::isFilledUrl(url: $url) === false) {
			return null;
		}

		return $url;
	}//end fileUrl()

	/**
	 * Whether a file and its owner's register and schema are real ids.
	 *
	 * @param array{uuid: string, register: int, schema: int} $ids    The owner's ids.
	 * @param int                                             $fileId The file id.
	 *
	 * @return bool
	 */
	private static function hasFileCoordinates(array $ids, int $fileId): bool {
		return $fileId > 0 && $ids['register'] > 0 && $ids['schema'] > 0;
	}//end hasFileCoordinates()

	/**
	 * The file route the owning app registered, or null when the registry fails.
	 *
	 * @param array{uuid: string, register: int, schema: int} $ids    The owner's ids.
	 * @param int                                             $fileId The file id.
	 *
	 * @return string|null The URL as the registry gives it, or null.
	 */
	private function registeredFileUrl(array $ids, int $fileId): ?string {
		try {
			return $this->deepLinkRegistry->resolveFileUrl(
				registerId: $ids['register'],
				schemaId: $ids['schema'],
				fileData: ['fileId' => $fileId, 'objectUuid' => $ids['uuid'], 'register' => $ids['register'], 'schema' => $ids['schema']]
			);
		} catch (\Throwable $e) {
			return null;
		}
	}//end registeredFileUrl()

	/**
	 * Whether a URL is there and has no `{placeholder}` left unfilled.
	 *
	 * @param string|null $url The URL, or null.
	 *
	 * @return bool
	 */
	private static function isFilledUrl(?string $url): bool {
		return $url !== null && $url !== '' && preg_match('/\{[A-Za-z0-9_]+\}/', $url) !== 1;
	}//end isFilledUrl()

	/**
	 * The search hit for one result, normalising an entity to its rendered data.
	 *
	 * @param array|ObjectEntity $result The rendered object data, or the entity itself.
	 *
	 * @return ObjectSearchHit The hit.
	 */
	private static function hitOf(array|ObjectEntity $result): ObjectSearchHit {
		if ($result instanceof ObjectEntity) {
			$result = $result->jsonSerialize();
		}

		return new ObjectSearchHit(object: $result);
	}//end hitOf()

	/**
	 * The hit with the per-app label of its (register, schema) pair.
	 *
	 * @param ObjectSearchHit $hit The search hit.
	 *
	 * @return ObjectSearchHit The labelled hit.
	 */
	private function labelled(ObjectSearchHit $hit): ObjectSearchHit {
		$registration = $this->deepLinkRegistry->resolve(registerId: $hit->registerId(), schemaId: $hit->schemaId());
		return $hit->withAppLabel($registration?->label());
	}//end labelled()

	/**
	 * The hit's title: its string `title`, else its non-empty `@self` name, else its uuid.
	 *
	 * @param ObjectSearchHit $hit The search hit.
	 *
	 * @return string The title, "Unknown Object" when the hit carries none of them.
	 */
	private function titleOf(ObjectSearchHit $hit): string {
		return ($this->localised(value: ($hit->object()['title'] ?? null)) ?? self::fallbackTitle(hit: $hit));
	}//end titleOf()

	/**
	 * A hit's name, else its uuid, else a placeholder: for an object without a title.
	 *
	 * @param ObjectSearchHit $hit The hit.
	 *
	 * @return string
	 */
	private static function fallbackTitle(ObjectSearchHit $hit): string {
		$name = $hit->selfData()['name'] ?? '';
		$uuid = $hit->uuid();
		if (is_string($name) === true && $name !== '') {
			return $name;
		}

		if ($uuid !== '') {
			return $uuid;
		}

		return 'Unknown Object';
	}//end fallbackTitle()

	/**
	 * A title as the reader sees it: a plain string as is, a language map (or its
	 * JSON text, as register-i18n stores it) in the request language (#2060).
	 *
	 * The language falls back to its base (`nl` for `nl_NL`), then `en`, then the
	 * first non-empty entry.
	 *
	 * @param mixed $value The stored title.
	 *
	 * @return string|null The title, or null when there is none to show.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private function localised(mixed $value): ?string {
		$value = self::decodedLanguageMap(value: $value);
		if (is_string($value) === true) {
			return $value;
		}

		if (is_array($value) === false) {
			return null;
		}

		return $this->fromLanguageMap(map: $value);
	}//end localised()

	/**
	 * A stored title with a language map's JSON text decoded; anything else as is.
	 *
	 * @param mixed $value The stored title.
	 *
	 * @return mixed The decoded language map, or the value unchanged.
	 */
	private static function decodedLanguageMap(mixed $value): mixed {
		if (is_string($value) === false || str_starts_with(ltrim($value), '{') === false) {
			return $value;
		}

		$decoded = json_decode($value, true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return $value;
	}//end decodedLanguageMap()

	/**
	 * The entry of a language map in the request language, its base, `en`, or else the first non-empty one.
	 *
	 * @param array<mixed> $map The language map.
	 *
	 * @return string|null The entry, or null when none is a non-empty string.
	 */
	private function fromLanguageMap(array $map): ?string {
		$preferred = [];
		foreach ($this->preferredLanguageCodes() as $code) {
			$preferred[] = ($map[$code] ?? null);
		}

		return self::firstNonEmptyString(values: array_merge($preferred, array_values($map)));
	}//end fromLanguageMap()

	/**
	 * The language codes a map is read in, in order: the request language, its base, `en`.
	 *
	 * @return array<int, string>
	 */
	private function preferredLanguageCodes(): array {
		$language = (string)($this->l10nFactory?->findLanguage(AppIdentity::APP_ID) ?? 'en');

		return array_unique([$language, explode('_', $language)[0], 'en']);
	}//end preferredLanguageCodes()

	/**
	 * The first value that is a non-empty string.
	 *
	 * @param array<int, mixed> $values The candidates, in order.
	 *
	 * @return string|null The value, or null when there is none.
	 */
	private static function firstNonEmptyString(array $values): ?string {
		foreach ($values as $value) {
			if (self::nonEmptyString(value: $value) !== null) {
				return $value;
			}
		}

		return null;
	}//end firstNonEmptyString()

	/**
	 * A value when it is a non-empty string, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function nonEmptyString(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end nonEmptyString()

	/**
	 * The hit's link: the owning app's deep link when one is registered and
	 * every placeholder in it filled, otherwise OpenRegister's own page.
	 *
	 * @param ObjectSearchHit $hit The search hit.
	 *
	 * @return string The link.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	private function resolveObjectUrl(ObjectSearchHit $hit): string {
		$ids = $hit->ids();
		$objectUrl = $this->deepLink(hit: $hit);

		// A placeholder the object could not fill (its `case` is absent or empty:
		// ownLinkProperties() passes neither) would leave a literal `{case}` in
		// the link. Such a hit opens OpenRegister's own page instead of a broken
		// one.
		if ($objectUrl !== null && preg_match('/\{[A-Za-z0-9_]+\}/', $objectUrl) !== 1) {
			return $objectUrl;
		}

		// The object's page (ui#objectDetail), not objects#show: that one is
		// the JSON API and would open raw JSON from the search bar.
		return $this->urlGenerator->linkToRoute(
			'openregister.ui.objectDetail',
			['register' => $ids['register'], 'schema' => $ids['schema'], 'id' => $ids['uuid']]
		);
	}//end resolveObjectUrl()

	/**
	 * The app's deep link for a hit, or null when no app registered one.
	 *
	 * The object's own scalar properties come first, so a template can
	 * name one (`/apps/dossiq/cases/{case}`), and `@self` plus the
	 * resolved uuid, register and schema are merged over them: an own
	 * property named `uuid` or `owner` never hijacks the metadata.
	 *
	 * @param ObjectSearchHit $hit The hit.
	 *
	 * @return string|null
	 */
	private function deepLink(ObjectSearchHit $hit): ?string {
		$ids = $hit->ids();
		$flatData = array_merge($this->ownLinkProperties(object: $hit->object()), $hit->selfData(), $ids);

		return $this->deepLinkRegistry->resolveUrl(
			registerId: $ids['register'],
			schemaId: $ids['schema'],
			objectData: $flatData
		);
	}//end deepLink()

	/**
	 * The object's own properties a deep-link template may name: declared
	 * (not `@self`, not an `_`-prefixed key the pipeline attached, the same
	 * line {@see buildExcerpt()} draws) and scalar, and holding a value. An
	 * empty or blank string and a boolean are left out, so the placeholder
	 * stays unfilled and the hit falls back to OpenRegister's own page: filled
	 * with nothing, `/apps/dossiq/cases/{case}` would become `/apps/dossiq/cases/`
	 * and no brace would be left to notice it by. Values are URL-encoded,
	 * because they land in a path and a value like `../settings` must not
	 * walk out of it.
	 *
	 * @param array<string|int,mixed> $object The serialised object.
	 *
	 * @return array<string,string> Property name to encoded value.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	private function ownLinkProperties(array $object): array {
		$properties = [];
		foreach ($object as $key => $value) {
			$key = (string)$key;
			if (self::isOwnKey(key: $key) === false || self::isLinkableValue(value: $value) === false) {
				continue;
			}

			$properties[$key] = rawurlencode((string)$value);
		}

		return $properties;
	}//end ownLinkProperties()

	/**
	 * Whether a key is one of the object's own properties: not `@self`
	 * metadata and not an `_`-prefixed key the pipeline attached.
	 *
	 * @param string $key The property name.
	 *
	 * @return bool
	 */
	private static function isOwnKey(string $key): bool {
		return $key !== '@self' && str_starts_with($key, '_') === false;
	}//end isOwnKey()

	/**
	 * Whether a value can stand in a link: a non-blank scalar that is not a boolean.
	 *
	 * @param mixed $value The property value.
	 *
	 * @return bool
	 */
	private static function isLinkableValue(mixed $value): bool {
		return is_scalar($value) === true && is_bool($value) === false && trim((string)$value) !== '';
	}//end isLinkableValue()

	/**
	 * Icon precedence:
	 * 1. the schema's own MDI icon (an explicit, per-schema choice by the
	 *    app author), rendered as a self-hosted data: SVG so it renders in
	 *    the search dropdown and passes the image CSP;
	 * 2. the consuming app's registered (rounded) icon;
	 * 3. the generic OpenRegister icon class.
	 * The rounded avatar style only applies to the registered app icon — a
	 * schema glyph is a square monochrome icon. The schema glyph is served
	 * from the icon endpoint as a real same-origin SVG URL and passed as
	 * the THUMBNAIL, because Nextcloud search only paints a thumbnail from
	 * a URL — an icon-class name or a data: URI is not rendered as an image.
	 *
	 * @param ObjectSearchHit $hit The search hit.
	 *
	 * @return array{0: string, 1: string, 2: bool} [thumbnailUrl, icon, rounded]
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private function resolveIcon(ObjectSearchHit $hit): array {
		$mdiIconUrl = $this->formatter->resolveMdiIconUrl(schemaId: $hit->schemaId());
		if ($mdiIconUrl !== null) {
			return [$mdiIconUrl, 'icon-openregister', false];
		}

		$icon = $this->deepLinkRegistry->resolveIcon(
			registerId: $hit->registerId(),
			schemaId: $hit->schemaId()
		) ?? 'icon-openregister';
		$rounded = ($hit->appLabel() !== null);

		return ['', $icon, $rounded];
	}//end resolveIcon()

	/**
	 * Build the result subline: `{Owner} · {Register} · {Schema} — {excerpt}`.
	 *
	 * The owner label is the deep-link display name for claimed pairs, or
	 * `Open Register` for unclaimed pairs. The excerpt is appended when a
	 * term-driven match (or fallback summary/description) is available.
	 *
	 * @param ObjectSearchHit $hit  The search hit.
	 * @param string|null     $term The search term, or null for filter-only.
	 * @param SearchResultDeclaration|null  $declared What the hit's schema declares, or null.
	 * @param ReferenceCardDeclaration|null $card     The reference card the hit's schema declares, or null.
	 *
	 * @return string The composed subline.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md#requirement-a-schema-declares-what-its-reference-card-shows-req-prp-002
	 */
	private function buildSubline(
		ObjectSearchHit $hit,
		?string $term,
		?SearchResultDeclaration $declared = null,
		?ReferenceCardDeclaration $card = null
	): string {
		$subline = implode(' · ', $this->sublineParts(hit: $hit));

		// A declared subline takes the excerpt's place; the owner, register
		// and schema in front of it stay, so the result still says whose it is.
		// The search result's own declaration wins over the card's summary.
		$declaredSubline = ($declared?->subline(object: $hit->object()) ?? self::cardSummary(card: $card, object: $hit->object()));
		if ($declaredSubline !== null) {
			return $subline . ' — ' . $declaredSubline;
		}

		return self::withExcerpt(subline: $subline, excerpt: $this->excerptOf(hit: $hit, term: $term));
	}//end buildSubline()

	/**
	 * The hit's excerpt: the search backend's snippet, else one built around the term.
	 *
	 * @param ObjectSearchHit $hit  The hit.
	 * @param string|null     $term The search term.
	 *
	 * @return string The excerpt, possibly empty.
	 */
	private function excerptOf(ObjectSearchHit $hit, ?string $term): string {
		return (self::snippetText(hit: $hit) ?? $this->buildExcerpt(object: $hit->object(), term: (string)$term));
	}//end excerptOf()

	/**
	 * The subline with the excerpt behind a dash, or alone when there is no excerpt.
	 *
	 * @param string $subline The owner, register and schema.
	 * @param string $excerpt The excerpt, possibly empty.
	 *
	 * @return string
	 */
	private static function withExcerpt(string $subline, string $excerpt): string {
		if ($excerpt === '') {
			return $subline;
		}

		return $subline . ' — ' . $excerpt;
	}//end withExcerpt()

	/**
	 * The card's summary as one line, `Label: value · Label: value`, or null when it shows none.
	 *
	 * The same rows the card of a pasted link shows, so the picker and the
	 * card describe an object the same way.
	 *
	 * @param ReferenceCardDeclaration|null $card   The card, or null.
	 * @param array<string, mixed>          $object The rendered object.
	 *
	 * @return string|null The summary.
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md#requirement-a-schema-declares-what-its-reference-card-shows-req-prp-002
	 */
	private static function cardSummary(?ReferenceCardDeclaration $card, array $object): ?string {
		$rows = ($card?->summaryRows(objectData: $object) ?? []);
		if ($rows === []) {
			return null;
		}

		return implode(' · ', array_map(static fn (array $row): string => $row['label'] . ': ' . $row['value'], $rows));
	}//end cardSummary()

	/**
	 * The matched passage the search attached as `@self.snippet`, as plain text, or null.
	 *
	 * The snippet was taken under REQ-SDL-002's rules (never a write-only or
	 * encrypted property); a subline is text, so the marks are dropped and the
	 * escaping undone.
	 *
	 * @param ObjectSearchHit $hit The search hit.
	 *
	 * @return string|null The passage, or null when the row carries none.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	private static function snippetText(ObjectSearchHit $hit): ?string {
		$text = ($hit->selfData()['snippet']['text'] ?? null);
		if (is_string($text) === false || $text === '') {
			return null;
		}

		return html_entity_decode(strip_tags($text), (ENT_QUOTES | ENT_HTML5), 'UTF-8');
	}//end snippetText()

	/**
	 * The owner, register and schema names a hit's subline names, and the
	 * archive member a content-search hit was found in.
	 *
	 * @param ObjectSearchHit $hit The hit.
	 *
	 * @return array<int, string> The owning app (or Open Register), then the register and schema names when known,
	 *     then `archive › member` for a hit inside a zip attachment.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	private function sublineParts(ObjectSearchHit $hit): array {
		$parts = [self::ownerOf(appLabel: $hit->appLabel())];
		if ($hit->registerId() > 0) {
			$parts[] = $this->formatter->resolveRegisterName(registerId: $hit->registerId());
		}

		if ($hit->schemaId() > 0) {
			$parts[] = $this->formatter->resolveSchemaName(schemaId: $hit->schemaId());
		}

		$member = self::matchedMemberOf(object: $hit->object());
		if ($member !== null) {
			$parts[] = $member;
		}

		return $parts;
	}//end sublineParts()

	/**
	 * The archive and member a content-search hit was found in, as `archive.zip › path/in/archive.pdf`.
	 *
	 * Only for a hit whose matching text is in a member of a zip attachment;
	 * a path inside the archive, never text from it.
	 *
	 * @param array $object The rendered object.
	 *
	 * @return string|null The archive and member, or null for any other hit.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	private static function matchedMemberOf(array $object): ?string {
		$self = ($object['@self'] ?? []);
		if (is_array($self) === false) {
			return null;
		}

		$member = self::nonEmptyString(value: ($self['matchedMember'] ?? null));
		if ($member === null) {
			return null;
		}

		$archive = self::nonEmptyString(value: ($self['matchedFile'] ?? null));
		if ($archive === null) {
			return $member;
		}

		return $archive.' › '.$member;
	}//end matchedMemberOf()

	/**
	 * The owner a subline names: the hit's app, or Open Register.
	 *
	 * @param string|null $appLabel The app label the hit carries.
	 *
	 * @return string The owner.
	 */
	private static function ownerOf(?string $appLabel): string {
		if ($appLabel !== null && $appLabel !== '') {
			return $appLabel;
		}

		return 'Open Register';
	}//end ownerOf()

	/**
	 * Build an excerpt around the first occurrence of the term.
	 *
	 * Walks the object's top-level scalar string values in property order
	 * (skipping `@self`), returns ±EXCERPT_CONTEXT chars around the first
	 * case-insensitive match of the term (ellipsised, matched substring
	 * left verbatim). With no string match — numeric/relational hit or a
	 * filter-only browse — falls back to `summary`, then a truncated
	 * `description`, then an empty string. The object passed in is the
	 * rendered object the user is allowed to read, so field-level security
	 * already redacted hidden fields from the excerpt source.
	 *
	 * @param array $object The rendered object data.
	 * @param string $term The search term (empty for filter-only browse).
	 *
	 * @return string The excerpt, or an empty string.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Excerpt walks fields with several optional paths.
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Excerpt has multiple fallback branches.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private function buildExcerpt(array $object, string $term): string {
		if ($term !== '') {
			$excerpt = $this->termExcerpt(object: $object, term: $term);
			if ($excerpt !== null) {
				return $excerpt;
			}
		}

		return self::fallbackExcerpt(object: $object);
	}//end buildExcerpt()

	/**
	 * The excerpt around the term in the first of the object's own string values that holds it.
	 *
	 * @param array  $object The rendered object data.
	 * @param string $term   The (non-empty) search term.
	 *
	 * @return string|null The excerpt, or null when no own string value holds the term.
	 */
	private function termExcerpt(array $object, string $term): ?string {
		foreach (self::ownStringValues(object: $object) as $value) {
			$excerpt = $this->excerptAround(value: $value, term: $term);
			if ($excerpt !== null) {
				return $excerpt;
			}
		}

		return null;
	}//end termExcerpt()

	/**
	 * The object's own string values, in property order: the only excerpt material.
	 *
	 * `@self` is metadata, and an `_`-prefixed key is reserved: it is
	 * something the pipeline attached, not something the schema declares and
	 * field-level security rendered. Now that file text is in scope, that
	 * distinction is load-bearing. A chunk carries the text of a whole FILE,
	 * which can hold values the reader is redacted out of on the object, so an
	 * excerpt drawn from an attached key would leak past a redaction that the
	 * object itself still honours.
	 *
	 * @param array $object The rendered object data.
	 *
	 * @return list<string>
	 */
	private static function ownStringValues(array $object): array {
		$values = [];
		foreach ($object as $key => $value) {
			if (self::isOwnKey(key: (string)$key) === true && is_string($value) === true) {
				$values[] = $value;
			}
		}

		return $values;
	}//end ownStringValues()

	/**
	 * The excerpt without a term match: the summary, else the description truncated to 100 characters, else ''.
	 *
	 * @param array $object The rendered object data.
	 *
	 * @return string The excerpt, or an empty string.
	 */
	private static function fallbackExcerpt(array $object): string {
		// Fallback chain: summary → truncated description → empty.
		$summary = self::nonEmptyString(value: ($object['summary'] ?? null));
		if ($summary !== null) {
			return $summary;
		}

		$description = (self::nonEmptyString(value: ($object['description'] ?? null)) ?? '');
		if (mb_strlen($description) > 100) {
			return mb_substr($description, 0, 100) . '…';
		}

		return $description;
	}//end fallbackExcerpt()

	/**
	 * Cut a ±context window around the first case-insensitive match of the
	 * term, ellipsising the edges.
	 *
	 * @param string $value The full field value.
	 * @param string $term  The (non-empty) search term.
	 *
	 * @return string|null The ellipsised fragment with the matched substring
	 *                     verbatim, or null when the value does not contain the term.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private function excerptAround(string $value, string $term): ?string {
		$position = mb_stripos($value, $term);
		if ($position === false) {
			return null;
		}

		$range = [
			max(0, ($position - self::EXCERPT_CONTEXT)),
			min(mb_strlen($value), ($position + mb_strlen($term) + self::EXCERPT_CONTEXT)),
		];

		return self::ellipsised(value: $value, range: $range);
	}//end excerptAround()

	/**
	 * The part of a value inside a range, with an ellipsis on each side the value goes on past.
	 *
	 * @param string             $value The value.
	 * @param array{0: int, 1: int} $range The start and end, in characters.
	 *
	 * @return string
	 */
	private static function ellipsised(string $value, array $range): string {
		[$start, $end] = $range;
		$fragment = mb_substr($value, $start, ($end - $start));
		if ($start > 0) {
			$fragment = '…' . $fragment;
		}

		if ($end < mb_strlen($value)) {
			$fragment .= '…';
		}

		return $fragment;
	}//end ellipsised()
}//end class
