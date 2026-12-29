<?php

/**
 * RetrievedContextBuilder
 *
 * Builds the chat context text and sources from search results, within the
 * agent's file and object source limits.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Mcp\Service\Chat
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Service\Chat;

use Psr\Log\LoggerInterface;

/**
 * Walks search results in order and keeps each one that fits the source
 * limits, until both limits are reached.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class RetrievedContextBuilder {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logs results that are skipped.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Turn the search results into sources and context text, up to the limit per source type.
	 *
	 * @param array $results  The search results.
	 * @param array $settings The search settings.
	 *
	 * @return array{text: string, sources: list<array<string, mixed>>, fileSources: int, objectSources: int}
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function build(array $results, array $settings): array {
		$context = ['text' => '', 'sources' => [], 'fileSources' => 0, 'objectSources' => 0, 'settings' => $settings];
		foreach ($results as $result) {
			if ($this->acceptsResult(result: $result, context: $context) === false) {
				continue;
			}
			$context = $this->withSource(context: $context, result: $result);
			if ($this->hasAllSources(context: $context) === true) {
				break;
			}
		}//end foreach

		unset($context['settings']);
		return $context;
	}//end build()
	/**
	 * Whether a result becomes a source: it is an array, and its type is searched and has room.
	 *
	 * A result that is not an array is logged and skipped.
	 *
	 * @param mixed $result  The search result.
	 * @param array $context The context so far, with the settings and the counts per type.
	 *
	 * @return bool True when the result becomes a source.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function acceptsResult(mixed $result, array $context): bool {
		if (is_array($result) === false) {
			$this->logger->warning(
				message: '[ContextRetrievalHandler] Skipping non-array result',
				context: ['file' => __FILE__, 'line' => __LINE__, 'resultType' => gettype($result), 'resultValue' => $result]
			);
			return false;
		}

		return $this->typeHasRoom(result: $result, context: $context);
	}//end acceptsResult()
	/**
	 * Whether a result's type is searched and its type still has room under its limit.
	 *
	 * @param array $result  The search result.
	 * @param array $context The context so far, with the settings and the counts per type.
	 *
	 * @return bool True when the result's type takes another source.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function typeHasRoom(array $result, array $context): bool {
		$settings = $context['settings'];
		$type = ($result['entity_type'] ?? '');
		if ($type === 'file') {
			return $settings['includeFiles'] !== false && ($context['fileSources'] >= $settings['numSourcesFiles']) === false;
		}

		if ($type === 'object') {
			return $settings['includeObjects'] !== false && ($context['objectSources'] >= $settings['numSourcesObjects']) === false;
		}

		return true;
	}//end typeHasRoom()
	/**
	 * The context with the result added as a source: in the sources, the count of its type and the text.
	 *
	 * @param array $context The context so far.
	 * @param array $result  The search result.
	 *
	 * @return array The context with the source added.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function withSource(array $context, array $result): array {
		$source = (new RetrievedSource(result: $result))->toArray();
		$context['sources'][] = $source;
		$type = ($result['entity_type'] ?? '');
		if ($type === 'file') {
			$context['fileSources']++;
		} elseif ($type === 'object') {
			$context['objectSources']++;
		}

		$context['text'] .= "Source: {$source['name']}\n";
		$context['text'] .= "{$source['text']}\n\n";
		return $context;
	}//end withSource()
	/**
	 * Whether every searched source type has reached its limit.
	 *
	 * @param array $context The context so far, with the settings and the counts per type.
	 *
	 * @return bool True when no more sources are needed.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function hasAllSources(array $context): bool {
		$settings = $context['settings'];
		$filesDone = $settings['includeFiles'] === false || $context['fileSources'] >= $settings['numSourcesFiles'];
		$objectsDone = $settings['includeObjects'] === false || $context['objectSources'] >= $settings['numSourcesObjects'];
		return $filesDone === true && $objectsDone === true;
	}//end hasAllSources()
}//end class
