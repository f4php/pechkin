<?php

declare(strict_types=1);

namespace F4\Tests\DataType;

use F4\Pechkin\DataType\BotCommand;
use F4\Tests\DataType\FixtureAwareTrait;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function str_repeat;

final class BotCommandTest extends TestCase
{
    use FixtureAwareTrait;

    public function testFromArrayCreatesCorrectStructure(): void
    {
        $data = $this->loadFixture('bot_command_full.json');
        $botCommand = BotCommand::fromArray($data);

        $this->assertInstanceOf(BotCommand::class, $botCommand);
        $this->assertSame('start', $botCommand->command);
        $this->assertSame('Test description', $botCommand->description);
        $this->assertSame(true, $botCommand->is_ephemeral);
    }

    public function testFromArrayToArrayRoundtrip(): void
    {
        $data = $this->loadFixture('bot_command_minimal.json');
        $botCommand = BotCommand::fromArray($data);
        $this->assertEquals($data, $botCommand->toArray());
    }

    public static function validCommands(): array
    {
        return [
            'letters' => ['start'],
            'digits and underscores' => ['report_2026'],
            'one character' => ['a'],
            '32 characters' => [str_repeat('a', 32)],
        ];
    }

    #[DataProvider('validCommands')]
    public function testAcceptsValidCommand(string $command): void
    {
        $this->assertSame($command, new BotCommand($command, 'Description')->command);
    }

    public static function invalidCommands(): array
    {
        return [
            'leading slash' => ['/start'],
            'uppercase letters' => ['Start'],
            'punctuation' => ['start!'],
            'space' => ['my command'],
            'non-English letters' => ['старт'],
            'empty' => [''],
            'trailing newline' => ["start\n"],
            '33 characters' => [str_repeat('a', 33)],
        ];
    }

    #[DataProvider('invalidCommands')]
    public function testRejectsInvalidCommand(string $command): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BotCommand($command, 'Description');
    }

    public function testAcceptsDescriptionOf256Characters(): void
    {
        $description = str_repeat('я', 256);
        $this->assertSame($description, new BotCommand('start', $description)->description);
    }

    public static function invalidDescriptions(): array
    {
        return [
            'empty' => [''],
            '257 characters' => [str_repeat('a', 257)],
        ];
    }

    #[DataProvider('invalidDescriptions')]
    public function testRejectsInvalidDescription(string $description): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Description must be 1-256 characters');
        new BotCommand('start', $description);
    }
}
