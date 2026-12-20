<?php

/**
 * PollDraftParams: the poll a create-and-link request describes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Service\PollDraft;
use OCP\IRequest;
use Throwable;

/**
 * Reads `title`, `description`, `type`, `options` and `deadline` off the request into a PollDraft.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
 */
final class PollDraftParams {
	/**
	 * Read from this request.
	 *
	 * @param IRequest $request The create-and-link request.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The draft the params describe, with its options and deadline.
	 *
	 * @return PollDraft The draft; its title may be empty, which the caller refuses.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	public function draft(): PollDraft {
		$title       = (string)$this->request->getParam('title', '');
		$description = (string)$this->request->getParam('description', '');
		$type        = (string)$this->request->getParam('type', 'textPoll');
		$draft       = (new PollDraft(title: $title, description: $description))->withType(type: $type);

		return $draft->withOptions(
			options: $this->options(rawOptions: $this->request->getParam('options', [])),
			deadline: $this->deadline(deadline: $this->request->getParam('deadline'))
		);
	}//end draft()

	/**
	 * The option texts of the `options` param: strings as given, `{text|label}` objects by their text.
	 *
	 * @param mixed $rawOptions The param's value.
	 *
	 * @return string[] The texts; anything else is skipped.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	private function options(mixed $rawOptions): array {
		if (is_array($rawOptions) === false) {
			return [];
		}

		$options = [];
		foreach ($rawOptions as $option) {
			if (is_string($option) === true) {
				$options[] = $option;
			} elseif (is_array($option) === true) {
				$options[] = (string)($option['text'] ?? $option['label'] ?? '');
			}
		}

		return $options;
	}//end options()

	/**
	 * The deadline the `deadline` param names; null when absent, empty or unparsable.
	 *
	 * @param mixed $deadline The param's value.
	 *
	 * @return DateTime|null The deadline.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	private function deadline(mixed $deadline): ?DateTime {
		if ($deadline === null || $deadline === '') {
			return null;
		}

		try {
			return new DateTime((string)$deadline);
		} catch (Throwable $e) {
			return null;
		}
	}//end deadline()
}//end class
