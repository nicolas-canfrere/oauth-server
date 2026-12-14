<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Jwt\JwtRefusedException;
use App\Core\Application\Jwt\SignJwtCommand;
use App\Core\Application\Jwt\SignJwtHandler;
use App\Core\Application\Jwt\SignJwtWithServerKeyCommand;
use App\Core\Application\Jwt\SignJwtWithServerKeyHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Signs a JWT with a JWK, or with the active key of the server. The command checks itself that exactly one of `--key`
 * and `--server-key`, the type and the claims are given, and `--alg` with `--server-key`: Symfony Console declares them
 * optional, so that a missing one is refused with the reason `invalid_usage`.
 */
#[AsCommand(name: 'app:jwt:sign', description: 'Signs a JWT with a JWK or with the active key of the server')]
final class SignJwtConsoleCommand extends Command
{
    public function __construct(
        private readonly SignJwtHandler $handler,
        private readonly SignJwtWithServerKeyHandler $serverKeyHandler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('key', null, InputOption::VALUE_OPTIONAL, 'Path of a file that holds a JWK')
            ->addOption('server-key', null, InputOption::VALUE_NONE, 'Sign with the active key of the server for --alg, instead of --key')
            ->addOption('alg', null, InputOption::VALUE_OPTIONAL, 'HS256, RS256 or ES256, when the JWK has no "alg"; required with --server-key')
            ->addOption('typ', null, InputOption::VALUE_OPTIONAL, 'The type of the JWT, for example JWT')
            ->addArgument('claims', InputArgument::OPTIONAL, 'The JSON text of the claims');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $command = self::command($input);
        if ($command === null) {
            return ConsoleProtocol::refuseUsage(
                $output,
                'The command needs either --key and a readable key file or --server-key and --alg, --typ and the claims.',
            );
        }

        try {
            $jwt = $this->sign($command);
        } catch (JwtRefusedException $refusal) {
            return ConsoleProtocol::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($jwt, OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    private function sign(SignJwtCommand|SignJwtWithServerKeyCommand $command): string
    {
        return $command instanceof SignJwtCommand ? ($this->handler)($command) : ($this->serverKeyHandler)($command);
    }

    /**
     * @return SignJwtCommand|SignJwtWithServerKeyCommand|null the command with the JWK of `--key`, or with the
     *                                                         algorithm of `--server-key`; null when an input is
     *                                                         missing
     */
    private static function command(InputInterface $input): SignJwtCommand|SignJwtWithServerKeyCommand|null
    {
        $type = ConsoleProtocol::option($input, 'typ');
        $claims = $input->getArgument('claims');
        if ($type === null || !\is_string($claims)) {
            return null;
        }

        return $input->getOption('server-key') === true
            ? self::serverKeyCommand($input, $type, $claims)
            : self::keyCommand($input, $type, $claims);
    }

    /**
     * @return SignJwtCommand|null the command, or null when the key file is not given or cannot be read
     */
    private static function keyCommand(InputInterface $input, string $type, string $claims): ?SignJwtCommand
    {
        $jwk = ConsoleProtocol::fileContent(ConsoleProtocol::option($input, 'key'));

        return $jwk === null ? null : new SignJwtCommand($jwk, ConsoleProtocol::option($input, 'alg'), $type, $claims);
    }

    /**
     * @return SignJwtWithServerKeyCommand|null the command, or null when `--alg` is missing or empty, or when `--key`
     *                                          is given too
     */
    private static function serverKeyCommand(InputInterface $input, string $type, string $claims): ?SignJwtWithServerKeyCommand
    {
        $algorithm = ConsoleProtocol::option($input, 'alg') ?? '';

        return ConsoleProtocol::option($input, 'key') === null && $algorithm !== ''
            ? new SignJwtWithServerKeyCommand($algorithm, $type, $claims)
            : null;
    }
}
