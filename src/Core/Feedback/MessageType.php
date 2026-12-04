<?php

declare(strict_types=1);

namespace Kaly\Core\Feedback;

/**
 * The semantic severity of user-facing feedback.
 *
 * These values describe intent, never a CSS class or a design-system variant:
 * consumers map them to their own presentation conventions.
 *
 * @experimental The feedback contract is being proven with consumers
 */
enum MessageType: string
{
    case Success = 'success';
    case Info = 'info';
    case Warning = 'warning';
    case Error = 'error';
}
