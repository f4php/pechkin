<?php

declare(strict_types=1);

namespace F4\Tests;

use F4\Pechkin\{
    Client,
    Context,
    On,
    When,
    DataType\Update,
};
use PHPUnit\Framework\TestCase;

use function
    mb_convert_encoding,
    strlen,
    strpos;

/**
 * Entity matchers (On::mention(), On::command() and the like) must cut entity text by
 * UTF-16 code units, as Telegram counts offset and length, not by characters.
 */
final class OnEntityTest extends TestCase
{
    private static function context(string $text, string $entityType, string $entityText, string $textField = 'text'): Context
    {
        // Offset and length in UTF-16 code units, computed the way Telegram does
        $utf16 = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        $offset = strpos($utf16, mb_convert_encoding($entityText, 'UTF-16LE', 'UTF-8')) / 2;
        $length = strlen(mb_convert_encoding($entityText, 'UTF-16LE', 'UTF-8')) / 2;
        $entitiesField = $textField === 'caption' ? 'caption_entities' : 'entities';

        return new Context(
            client: new Client('123:test'),
            update: Update::fromArray([
                'update_id' => 1,
                'message' => [
                    'message_id' => 1,
                    'date' => 1765101600,
                    'chat' => ['id' => -100123, 'type' => 'supergroup', 'title' => 'Group'],
                    'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Ada'],
                    $textField => $text,
                    $entitiesField => [
                        ['type' => $entityType, 'offset' => $offset, 'length' => $length],
                    ],
                ],
            ]),
        );
    }

    private static function mention(): On
    {
        return On::mention(When::equals('@my_bot'), fn () => null);
    }

    public function testMentionInPlainText(): void
    {
        $this->assertTrue(self::mention()->checkMatch(self::context('hey @my_bot help', 'mention', '@my_bot')));
    }

    public function testMentionAfterBmpMultibyteText(): void
    {
        $this->assertTrue(self::mention()->checkMatch(self::context('Привет, @my_bot', 'mention', '@my_bot')));
    }

    public function testMentionAfterEmojiOutsideBmp(): void
    {
        // 😀 is one character but two UTF-16 code units
        $this->assertTrue(self::mention()->checkMatch(self::context('😀 @my_bot', 'mention', '@my_bot')));
    }

    public function testMentionAfterSeveralEmoji(): void
    {
        $this->assertTrue(self::mention()->checkMatch(self::context('👍🏽🎉 hi @my_bot', 'mention', '@my_bot')));
    }

    public function testMentionInCaptionAfterEmoji(): void
    {
        $this->assertTrue(self::mention()->checkMatch(self::context('📷 look @my_bot', 'mention', '@my_bot', 'caption')));
    }

    public function testOtherMentionAfterEmojiDoesNotMatch(): void
    {
        $this->assertFalse(self::mention()->checkMatch(self::context('😀 @other_bot', 'mention', '@other_bot')));
    }

    public function testEmojiInsideEntityIsPassedWhole(): void
    {
        $on = On::hashtag(When::equals('#🎉party'), fn () => null);
        $this->assertTrue($on->checkMatch(self::context('🎉 #🎉party', 'hashtag', '#🎉party')));
    }

    public function testMentionIgnoringCaseAfterEmoji(): void
    {
        $on = On::mention(When::equalsIgnoringCase('@my_bot'), fn () => null);
        $this->assertTrue($on->checkMatch(self::context('😀 @My_Bot', 'mention', '@My_Bot')));
    }

    public function testCommandAfterEmoji(): void
    {
        $on = On::command('/start', fn () => null);
        $this->assertTrue($on->checkMatch(self::context('😀 /start', 'bot_command', '/start')));
    }
}
