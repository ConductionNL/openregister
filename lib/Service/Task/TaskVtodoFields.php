<?php

/**
 * Reads the engine-owned fields out of a VTODO document.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-projection-is-idempotent-and-does-not-feed-itself
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Parser\MimeDir;
use Throwable;

/**
 * The parsing half of {@see TaskCalendarProjector}: a VTODO document in, its engine-owned fields out.
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-projection-is-idempotent-and-does-not-feed-itself
 */
class TaskVtodoFields {

	/**
	 * The engine-owned fields of a VTODO document, or null when it is no VTODO.
	 *
	 * @param string $calendarData The VCALENDAR document.
	 *
	 * @return array{task: string, status: string, summary: string, description: string,
	 *     due: string, priority: string, assignee: string}|null The fields.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-projection-is-idempotent-and-does-not-feed-itself
	 */
	public function engineFields(string $calendarData): ?array {
		$vtodo = $this->firstVtodo(calendarData: $calendarData);
		if ($vtodo === null) {
			return null;
		}

		return [
			'task' => $this->value(component: $vtodo, name: TaskCalendarProjector::PROP_TASK),
			'status' => strtoupper(trim($this->value(component: $vtodo, name: 'STATUS'))),
			'summary' => $this->value(component: $vtodo, name: 'SUMMARY'),
			'description' => $this->value(component: $vtodo, name: 'DESCRIPTION'),
			'due' => $this->dueOf(vtodo: $vtodo),
			'priority' => $this->value(component: $vtodo, name: 'PRIORITY'),
			'assignee' => $this->value(component: $vtodo, name: TaskCalendarProjector::PROP_ASSIGNEE),
		];
	}//end engineFields()

	/**
	 * The first VTODO of a VCALENDAR document, or null when there is none.
	 *
	 * @param string $calendarData The document.
	 *
	 * @return Component|null The VTODO.
	 */
	private function firstVtodo(string $calendarData): ?Component {
		try {
			$document = (new MimeDir())->parse($calendarData);
		} catch (Throwable) {
			return null;
		}

		if (($document instanceof VCalendar) === false) {
			return null;
		}

		$vtodo = ($document->select('VTODO')[0] ?? null);
		if (($vtodo instanceof Component) === false) {
			return null;
		}

		return $vtodo;
	}//end firstVtodo()

	/**
	 * A VTODO's DUE as a unix timestamp, its raw value when unparseable, or ''.
	 *
	 * @param Component $vtodo The VTODO.
	 *
	 * @return string The due value.
	 */
	private function dueOf(Component $vtodo): string {
		$dueProperty = ($vtodo->select('DUE')[0] ?? null);
		if ($dueProperty === null) {
			return '';
		}

		try {
			return (string)$dueProperty->getDateTime()->getTimestamp();
		} catch (Throwable) {
			return (string)$dueProperty;
		}
	}//end dueOf()

	/**
	 * One property's string value on a component, or '' when absent.
	 *
	 * @param Component $component The component.
	 * @param string $name The property name.
	 *
	 * @return string The value.
	 */
	private function value(Component $component, string $name): string {
		$property = ($component->select($name)[0] ?? null);
		if ($property === null) {
			return '';
		}

		return (string)$property;
	}//end value()
}//end class
