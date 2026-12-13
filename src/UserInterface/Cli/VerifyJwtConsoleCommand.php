<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Jwt\JwtRefusedException;
use App\Core\Application\Jwt\VerifyJwtHandler;
use App\Core\Application\Jwt\VerifyJwtQuery;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Verifies a JWT. The command checks itself that the key, the type and the token are given, and that exactly
 * one of `--iss` and `--no-iss`, and exactly one of `--aud` and `--no-aud`, are given: Symfony Console declares them
 * optional, so that a missing one is refused with the reason `invalid_usage`. The command has no clock: only
 * the handler reads the current instant.
 */
#[AsCommand(name: 'app:jwt:verify', description: 'Verifies a JWT with a JWK')]
final class VerifyJwtConsoleCommand extends Command
{
    // `UserInterface` does not reach `Core/Domain`: the only reason of its own is written here.
    private const string INVALID_USAGE = 'invalid_usage';

    public function __construct(
        private readonly VerifyJwtHandler $handler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('key', null, InputOption::VALUE_OPTIONAL, 'Path of a file that holds a JWK, private or public')
            ->addOption('alg', null, InputOption::VALUE_OPTIONAL, 'HS256, RS256 or ES256, when the JWK has no "alg"')
            ->addOption('typ', null, InputOption::VALUE_OPTIONAL, 'The expected type of the JWT, for example JWT')
            ->addOption('iss', null, InputOption::VALUE_OPTIONAL, 'The expected issuer')
            ->addOption('no-iss', null, InputOption::VALUE_NONE, 'Expect no issuer')
            ->addOption('aud', null, InputOption::VALUE_OPTIONAL, 'The expected audience')
            ->addOption('no-aud', null, InputOption::VALUE_NONE, 'Expect no audience')
            ->addOption('no-exp', null, InputOption::VALUE_NONE, 'Do not require an expiration')
            ->addOption('leeway', null, InputOption::VALUE_OPTIONAL, 'The leeway in seconds, from 0 to 300 (default: 30)')
            ->addArgument('token', InputArgument::OPTIONAL, 'The JWT');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $query = self::query($input);
        if ($query === null) {
            return self::refuse(
                $output,
                self::INVALID_USAGE,
                'The command needs --key, --typ, the token, either --iss or --no-iss, either --aud or --no-aud, an integer --leeway and a readable key file.',
            );
        }

        try {
            $jwt = ($this->handler)($query);
        } catch (JwtRefusedException $refusal) {
            return self::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($jwt->headerJson, OutputInterface::OUTPUT_RAW);
        $output->writeln($jwt->claimsJson, OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    /**
     * @return VerifyJwtQuery|null the query, or null when an input is missing, the leeway is not an integer, or an
     *                            expectation and its dispensation are both given or both missing
     */
    private static function query(InputInterface $input): ?VerifyJwtQuery
    {
        $jwk = self::readKeyFile(self::option($input, 'key'));
        $type = self::option($input, 'typ');
        $token = $input->getArgument('token');
        $leeway = self::leeway(self::option($input, 'leeway'));
        if ($jwk === null || $type === null || !\is_string($token) || $leeway === false
            || !self::isGivenOrDispensed($input, 'iss') || !self::isGivenOrDispensed($input, 'aud')) {
            return null;
        }

        return new VerifyJwtQuery(
            $token,
            $jwk,
            self::option($input, 'alg'),
            $type,
            self::option($input, 'iss'),
            self::option($input, 'aud'),
            $input->getOption('no-exp') !== true,
            $leeway,
        );
    }

    /**
     * @return string|null the value of the option, null when it is absent or given without a value
     */
    private static function option(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return \is_string($value) ? $value : null;
    }

    /**
     * Whether the expectation `$name` is given, or its dispensation `no-$name`, but not both.
     */
    private static function isGivenOrDispensed(InputInterface $input, string $name): bool
    {
        return \is_string($input->getOption($name)) !== $input->getOption('no-' . $name);
    }

    /**
     * @return int|false the leeway given, the default one when none is given, or false when it is not an integer
     */
    private static function leeway(?string $leeway): int|false
    {
        return $leeway === null ? VerifyJwtQuery::DEFAULT_LEEWAY : filter_var($leeway, \FILTER_VALIDATE_INT);
    }

    /**
     * @return string|null the content of the key file, or null when it cannot be read
     */
    private static function readKeyFile(?string $path): ?string
    {
        // `is_file` first: `file_get_contents('')` throws a `ValueError`.
        $jwk = $path !== null && is_file($path) ? @file_get_contents($path) : false;

        return $jwk === false ? null : $jwk;
    }

    /**
     * Writes the reason and the message of a refusal on the error output, and nothing on the standard output.
     */
    private static function refuse(OutputInterface $output, string $reason, string $message): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $errorOutput->writeln($reason . ': ' . $message, OutputInterface::OUTPUT_RAW);

        return Command::FAILURE;
    }
}
