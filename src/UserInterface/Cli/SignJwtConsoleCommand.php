<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Jwt\JwtRefusedException;
use App\Core\Application\Jwt\SignJwtCommand;
use App\Core\Application\Jwt\SignJwtHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Signs a JWT (CON-01). The command checks itself that the key, the type and the claims are given: Symfony Console
 * declares them optional, so that a missing one is refused with the reason `invalid_usage` (INV-53).
 */
#[AsCommand(name: 'app:jwt:sign', description: 'Signs a JWT with a JWK')]
final class SignJwtConsoleCommand extends Command
{
    // `UserInterface` does not reach `Core/Domain`: the only reason of its own is written here.
    private const string INVALID_USAGE = 'invalid_usage';

    public function __construct(
        private readonly SignJwtHandler $handler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('key', null, InputOption::VALUE_OPTIONAL, 'Path of a file that holds a JWK')
            ->addOption('alg', null, InputOption::VALUE_OPTIONAL, 'HS256, RS256 or ES256, when the JWK has no "alg"')
            ->addOption('typ', null, InputOption::VALUE_OPTIONAL, 'The type of the JWT, for example JWT')
            ->addArgument('claims', InputArgument::OPTIONAL, 'The JSON text of the claims');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $keyFile = $input->getOption('key');
        $algorithm = $input->getOption('alg');
        $type = $input->getOption('typ');
        $claims = $input->getArgument('claims');
        // `is_file` first: `file_get_contents('')` throws a `ValueError`.
        $jwk = \is_string($keyFile) && is_file($keyFile) ? @file_get_contents($keyFile) : null;
        if (!\is_string($jwk) || !\is_string($type) || !\is_string($claims)) {
            return self::refuse($output, self::INVALID_USAGE, 'The command needs --key, --typ, the claims and a readable key file.');
        }

        try {
            $jwt = ($this->handler)(new SignJwtCommand($jwk, \is_string($algorithm) ? $algorithm : null, $type, $claims));
        } catch (JwtRefusedException $refusal) {
            return self::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($jwt, OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    /**
     * Writes the reason and the message of a refusal on the error output, and nothing on the standard output (INV-52).
     */
    private static function refuse(OutputInterface $output, string $reason, string $message): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $errorOutput->writeln($reason . ': ' . $message, OutputInterface::OUTPUT_RAW);

        return Command::FAILURE;
    }
}
