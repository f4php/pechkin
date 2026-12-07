<?php

declare(strict_types=1);

namespace F4\Tests;

use F4\Core\Request;
use F4\Pechkin\{
    Bot,
    Context,
    On,
    When,
};
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

use function
    ini_get,
    ini_set,
    mkdir,
    session_id,
    session_start,
    session_write_close,
    sys_get_temp_dir,
    uniqid;

/**
 * Bot sessions are keyed by user or chat, with IDs Pechkin chooses. They must persist
 * with session.use_strict_mode on, and leave the app's session settings as they were.
 */
#[RunTestsInSeparateProcesses]
final class BotSessionTest extends TestCase
{
    private const string APP_GC_MAXLIFETIME = '1440';

    protected function setUp(): void
    {
        $path = sys_get_temp_dir() . '/pechkin-session-test-' . uniqid();
        mkdir($path);
        ini_set('session.save_path', $path);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_cookies', '1');
        ini_set('session.gc_maxlifetime', self::APP_GC_MAXLIFETIME);
    }

    private static function request(): Request
    {
        return Request::fromPsr(new ServerRequest('POST', '/bot.json'))->setParameters([
            'update_id' => 1,
            'message' => [
                'message_id' => 1,
                'date' => 1765101600,
                'chat' => ['id' => 42, 'type' => 'private'],
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Ada'],
                'text' => 'hi',
            ],
        ]);
    }

    /** A bot that counts the updates of each user in $_SESSION, and reports the count */
    private static function countingBot(?int &$count): Bot
    {
        return new Bot('123:test')->register(
            On::message(When::any(), function (Context $context) use (&$count): void {
                $_SESSION['count'] = ($_SESSION['count'] ?? 0) + 1;
                $count = $_SESSION['count'];
            }),
        );
    }

    public function testSessionPersistsAcrossUpdatesWithStrictMode(): void
    {
        $count = null;
        $bot = self::countingBot($count);

        $bot->interceptWebhook(self::request());
        $this->assertSame(1, $count);

        $bot->interceptWebhook(self::request());
        $this->assertSame(2, $count, 'the second update must see what the first one stored');
    }

    public function testAppSessionSettingsAreRestoredAfterTheUpdate(): void
    {
        $count = null;
        self::countingBot($count)->interceptWebhook(self::request());

        $this->assertSame('1', ini_get('session.use_strict_mode'));
        $this->assertSame('1', ini_get('session.use_cookies'));
        $this->assertSame(self::APP_GC_MAXLIFETIME, ini_get('session.gc_maxlifetime'));

        // Strict mode applies again: an unknown ID is replaced, not accepted
        session_id('planted-by-attacker');
        session_start(['use_cookies' => false]);
        $this->assertNotSame('planted-by-attacker', session_id());
        session_write_close();
    }

    public function testAppSessionIsRestoredWithItsData(): void
    {
        session_start(['use_cookies' => false]);
        $appSessionId = session_id();
        $_SESSION['app'] = 'kept';

        $count = null;
        self::countingBot($count)->interceptWebhook(self::request());

        $this->assertSame($appSessionId, session_id());
        $this->assertSame('kept', $_SESSION['app'] ?? null);
        $this->assertArrayNotHasKey('count', $_SESSION, 'the bot writes to its own session, not the app\'s');
        $this->assertSame('1', ini_get('session.use_strict_mode'));
        session_write_close();
    }
}
