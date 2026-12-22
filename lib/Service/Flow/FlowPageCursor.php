<?php

/**
 * The page cursor a repeat step hands its source, one page at a time.
 *
 * A repeat step in cursor paging asks its source for ONE page per pass. The
 * source reads the page at {@see self::current()} and answers where the next
 * page starts ({@see self::next()}) or that this page was the last
 * ({@see self::last()}). The cursor is whatever the source needs to find the
 * next page (a page number, a token, a URL), as long as it is JSON.
 *
 * Like the step report, this handle travels in the node context, under
 * {@see self::CONTEXT_KEY}, and only into the source's dispatch.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Where the current page starts, and what the source said about the next one.
 */
final class FlowPageCursor {

	/**
	 * The context key this handle travels under.
	 */
	public const CONTEXT_KEY = '_pageCursor';

	/**
	 * Whether the source said anything about the next page.
	 *
	 * @var boolean
	 */
	private bool $answered = false;

	/**
	 * Where the next page starts, or null after the last page.
	 *
	 * @var mixed
	 */
	private mixed $next = null;

	/**
	 * Hand the source the page at this cursor.
	 *
	 * @param mixed $current Where the page starts; null for the first page.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function __construct(private readonly mixed $current=null) {
	}//end __construct()

	/**
	 * The cursor handed to the source in a node context, or null when it is not paged by cursor.
	 *
	 * @param array<string, mixed> $context The node context.
	 *
	 * @return self|null The cursor.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public static function fromContext(array $context): ?self {
		$cursor = ($context[self::CONTEXT_KEY] ?? null);
		if ($cursor instanceof self) {
			return $cursor;
		}

		return null;
	}//end fromContext()

	/**
	 * Where the page to read starts; null for the first page.
	 *
	 * @return mixed The cursor.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function current(): mixed {
		return $this->current;
	}//end current()

	/**
	 * Say where the next page starts. A null cursor means there is none.
	 *
	 * @param mixed $cursor The next page's cursor, JSON-serialisable.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function next(mixed $cursor): void {
		$this->answered = true;
		$this->next = $cursor;
	}//end next()

	/**
	 * Say this page was the last.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function last(): void {
		$this->next(cursor: null);
	}//end last()

	/**
	 * Whether the source said where the next page starts or that there is none.
	 *
	 * @return bool True once answered.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function answered(): bool {
		return $this->answered;
	}//end answered()

	/**
	 * Whether there is a next page.
	 *
	 * @return bool True when the source named one.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function hasNext(): bool {
		return $this->next !== null;
	}//end hasNext()

	/**
	 * Where the next page starts, or null.
	 *
	 * @return mixed The next cursor.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function nextCursor(): mixed {
		return $this->next;
	}//end nextCursor()
}//end class
