<?php

declare(strict_types=1);

namespace Kaly\Core\Feedback;

use Kaly\Ex;
use Kaly\Http\Session\SessionInterface;

/**
 * Temporary session persistence for user feedback.
 *
 * The service is stateless and receives its session explicitly, like Csrf.
 * Messages are appended in order as serialization-safe arrays. consume() is
 * the only read operation and is deliberately destructive: rendering layers
 * must opt into consumption instead of accidentally draining feedback during
 * partial or AJAX rendering.
 *
 * @experimental The feedback contract is being proven with consumers
 */
final class Flash
{
    public const SESSION_KEY = '_feedback';

    public function add(SessionInterface $session, Message ...$messages): void
    {
        if ($messages === []) {
            return;
        }

        $rows = [];
        foreach ($this->storedMessages($session) as $message) {
            $rows[] = $message->toArray();
        }
        foreach ($messages as $message) {
            $rows[] = $message->toArray();
        }

        $session->set(self::SESSION_KEY, $rows);
    }

    /**
     * Read and remove every pending message, preserving their order.
     *
     * @return list<Message>
     */
    public function consume(SessionInterface $session): array
    {
        $messages = self::decode($session->get(self::SESSION_KEY, []));
        $session->remove(self::SESSION_KEY);
        return $messages;
    }

    public function clear(SessionInterface $session): void
    {
        $session->remove(self::SESSION_KEY);
    }

    /**
     * @return list<Message>
     */
    private function storedMessages(SessionInterface $session): array
    {
        return self::decode($session->get(self::SESSION_KEY, []));
    }

    /**
     * @return list<Message>
     */
    private static function decode(mixed $stored): array
    {
        if (!is_array($stored)) {
            throw new Ex('Invalid feedback session storage');
        }

        $messages = [];
        foreach ($stored as $row) {
            if (!is_array($row)) {
                throw new Ex('Invalid feedback session entry');
            }
            $messages[] = Message::fromArray($row);
        }
        return $messages;
    }
}
