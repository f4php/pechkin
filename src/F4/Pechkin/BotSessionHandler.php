<?php

declare(strict_types=1);

namespace F4\Pechkin;

use LogicException,
    SessionHandlerInterface as PhpSessionHandlerInterface;
use F4\{
    SessionRuntime,
    SessionRuntimeLevel,
};
use F4\Core\SessionHandler;

/**
 * The session of a bot's webhook route, keyed by user or chat instead of a cookie.
 *
 * Mount it on the webhook route with Route::setSessionHandler(): F4 selects it for the route
 * before the update has been read, so start() only takes the route's scope, and the session
 * itself starts in startFor(), once Bot::interceptWebhook() knows the key. Storage, locking
 * and saving are F4's and PHP's, as for any other F4 session.
 */
class BotSessionHandler extends SessionHandler
{
    public const string DEFAULT_NAME = 'PECHKIN_SESSION_ID';

    public function __construct(
        ?PhpSessionHandlerInterface $storage = null,
        string $name = self::DEFAULT_NAME,
    ) {
        parent::__construct(storage: $storage, name: $name);
    }

    /**
     * Called by F4 when the route's scope begins, with $_SESSION already cleared of the session
     * below. The key is not known yet: start nothing.
     */
    public function start(): bool
    {
        return true;
    }

    /**
     * Starts the bot's session under $key. The key comes from a verified update, not from the
     * client, so validateId() accepts it, as an ID this handler set itself, even in strict mode.
     */
    public function startFor(string $key): bool
    {
        if (!$this->isSelected()) {
            throw new LogicException(message: 'The bot\'s session handler is not selected for this route. Mount it with ->setSessionHandler($bot->getSessionHandler()) on the webhook route');
        }
        if ($this->started && $this->sessionId === $key) {
            return true;
        }
        $this->sessionId = $key;
        return parent::start();
    }

    /** Whether F4 has selected this handler for the current scope */
    public function isSelected(): bool
    {
        $level = SessionRuntime::getCurrentLevel() ?? SessionRuntimeLevel::APP;
        return SessionRuntime::getHandler($level) === $this;
    }

    /**
     * get(), set(), regenerate() and reset() need the session, and it can only start with a key:
     * refuse to start one without it.
     */
    protected function ensureStarted(): void
    {
        if (!$this->started) {
            throw new LogicException(message: 'The bot\'s session starts in Bot::interceptWebhook(), once the update is known');
        }
    }
}
