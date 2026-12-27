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
use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaLabelsInterface;
use OCA\OpenRegister\Service\Reference\ReferenceCardDeclaration;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Search\SearchResultEntry;

/**
 * Builds a `SearchResultEntry` for one OpenRegister object search result row.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
final class ObjectSearchResultFormatter implements ObjectSearchResultFormatterInterface {

	/**
	 * Reads a stored title in the reader's language.
	 *
	 * @var SearchHitLanguage
	 */
	private readonly SearchHitLanguage $language;

	/**
	 * Draws the excerpt line.
	 *
	 * @var SearchHitExcerpt
	 */
	private readonly SearchHitExcerpt $excerpt;

	/**
	 * Builds the links of a hit.
	 *
	 * @var SearchHitLinks
	 */
	private readonly SearchHitLinks $links;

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
		IURLGenerator $urlGenerator,
		private readonly AppDeepLinksInterface $deepLinkRegistry,
		private readonly RegisterSchemaLabelsInterface $formatter,
		private readonly ?SearchResultDeclarations $declarations = null,
		?IFactory $l10nFactory = null,
	) {
		$this->language = new SearchHitLanguage(l10nFactory: $l10nFactory);
		$this->excerpt  = new SearchHitExcerpt();
		$this->links    = new SearchHitLinks(urlGenerator: $urlGenerator, deepLinkRegistry: $deepLinkRegistry, excerpt: $this->excerpt);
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

		$objectUrl = $this->links->objectUrl(hit: $hit);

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
		return $this->links->fileUrl(ids: self::hitOf(result: $owner)->ids(), fileId: $fileId);
	}//end fileUrl()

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
		return ($this->language->localised(value: ($hit->object()['title'] ?? null)) ?? self::fallbackTitle(hit: $hit));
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
		return (self::snippetText(hit: $hit) ?? $this->excerpt->of(object: $hit->object(), term: (string)$term));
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
}//end class
