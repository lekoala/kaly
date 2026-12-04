<?php

declare(strict_types=1);

namespace Kaly\Core\Feedback;

use Kaly\Ex;
use Kaly\Http\Session\SessionInterface;

/**
 * Temporary session persistence for user feedback.
 *
 * The service is stateless and receives its session explicitly, like Csrf;
 * its storage key is immutable configuration, not request state. Messages are
 * appended in order as serialization-safe arrays. consume() is
 * the only read operation and is deliberately destructive: rendering layers
 * must opt into consumption instead of accidentally draining feedback during
 * partial or AJAX rendering.
 *
 * @experimental The feedback contract is being proven with consumers
 */
final class Flash
{
    public const SESSION_KEY = '_feedback';

    public function __construct(
        private readonly string $storageKey = self::SESSION_KEY,
    ) {
        if ($storageKey === '') {
            throw new Ex('Feedback storage key must not be empty');
        }
    }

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

        $session->set($this->storageKey, $rows);
    }

    /**
     * Read and remove every pending message, preserving their order.
     *
     * @return list<Message>
     */
    public function consume(SessionInterface $session): array
    {
        return self::decode($session->pull($this->storageKey, []));
    }

    public function clear(SessionInterface $session): void
    {
        $session->remove($this->storageKey);
    }

    /**
     * @return list<Message>
     */
    private function storedMessages(SessionInterface $session): array
    {
        return self::decode($session->get($this->storageKey, []));
    }

    /**
     * Existing session storage is untrusted: valid rows survive, malformed
     * rows are dropped. Application messages passed to add() still fail loudly
     * through Message::toArray().
     *
     * @return list<Message>
     */
    private static function decode(mixed $stored): array
    {
        if (!is_array($stored)) {
            return [];
        }

        $messages = [];
        foreach ($stored as $row) {
            if (!is_array($row)) {
                continue;
            }
            try {
                $messages[] = Message::fromArray($row);
            } catch (Ex) {
                // Malformed persisted entries are discarded, not fatal
                // @mago-expect lint:no-empty-catch-clause
            }
        }
        return $messages;
    }
}
