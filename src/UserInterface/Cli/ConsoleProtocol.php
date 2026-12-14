<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * What the console commands share: how they read their inputs, and how they write a refusal.
 */
final class ConsoleProtocol
{
    // `UserInterface` does not reach `Core/Domain`: the only reason of its own is written here.
    private const string INVALID_USAGE = 'invalid_usage';

    /**
     * Writes the reason and the message of a refusal on the error output, and nothing on the standard output.
     */
    public static function refuse(OutputInterface $output, string $reason, string $message): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $errorOutput->writeln($reason . ': ' . $message, OutputInterface::OUTPUT_RAW);

        return Command::FAILURE;
    }

    /**
     * Refuses an input that is missing, or that the command does not accept.
     */
    public static function refuseUsage(OutputInterface $output, string $message): int
    {
        return self::refuse($output, self::INVALID_USAGE, $message);
    }

    /**
     * @return string|null the value of the option, null when it is absent or given without a value
     */
    public static function option(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return \is_string($value) ? $value : null;
    }

    /**
     * @return string|null the value of the argument, null when it is absent or empty
     */
    public static function filledArgument(InputInterface $input, string $name): ?string
    {
        $value = $input->getArgument($name);

        return \is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return string|null the content of the file, or null when it cannot be read
     */
    public static function fileContent(?string $path): ?string
    {
        // `is_file` first: `file_get_contents('')` throws a `ValueError`.
        $content = $path !== null && is_file($path) ? @file_get_contents($path) : false;

        return $content === false ? null : $content;
    }
}
